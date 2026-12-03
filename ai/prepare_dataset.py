"""Prepare a 4-class dataset from TACO COCO annotations (+ optional extra folders).

Usage example:
    python ai/prepare_dataset.py \
        --annotations data/raw/annotations.json \
        --images-dir data/raw \
        --extra-dir data/extra \
        --out-dir data/processed
"""

from __future__ import annotations

import argparse
import json
import random
import shutil
from collections import Counter, defaultdict
from pathlib import Path

from PIL import Image, ImageOps

from config import CLASSES_4, TACO_CAT_ID_TO_CLASS

VALID_EXTS = {".jpg", ".jpeg", ".png", ".webp", ".bmp"}


def crop_with_padding(img: Image.Image, bbox: list[float], pad_ratio: float = 0.15) -> Image.Image:
    """Crop [x, y, w, h] with padding while clamping to image bounds."""
    x, y, w, h = bbox
    pad_x = w * pad_ratio
    pad_y = h * pad_ratio
    left = max(0, int(round(x - pad_x)))
    top = max(0, int(round(y - pad_y)))
    right = min(img.width, int(round(x + w + pad_x)))
    bottom = min(img.height, int(round(y + h + pad_y)))
    if right <= left or bottom <= top:
        return img
    return img.crop((left, top, right, bottom))


def collect_taco_samples(
    annotations_path: Path,
    images_dir: Path,
    min_box_px: int,
    pad_ratio: float,
    crops_cache_dir: Path,
) -> list[tuple[Path, str]]:
    """Extract cropped object samples from TACO COCO annotations into 4 classes."""
    data = json.loads(annotations_path.read_text(encoding="utf-8"))
    img_by_id = {img["id"]: img for img in data.get("images", [])}
    samples: list[tuple[Path, str]] = []
    crops_cache_dir.mkdir(parents=True, exist_ok=True)

    anns_by_img: dict[int, list[dict]] = defaultdict(list)
    for ann in data.get("annotations", []):
        cat_id = int(ann["category_id"])
        if cat_id in TACO_CAT_ID_TO_CLASS:
            anns_by_img[int(ann["image_id"])].append(ann)

    for img_id, anns in anns_by_img.items():
        img_info = img_by_id.get(img_id)
        if not img_info:
            continue
        src_path = images_dir / img_info["file_name"]
        if not src_path.exists():
            continue
        try:
            with Image.open(src_path) as raw:
                img = ImageOps.exif_transpose(raw).convert("RGB")
                for ann in anns:
                    bbox = ann.get("bbox")
                    if not bbox or len(bbox) != 4:
                        continue
                    if bbox[2] < min_box_px or bbox[3] < min_box_px:
                        continue
                    cls_name = TACO_CAT_ID_TO_CLASS[int(ann["category_id"])]
                    crop = crop_with_padding(img, bbox, pad_ratio=pad_ratio)
                    crop_file = crops_cache_dir / f"taco_{img_id}_{ann['id']}.jpg"
                    crop.save(crop_file, quality=92)
                    samples.append((crop_file, cls_name))
        except Exception:
            continue
    return samples


def collect_extra_samples(extra_dir: Path) -> list[tuple[Path, str]]:
    """Collect extra images organized as extra_dir/<class_name>/*."""
    samples: list[tuple[Path, str]] = []
    if not extra_dir.exists():
        return samples
    for cls_name in CLASSES_4:
        cls_dir = extra_dir / cls_name
        if not cls_dir.exists():
            continue
        for p in sorted(cls_dir.rglob("*")):
            if p.is_file() and p.suffix.lower() in VALID_EXTS:
                samples.append((p, cls_name))
    return samples


def stratified_split(
    samples: list[tuple[Path, str]],
    train_ratio: float,
    val_ratio: float,
    seed: int,
) -> dict[str, list[tuple[Path, str]]]:
    """Deterministically split each class into train / val / test."""
    rng = random.Random(seed)
    by_class: dict[str, list[Path]] = defaultdict(list)
    for path, cls_name in samples:
        by_class[cls_name].append(path)

    splits: dict[str, list[tuple[Path, str]]] = {"train": [], "val": [], "test": []}
    for cls_name in CLASSES_4:
        paths = list(by_class.get(cls_name, []))
        rng.shuffle(paths)
        n = len(paths)
        n_train = int(round(n * train_ratio))
        n_val = int(round(n * val_ratio))
        if n >= 3:
            n_train = max(1, min(n - 2, n_train))
            n_val = max(1, min(n - n_train - 1, n_val))
        for p in paths[:n_train]:
            splits["train"].append((p, cls_name))
        for p in paths[n_train : n_train + n_val]:
            splits["val"].append((p, cls_name))
        for p in paths[n_train + n_val :]:
            splits["test"].append((p, cls_name))
    return splits


def materialize_splits(splits: dict[str, list[tuple[Path, str]]], out_dir: Path) -> dict:
    """Copy split files into out_dir/<split>/<class>/ and write summary JSON."""
    if out_dir.exists():
        shutil.rmtree(out_dir)

    summary: dict[str, dict[str, int]] = {}
    for split_name, items in splits.items():
        counts: Counter[str] = Counter()
        for cls_name in CLASSES_4:
            (out_dir / split_name / cls_name).mkdir(parents=True, exist_ok=True)
        for idx, (src, cls_name) in enumerate(items):
            dst = out_dir / split_name / cls_name / f"{idx:06d}_{src.stem}.jpg"
            with Image.open(src) as im:
                ImageOps.exif_transpose(im).convert("RGB").save(dst, quality=92)
            counts[cls_name] += 1
        summary[split_name] = {c: counts.get(c, 0) for c in CLASSES_4}

    summary_path = out_dir / "split_summary.json"
    summary_path.write_text(json.dumps(summary, indent=2, ensure_ascii=False), encoding="utf-8")
    return summary


def main() -> None:
    parser = argparse.ArgumentParser(description="Prepare 4-class waste classification dataset")
    parser.add_argument("--annotations", type=Path, default=Path("data/raw/annotations.json"))
    parser.add_argument("--images-dir", type=Path, default=Path("data/raw"))
    parser.add_argument("--extra-dir", type=Path, default=Path("data/extra"))
    parser.add_argument("--out-dir", type=Path, default=Path("data/processed"))
    parser.add_argument("--min-box-px", type=int, default=32)
    parser.add_argument("--pad-ratio", type=float, default=0.15)
    parser.add_argument("--train-ratio", type=float, default=0.70)
    parser.add_argument("--val-ratio", type=float, default=0.15)
    parser.add_argument("--seed", type=int, default=42)
    args = parser.parse_args()

    samples: list[tuple[Path, str]] = []
    if args.annotations.exists():
        cache_dir = args.out_dir.parent / "_taco_crops_cache"
        taco_samples = collect_taco_samples(
            args.annotations, args.images_dir, args.min_box_px, args.pad_ratio, cache_dir
        )
        print(f"Collected {len(taco_samples)} TACO cropped samples.")
        samples.extend(taco_samples)
    else:
        print(f"Annotations file not found at {args.annotations}; skipping TACO extraction.")

    extra_samples = collect_extra_samples(args.extra_dir)
    if extra_samples:
        print(f"Collected {len(extra_samples)} extra samples from {args.extra_dir}.")
        samples.extend(extra_samples)

    if not samples:
        raise SystemExit("No samples found. Download TACO images or place images under data/extra/<class>/.")

    splits = stratified_split(samples, args.train_ratio, args.val_ratio, args.seed)
    summary = materialize_splits(splits, args.out_dir)
    print("Dataset split summary:")
    print(json.dumps(summary, indent=2, ensure_ascii=False))


if __name__ == "__main__":
    main()
