"""Train a 4-class waste classifier via PyTorch transfer learning.

Usage:
    python ai/train_classifier.py --data-dir data/processed --epochs 20 --arch mobilenet_v3_large
"""

from __future__ import annotations

import argparse
import json
from pathlib import Path

import torch
import torch.nn as nn
from torch.utils.data import DataLoader
from torchvision import datasets, models, transforms

from config import CLASSES_4, CLASS_METADATA, LABELS_PATH, MODEL_PATH


def build_model(arch: str, num_classes: int, pretrained: bool = True) -> tuple[nn.Module, int]:
    """Create transfer-learning backbone and replace final classifier head."""
    if arch == "mobilenet_v3_large":
        weights = models.MobileNet_V3_Large_Weights.DEFAULT if pretrained else None
        model = models.mobilenet_v3_large(weights=weights)
        in_features = model.classifier[-1].in_features
        model.classifier[-1] = nn.Linear(in_features, num_classes)
        return model, 224
    if arch == "efficientnet_b0":
        weights = models.EfficientNet_B0_Weights.DEFAULT if pretrained else None
        model = models.efficientnet_b0(weights=weights)
        in_features = model.classifier[-1].in_features
        model.classifier[-1] = nn.Linear(in_features, num_classes)
        return model, 224
    if arch == "resnet50":
        weights = models.ResNet50_Weights.DEFAULT if pretrained else None
        model = models.resnet50(weights=weights)
        in_features = model.fc.in_features
        model.fc = nn.Linear(in_features, num_classes)
        return model, 224
    raise ValueError(f"Unsupported architecture: {arch}")


def compute_class_weights(dataset: datasets.ImageFolder, class_order: list[str]) -> torch.Tensor:
    """Inverse-frequency weights to counter TACO class imbalance."""
    counts = [0] * len(class_order)
    for _, label_idx in dataset.samples:
        counts[label_idx] += 1
    total = sum(counts)
    weights = [total / (len(class_order) * max(1, c)) for c in counts]
    return torch.tensor(weights, dtype=torch.float32)


def evaluate_split(
    model: nn.Module,
    loader: DataLoader,
    criterion: nn.Module,
    device: torch.device,
    num_classes: int,
) -> dict:
    """Evaluate loss, overall accuracy, per-class P/R/F1 and confusion matrix."""
    model.eval()
    total_loss = 0.0
    total_samples = 0
    cm = [[0] * num_classes for _ in range(num_classes)]

    with torch.no_grad():
        for images, labels in loader:
            images, labels = images.to(device), labels.to(device)
            outputs = model(images)
            loss = criterion(outputs, labels)
            total_loss += loss.item() * images.size(0)
            total_samples += images.size(0)
            preds = outputs.argmax(dim=1)
            for t, p in zip(labels.cpu().tolist(), preds.cpu().tolist()):
                cm[t][p] += 1

    correct = sum(cm[i][i] for i in range(num_classes))
    accuracy = correct / max(1, total_samples)
    per_class = {}
    for i, cls_name in enumerate(CLASSES_4):
        tp = cm[i][i]
        fp = sum(cm[r][i] for r in range(num_classes) if r != i)
        fn = sum(cm[i][c] for c in range(num_classes) if c != i)
        prec = tp / max(1, tp + fp)
        rec = tp / max(1, tp + fn)
        f1 = 2 * prec * rec / max(1e-9, prec + rec)
        per_class[cls_name] = {
            "precision": round(prec, 4),
            "recall": round(rec, 4),
            "f1": round(f1, 4),
            "support": sum(cm[i]),
        }

    return {
        "loss": round(total_loss / max(1, total_samples), 4),
        "accuracy": round(accuracy, 4),
        "per_class": per_class,
        "confusion_matrix": cm,
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Train 4-class waste classifier")
    parser.add_argument("--data-dir", type=Path, default=Path("data/processed"))
    parser.add_argument("--arch", default="mobilenet_v3_large", choices=["mobilenet_v3_large", "efficientnet_b0", "resnet50"])
    parser.add_argument("--epochs", type=int, default=15)
    parser.add_argument("--batch-size", type=int, default=32)
    parser.add_argument("--lr", type=float, default=3e-4)
    parser.add_argument("--out-model", type=Path, default=MODEL_PATH)
    parser.add_argument("--out-labels", type=Path, default=LABELS_PATH)
    args = parser.parse_args()

    device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
    print(f"Training on device: {device} | arch={args.arch}")

    model, img_size = build_model(args.arch, num_classes=len(CLASSES_4), pretrained=True)
    model.to(device)

    train_tf = transforms.Compose([
        transforms.RandomResizedCrop(img_size, scale=(0.75, 1.0)),
        transforms.RandomHorizontalFlip(),
        transforms.RandomRotation(15),
        transforms.ColorJitter(brightness=0.2, contrast=0.2, saturation=0.2),
        transforms.ToTensor(),
        transforms.Normalize([0.485, 0.456, 0.406], [0.229, 0.224, 0.225]),
    ])
    eval_tf = transforms.Compose([
        transforms.Resize((img_size, img_size)),
        transforms.ToTensor(),
        transforms.Normalize([0.485, 0.456, 0.406], [0.229, 0.224, 0.225]),
    ])

    train_ds = datasets.ImageFolder(args.data_dir / "train", transform=train_tf)
    val_ds = datasets.ImageFolder(args.data_dir / "val", transform=eval_tf)
    test_ds = datasets.ImageFolder(args.data_dir / "test", transform=eval_tf)

    # Remap dataset class_to_idx to canonical CLASSES_4 order if needed
    if train_ds.classes != sorted(CLASSES_4):
        print(f"Detected classes: {train_ds.classes}")

    idx_to_class = {v: k for k, v in train_ds.class_to_idx.items()}
    ordered_classes = [idx_to_class[i] for i in range(len(idx_to_class))]

    train_loader = DataLoader(train_ds, batch_size=args.batch_size, shuffle=True, num_workers=2)
    val_loader = DataLoader(val_ds, batch_size=args.batch_size, shuffle=False, num_workers=2)
    test_loader = DataLoader(test_ds, batch_size=args.batch_size, shuffle=False, num_workers=2)

    class_weights = compute_class_weights(train_ds, ordered_classes).to(device)
    criterion = nn.CrossEntropyLoss(weight=class_weights)
    optimizer = torch.optim.AdamW(model.parameters(), lr=args.lr, weight_decay=1e-4)
    scheduler = torch.optim.lr_scheduler.CosineAnnealingLR(optimizer, T_max=args.epochs)

    args.out_model.parent.mkdir(parents=True, exist_ok=True)
    best_val_acc = -1.0
    history = []

    for epoch in range(1, args.epochs + 1):
        model.train()
        running_loss = 0.0
        total = 0
        for images, labels in train_loader:
            images, labels = images.to(device), labels.to(device)
            optimizer.zero_grad()
            logits = model(images)
            loss = criterion(logits, labels)
            loss.backward()
            optimizer.step()
            running_loss += loss.item() * images.size(0)
            total += images.size(0)
        scheduler.step()

        train_loss = running_loss / max(1, total)
        val_metrics = evaluate_split(model, val_loader, criterion, device, len(ordered_classes))
        history.append({"epoch": epoch, "train_loss": round(train_loss, 4), "val": val_metrics})
        print(
            f"Epoch {epoch:02d}/{args.epochs} | train_loss={train_loss:.4f} | "
            f"val_loss={val_metrics['loss']:.4f} | val_acc={val_metrics['accuracy']:.4f}"
        )

        if val_metrics["accuracy"] >= best_val_acc:
            best_val_acc = val_metrics["accuracy"]
            torch.save(
                {
                    "arch": args.arch,
                    "img_size": img_size,
                    "classes": ordered_classes,
                    "model_state_dict": model.state_dict(),
                    "best_val_accuracy": best_val_acc,
                    "epoch": epoch,
                },
                args.out_model,
            )

    # Final evaluation on test set
    best_ckpt = torch.load(args.out_model, map_location=device, weights_only=False)
    model.load_state_dict(best_ckpt["model_state_dict"])
    test_metrics = evaluate_split(model, test_loader, criterion, device, len(ordered_classes))
    print("Test evaluation:", json.dumps(test_metrics, indent=2))

    labels_payload = {
        "model_version": f"{args.arch}_4class_e{best_ckpt['epoch']}",
        "classes": ordered_classes,
        "metadata": {c: CLASS_METADATA[c] for c in ordered_classes if c in CLASS_METADATA},
    }
    args.out_labels.write_text(json.dumps(labels_payload, indent=2, ensure_ascii=False), encoding="utf-8")
    eval_path = args.out_model.parent / "eval_report.json"
    eval_path.write_text(
        json.dumps({"history": history, "test": test_metrics}, indent=2, ensure_ascii=False),
        encoding="utf-8",
    )
    print(f"Saved best model to {args.out_model} and report to {eval_path}")


if __name__ == "__main__":
    main()
