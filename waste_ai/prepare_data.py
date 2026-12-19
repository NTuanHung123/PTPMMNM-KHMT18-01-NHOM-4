"""Tải ảnh TACO, cắt từng vật theo khung, lưu theo lớp chi tiết (14 lớp), chia theo ảnh."""
import argparse
from collections import Counter
from pathlib import Path
from PIL import Image, ImageOps
from common import fine_class, load_taco, slug

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--taco", default="TACO-master/data")
    ap.add_argument("--out", default="crops")
    ap.add_argument("--min-size", type=int, default=16, help="cạnh dài tối thiểu của vật (px, ảnh 640)")
    ap.add_argument("--limit", type=int, default=0, help="chỉ dùng N ảnh (0 = tất cả)")
    args = ap.parse_args()
    items, anns, cats, splits = load_taco(args.taco, args.limit)
    count = Counter()
    for path, img_id, sx, sy in items:
        img = ImageOps.exif_transpose(Image.open(path)).convert("RGB")
        for a in anns.get(img_id, []):
            name = cats[a["category_id"]]
            cls = fine_class(name)
            if cls is None:
                continue
            x, y, w, h = a["bbox"]
            X, Y, W, H = x * sx, y * sy, w * sx, h * sy
            if max(W, H) < args.min_size:  # vật quá nhỏ
                continue
            pad = max(0.1 * max(W, H), 8)
            box = (max(0, X - pad), max(0, Y - pad), min(img.width, X + W + pad), min(img.height, Y + H + pad))
            d = Path(args.out, splits[img_id], cls)
            d.mkdir(parents=True, exist_ok=True)
            img.crop(tuple(map(int, box))).save(d / f"{a['id']}__{slug(name)}.jpg", quality=92)
            count[splits[img_id], cls] += 1
    for k in sorted(count):
        print(*k, count[k])

if __name__ == "__main__":
    main()
