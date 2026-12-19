"""Train bộ phân loại vật (14 lớp) rồi gộp về 3 nhóm. Xuất classifier.pt, report_classifier.txt, label_map.json."""
import argparse, copy, datetime, json, random
from pathlib import Path
import torch
from torch import nn
from PIL import Image
from torch.utils.data import DataLoader, Dataset
from torchvision import models, transforms as T
from common import FINE_CLASSES, GROUPS, GROUP_OF

NORM = T.Normalize([0.485, 0.456, 0.406], [0.229, 0.224, 0.225])
EVAL_TF = T.Compose([T.Resize((224, 224)), T.ToTensor(), NORM])
TRAIN_TF = T.Compose([T.RandomResizedCrop(224, scale=(0.7, 1.0)), T.RandomHorizontalFlip(),
                      T.RandomRotation(15), T.ColorJitter(0.2, 0.2, 0.2), T.ToTensor(), NORM])
UNKNOWN = "khong_xac_dinh"

class Crops(Dataset):
    """Đọc crops/<split>/<lớp>/*.jpg; luôn đủ 14 lớp, lớp thiếu mẫu thì rỗng."""
    classes = FINE_CLASSES
    def __init__(self, root, tf):
        self.tf = tf
        self.samples = [(str(p), FINE_CLASSES.index(d.name)) for d in sorted(Path(root).iterdir())
                        if d.is_dir() and d.name in FINE_CLASSES for p in sorted(d.glob("*.jpg"))]
        self.targets = [t for _, t in self.samples]
    def __len__(self):
        return len(self.samples)
    def __getitem__(self, i):
        path, t = self.samples[i]
        return self.tf(Image.open(path).convert("RGB")), t

def build(n, pretrained=False):
    w = models.EfficientNet_B0_Weights.DEFAULT if pretrained else None
    m = models.efficientnet_b0(weights=w)
    m.classifier[1] = nn.Linear(m.classifier[1].in_features, n)
    return m

@torch.no_grad()
def predict_probs(model, loader, device):
    model.eval()
    return torch.cat([model(x.to(device)).softmax(1).cpu() for x, _ in loader])

def macro_recall(probs, y, n):
    pred = probs.argmax(1)
    rec = [(pred[y == c] == c).float().mean().item() for c in range(n) if (y == c).any()]
    return sum(rec) / len(rec)

def group_probs(probs, classes):
    """Cộng xác suất các lớp chi tiết cùng nhóm: (N, 3) theo thứ tự GROUPS."""
    gp = torch.zeros(len(probs), len(GROUPS))
    for k, c in enumerate(classes):
        gp[:, GROUPS.index(GROUP_OF[c])] += probs[:, k]
    return gp

def decide(probs, classes, thr):
    """Nhóm cuối cùng theo xác suất đã cộng theo nhóm; không xác định nếu nhóm thắng là không xác định hoặc tin cậy thấp."""
    conf, idx = group_probs(probs, classes).max(1)
    return [UNKNOWN if GROUPS[i] == UNKNOWN or c < thr else GROUPS[i] for c, i in zip(conf.tolist(), idx.tolist())]

def _coverage_acc(final, truth):
    done = [(p, t) for p, t in zip(final, truth) if p != UNKNOWN]
    return len(done) / max(len(truth), 1), sum(p == t for p, t in done) / max(len(done), 1)

def choose_threshold(probs, y, classes, target=0.9):
    """Ngưỡng nhỏ nhất (độ phủ lớn nhất) để accuracy trên phần đã quyết định >= target."""
    truth = [GROUP_OF[classes[i]] for i in y.tolist()]
    for thr in [x / 100 for x in range(30, 96, 5)]:
        cov, acc = _coverage_acc(decide(probs, classes, thr), truth)
        if cov > 0 and acc >= target:
            return thr
    return 0.6

def summarize(probs, y, paths, classes, thr):
    n, pred = len(classes), probs.argmax(1)
    lines = [f"Ngưỡng tin cậy: {thr}",
             f"[{n} lớp] accuracy={(pred == y).float().mean().item():.3f} "
             f"macro_recall={macro_recall(probs, y, n):.3f}"]
    for c, name in enumerate(classes):
        tp = ((pred == c) & (y == c)).sum().item()
        lines.append(f"  {name}: precision={tp / max((pred == c).sum().item(), 1):.2f} "
                     f"recall={tp / max((y == c).sum().item(), 1):.2f} n={(y == c).sum().item()}")
    truth = [GROUP_OF[classes[i]] for i in y.tolist()]
    final = decide(probs, classes, thr)
    cov, acc = _coverage_acc(final, truth)
    lines.append(f"[3 nhóm] độ phủ={cov:.3f} accuracy trên phần đã quyết định={acc:.3f} "
                 f"accuracy toàn bộ (không xác định là một nhóm)="
                 f"{sum(p == t for p, t in zip(final, truth)) / max(len(truth), 1):.3f}")
    for g in GROUPS:
        tp = sum(p == g and t == g for p, t in zip(final, truth))
        lines.append(f"  {g}: precision={tp / max(final.count(g), 1):.2f} "
                     f"recall={tp / max(truth.count(g), 1):.2f} n={truth.count(g)}")
    lines.append("  Ma trận nhầm lẫn (hàng=thật, cột=đoán) " + str(GROUPS) + ": " +
                 str([[sum(t == a and p == b for p, t in zip(final, truth)) for b in GROUPS] for a in GROUPS]))
    risky = [k for k, p in enumerate(paths)
             if any(Path(p).stem.endswith(s) for s in ("__aerosol", "__food_waste", "__battery"))]
    if risky:
        wrong = sum(final[k] != UNKNOWN for k in risky)
        lines.append(f"[nguy cơ] pin/thức ăn/bình xịt bị đưa vào tái chế hoặc không tái chế: {wrong}/{len(risky)}")
    lines.append("Độ phủ và accuracy theo ngưỡng:")
    for t in (0.4, 0.5, 0.6, 0.7, 0.8, 0.9):
        c, a = _coverage_acc(decide(probs, classes, t), truth)
        lines.append(f"  ngưỡng {t}: độ phủ={c:.3f} accuracy={a:.3f}")
    return lines

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--data", default="crops")
    ap.add_argument("--epochs", type=int, default=25)
    ap.add_argument("--batch", type=int, default=32)
    ap.add_argument("--lr", type=float, default=1e-4)
    ap.add_argument("--no-pretrained", action="store_true", help="chỉ để chạy thử khi không có mạng")
    args = ap.parse_args()
    random.seed(42); torch.manual_seed(42)
    device = "cuda" if torch.cuda.is_available() else "cpu"

    sets = {s: Crops(Path(args.data, s), TRAIN_TF if s == "train" else EVAL_TF) for s in ("train", "val", "test")}
    classes = FINE_CLASSES
    loaders = {s: DataLoader(d, args.batch, shuffle=s == "train", num_workers=2) for s, d in sets.items()}
    n = len(classes)
    freq = torch.bincount(torch.tensor(sets["train"].targets), minlength=n).float().clamp(min=1)
    weight = ((freq.sum() / (n * freq)) ** 0.5).to(device)  # bù mất cân bằng (căn bậc hai cho ổn định)
    loss_fn = nn.CrossEntropyLoss(weight=weight, label_smoothing=0.1)
    model = build(n, not args.no_pretrained).to(device)
    opt = torch.optim.AdamW(model.parameters(), lr=args.lr, weight_decay=1e-4)
    sched = torch.optim.lr_scheduler.CosineAnnealingLR(opt, args.epochs)
    yv = torch.tensor(sets["val"].targets)

    best, best_state = -1.0, None
    for epoch in range(args.epochs):
        model.train()
        total = 0.0
        for x, y in loaders["train"]:
            opt.zero_grad()
            loss = loss_fn(model(x.to(device)), y.to(device))
            loss.backward(); opt.step()
            total += loss.item() * len(y)
        sched.step()
        score = macro_recall(predict_probs(model, loaders["val"], device), yv, n)
        print(f"epoch {epoch+1}/{args.epochs}: loss={total/len(sets['train']):.3f} val_macro_recall={score:.3f}")
        if score > best:
            best, best_state = score, copy.deepcopy(model.state_dict())

    model.load_state_dict(best_state)
    thr = choose_threshold(predict_probs(model, loaders["val"], device), yv, classes)
    yt = torch.tensor(sets["test"].targets)
    lines = summarize(predict_probs(model, loaders["test"], device), yt,
                      [s[0] for s in sets["test"].samples], classes, thr)
    version = datetime.datetime.now().strftime("%Y%m%d-%H%M")
    torch.save({"state": best_state, "classes": classes, "threshold": thr, "version": version}, "classifier.pt")
    Path("label_map.json").write_text(json.dumps(
        {"version": version, "threshold": thr, "classes": classes,
         "group_of": {c: GROUP_OF[c] for c in classes}}, ensure_ascii=False, indent=1), encoding="utf-8")
    Path("report_classifier.txt").write_text("\n".join(lines), encoding="utf-8")
    print("\n".join(lines))

if __name__ == "__main__":
    main()
