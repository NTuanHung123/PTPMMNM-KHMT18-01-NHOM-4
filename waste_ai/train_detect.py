"""Train detector 1 lớp ("rac") bằng Faster R-CNN MobileNetV3. Xuất detector.pt, report_detect.txt."""
import argparse, copy, datetime, random
from pathlib import Path
import torch
from PIL import Image, ImageOps
from torch.utils.data import DataLoader, Dataset
from torchvision.models.detection import fasterrcnn_mobilenet_v3_large_fpn
from torchvision.models.detection.faster_rcnn import FastRCNNPredictor
from torchvision.ops import box_iou
from torchvision.transforms.functional import to_tensor
from common import load_taco

def build(pretrained=False):
    m = fasterrcnn_mobilenet_v3_large_fpn(weights="DEFAULT" if pretrained else None,
                                          weights_backbone=None, min_size=640, max_size=640)
    m.roi_heads.box_predictor = FastRCNNPredictor(m.roi_heads.box_predictor.cls_score.in_features, 2)
    return m

class Taco(Dataset):
    def __init__(self, items, anns, train):
        self.items, self.anns, self.train = items, anns, train
    def __len__(self):
        return len(self.items)
    def __getitem__(self, i):
        path, img_id, sx, sy = self.items[i]
        img = to_tensor(ImageOps.exif_transpose(Image.open(path)).convert("RGB"))
        boxes = []
        for a in self.anns.get(img_id, []):
            x, y, w, h = a["bbox"]
            if w * sx >= 2 and h * sy >= 2:
                boxes.append([x * sx, y * sy, (x + w) * sx, (y + h) * sy])
        boxes = torch.tensor(boxes, dtype=torch.float32).reshape(-1, 4)
        if self.train and random.random() < 0.5:
            img = img.flip(-1)
            boxes[:, [0, 2]] = img.shape[-1] - boxes[:, [2, 0]]
        return img, {"boxes": boxes, "labels": torch.ones(len(boxes), dtype=torch.int64)}

@torch.no_grad()
def evaluate(model, loader, device):
    """Precision/recall: IoU >= 0.5, điểm >= 0.5 (không xét loại rác)."""
    model.eval()
    tp = npred = ngt = 0
    for imgs, targets in loader:
        for out, t in zip(model([i.to(device) for i in imgs]), targets):
            boxes = out["boxes"][out["scores"] >= 0.5].cpu()
            npred += len(boxes); ngt += len(t["boxes"])
            if not len(boxes) or not len(t["boxes"]):
                continue
            iou, used = box_iou(boxes, t["boxes"]), set()
            for p in range(len(boxes)):
                for g in iou[p].argsort(descending=True).tolist():
                    if iou[p, g] >= 0.5 and g not in used:
                        used.add(g); tp += 1
                        break
    return tp / max(npred, 1), tp / max(ngt, 1)

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--taco", default="TACO-master/data")
    ap.add_argument("--epochs", type=int, default=20)
    ap.add_argument("--limit", type=int, default=0)
    args = ap.parse_args()
    random.seed(42); torch.manual_seed(42)
    device = "cuda" if torch.cuda.is_available() else "cpu"
    items, anns, cats, splits = load_taco(args.taco, args.limit)
    collate = lambda b: tuple(zip(*b))
    part = {s: [it for it in items if splits[it[1]] == s] for s in ("train", "val", "test")}
    train = DataLoader(Taco(part["train"], anns, True), 4, shuffle=True, collate_fn=collate, num_workers=2)
    val = DataLoader(Taco(part["val"], anns, False), 4, collate_fn=collate)
    test = DataLoader(Taco(part["test"], anns, False), 4, collate_fn=collate)

    model = build(True).to(device)
    opt = torch.optim.SGD([p for p in model.parameters() if p.requires_grad],
                          lr=0.005, momentum=0.9, weight_decay=5e-4)
    sched = torch.optim.lr_scheduler.MultiStepLR(opt, [int(args.epochs * 0.7), int(args.epochs * 0.9)])
    best, best_state = -1.0, None
    for epoch in range(args.epochs):
        model.train()
        total = 0.0
        for imgs, targets in train:
            losses = model([i.to(device) for i in imgs],
                           [{k: v.to(device) for k, v in t.items()} for t in targets])
            loss = sum(losses.values())
            opt.zero_grad(); loss.backward()
            torch.nn.utils.clip_grad_norm_(model.parameters(), 5)
            opt.step()
            total += loss.item()
        sched.step()
        p, r = evaluate(model, val, device)
        f1 = 2 * p * r / max(p + r, 1e-9)
        print(f"epoch {epoch+1}/{args.epochs} loss={total/len(train):.3f} val_precision={p:.3f} val_recall={r:.3f}")
        if f1 > best:
            best, best_state = f1, copy.deepcopy(model.state_dict())
    model.load_state_dict(best_state)
    p, r = evaluate(model, test, device)
    version = datetime.datetime.now().strftime("%Y%m%d-%H%M")
    torch.save({"state": best_state, "version": version}, "detector.pt")
    report = (f"Detector {version}: test {len(part['test'])} ảnh, precision={p:.3f}, recall={r:.3f} "
              f"(IoU 0.5, điểm 0.5, không xét loại rác)")
    Path("report_detect.txt").write_text(report, encoding="utf-8")
    print(report)

if __name__ == "__main__":
    main()
