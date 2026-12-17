"""
Train a MobileNetV3-Small waste classifier on cropped TACO bounding boxes.
Outputs: ai/models/taco_mobilenetv3.pth
"""

import argparse
import json
import random
from pathlib import Path

import torch
import torch.nn as nn
from PIL import Image, ImageOps
from torch.utils.data import DataLoader, Dataset
from torchvision import models, transforms

from taco_mapping import FINE_CLASSES, TACO_ID_TO_FINE_CLASS


class TacoCropDataset(Dataset):
    def __init__(self, samples: list[tuple[Path, int]], transform=None):
        self.samples = samples
        self.transform = transform

    def __len__(self) -> int:
        return len(self.samples)

    def __getitem__(self, idx: int):
        crop_path, label_idx = self.samples[idx]
        with Image.open(crop_path) as im:
            crop = im.convert("RGB")
        if self.transform:
            crop = self.transform(crop)
        return crop, label_idx


def prepare_cached_crops(ann_path: Path, cache_dir: Path) -> tuple[list[tuple[Path, int]], list[str]]:
    data_dir = ann_path.parent
    cache_dir.mkdir(parents=True, exist_ok=True)
    with ann_path.open("r", encoding="utf-8") as f:
        coco = json.load(f)

    id_to_file = {img["id"]: data_dir / img["file_name"] for img in coco["images"]}
    class_names = sorted(FINE_CLASSES.keys())
    class_to_idx = {name: i for i, name in enumerate(class_names)}

    # Group annotations by image_id so each full-res JPEG is opened only once
    anns_by_img: dict[int, list[dict]] = {}
    for ann in coco["annotations"]:
        fine_name = TACO_ID_TO_FINE_CLASS.get(ann["category_id"])
        if fine_name is None:
            continue
        bbox = ann.get("bbox")
        if not bbox or len(bbox) != 4 or bbox[2] <= 2 or bbox[3] <= 2:
            continue
        anns_by_img.setdefault(ann["image_id"], []).append(ann)

    samples: list[tuple[Path, int]] = []
    for img_id, anns in anns_by_img.items():
        img_path = id_to_file.get(img_id)
        if img_path is None or not img_path.is_file():
            continue

        # Check if all crops for this image already exist
        missing = [a for a in anns if not (cache_dir / f"{a['id']}.jpg").is_file()]
        if missing:
            try:
                with Image.open(img_path) as im:
                    im = ImageOps.exif_transpose(im).convert("RGB")
                    w, h = im.size
                    for ann in missing:
                        x, y, bw, bh = ann["bbox"]
                        pad_x, pad_y = bw * 0.15, bh * 0.15
                        left = max(0, int(x - pad_x))
                        top = max(0, int(y - pad_y))
                        right = min(w, int(x + bw + pad_x))
                        bottom = min(h, int(y + bh + pad_y))
                        crop = im if (right - left < 8 or bottom - top < 8) else im.crop((left, top, right, bottom))
                        crop = crop.resize((256, 256), Image.Resampling.BILINEAR)
                        crop.save(cache_dir / f"{ann['id']}.jpg", quality=90)
            except Exception:
                continue

        for ann in anns:
            crop_path = cache_dir / f"{ann['id']}.jpg"
            if crop_path.is_file():
                fine_name = TACO_ID_TO_FINE_CLASS[ann["category_id"]]
                samples.append((crop_path, class_to_idx[fine_name]))

    return samples, class_names


def build_model(num_classes: int, use_pretrained: bool = True) -> nn.Module:
    weights = models.MobileNet_V3_Small_Weights.DEFAULT if use_pretrained else None
    try:
        model = models.mobilenet_v3_small(weights=weights)
    except Exception as exc:
        print(f"Warning: could not load pretrained weights ({exc}), using random init.")
        model = models.mobilenet_v3_small(weights=None)
    in_features = model.classifier[3].in_features
    model.classifier[3] = nn.Linear(in_features, num_classes)
    return model


def main() -> None:
    parser = argparse.ArgumentParser(description="Train TACO waste classifier.")
    parser.add_argument(
        "--dataset_path",
        default=str(Path(__file__).resolve().parent.parent / "TACO" / "data" / "annotations.json"),
    )
    parser.add_argument(
        "--output",
        default=str(Path(__file__).resolve().parent / "models" / "taco_mobilenetv3.pth"),
    )
    parser.add_argument("--epochs", type=int, default=8)
    parser.add_argument("--batch_size", type=int, default=32)
    parser.add_argument("--lr", type=float, default=3e-4)
    parser.add_argument("--seed", type=int, default=42)
    args = parser.parse_args()

    ann_path = Path(args.dataset_path)
    cache_dir = Path(__file__).resolve().parent / "cache_crops"
    print("Preparing 256x256 crop cache (runs once)...")
    samples, class_names = prepare_cached_crops(ann_path, cache_dir)
    if len(samples) < 20:
        raise RuntimeError(
            f"Found only {len(samples)} valid annotated crops in {ann_path.parent}. "
            "Please run: python ai/download_taco.py first."
        )

    random.seed(args.seed)
    torch.manual_seed(args.seed)
    random.shuffle(samples)

    split_idx = max(1, int(0.85 * len(samples)))
    train_samples = samples[:split_idx]
    val_samples = samples[split_idx:]
    print(f"Loaded {len(samples)} crops ({len(train_samples)} train, {len(val_samples)} val), {len(class_names)} classes.")

    train_tf = transforms.Compose([
        transforms.Resize((224, 224)),
        transforms.RandomHorizontalFlip(),
        transforms.ColorJitter(brightness=0.2, contrast=0.2, saturation=0.2),
        transforms.ToTensor(),
        transforms.Normalize([0.485, 0.456, 0.406], [0.229, 0.224, 0.225]),
    ])
    val_tf = transforms.Compose([
        transforms.Resize((224, 224)),
        transforms.ToTensor(),
        transforms.Normalize([0.485, 0.456, 0.406], [0.229, 0.224, 0.225]),
    ])

    train_loader = DataLoader(TacoCropDataset(train_samples, train_tf), batch_size=args.batch_size, shuffle=True, num_workers=0)
    val_loader = DataLoader(TacoCropDataset(val_samples, val_tf), batch_size=args.batch_size, shuffle=False, num_workers=0)

    device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
    print(f"Training on device: {device}")

    model = build_model(len(class_names), use_pretrained=True).to(device)
    criterion = nn.CrossEntropyLoss()
    optimizer = torch.optim.AdamW(model.parameters(), lr=args.lr, weight_decay=1e-4)
    scheduler = torch.optim.lr_scheduler.CosineAnnealingLR(optimizer, T_max=args.epochs)

    out_path = Path(args.output)
    out_path.parent.mkdir(parents=True, exist_ok=True)
    best_acc = -1.0

    for epoch in range(1, args.epochs + 1):
        model.train()
        running_loss = 0.0
        for x, y in train_loader:
            x, y = x.to(device), y.to(device)
            optimizer.zero_grad()
            logits = model(x)
            loss = criterion(logits, y)
            loss.backward()
            optimizer.step()
            running_loss += loss.item() * x.size(0)
        scheduler.step()

        model.eval()
        correct = 0
        total = 0
        with torch.no_grad():
            for x, y in val_loader:
                x, y = x.to(device), y.to(device)
                preds = model(x).argmax(dim=1)
                correct += (preds == y).sum().item()
                total += y.size(0)

        val_acc = correct / max(1, total)
        train_loss = running_loss / max(1, len(train_samples))
        print(f"Epoch {epoch}/{args.epochs} - train_loss: {train_loss:.4f} - val_acc: {val_acc:.4f}")

        if val_acc >= best_acc:
            best_acc = val_acc
            torch.save(
                {
                    "model_state_dict": model.state_dict(),
                    "class_names": class_names,
                    "model_version": "taco-mobilenetv3-v1",
                    "val_acc": best_acc,
                },
                out_path,
            )

    print(f"Saved best model to {out_path} (best val_acc={best_acc:.4f})")


if __name__ == "__main__":
    main()
