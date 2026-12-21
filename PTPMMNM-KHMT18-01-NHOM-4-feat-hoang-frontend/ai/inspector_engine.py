"""
Multi-object waste segmentation, bounding-box, pixel-area, and environment analyzer.
Supports:
1. All 1,500 TACO full-scene images (by taco_id or automatic SHA-1 match when uploaded)
2. Arbitrary user-uploaded photos (foreground multi-object mask extraction + MobileNetV3 classification)
"""

import hashlib
import json
import math
import random
from pathlib import Path
from typing import Callable

import numpy as np
from PIL import Image

from taco_mapping import (
    FINE_CLASS_DETAIL,
    SCENE_CATEGORY_VI,
    TACO_CATEGORIES_DETAIL,
    TRAIN_AI_CLASS_DETAIL,
    WASTE_GROUP_NAMES,
)

ROOT_DIR = Path(__file__).resolve().parent.parent
TACO_ANN_PATH = ROOT_DIR / "TACO" / "data" / "annotations.json"
TACO_DATA_DIR = ROOT_DIR / "TACO" / "data"
SHA1_CACHE_PATH = Path(__file__).resolve().parent / "models" / "taco_sha1_cache.json"


class TacoSceneEngine:
    def __init__(self) -> None:
        self.loaded = False
        self.images_by_id: dict[int, dict] = {}
        self.anns_by_img: dict[int, list[dict]] = {}
        self.scene_by_img: dict[int, list[int]] = {}
        self.available_ids: list[int] = []
        self.rich_ids: list[int] = []
        self.sha1_to_id: dict[str, int] = {}

    def ensure_loaded(self) -> None:
        if self.loaded:
            return
        self.loaded = True
        if not TACO_ANN_PATH.is_file():
            return

        with TACO_ANN_PATH.open("r", encoding="utf-8") as f:
            coco = json.load(f)

        for img in coco.get("images", []):
            img_id = int(img["id"])
            self.images_by_id[img_id] = img

        for ann in coco.get("annotations", []):
            img_id = int(ann["image_id"])
            self.anns_by_img.setdefault(img_id, []).append(ann)

        for sc in coco.get("scene_annotations", []):
            img_id = int(sc["image_id"])
            self.scene_by_img[img_id] = [int(x) for x in sc.get("background_ids", [])]

        for img_id, img in self.images_by_id.items():
            fpath = TACO_DATA_DIR / img["file_name"]
            if fpath.is_file() and img_id in self.anns_by_img:
                self.available_ids.append(img_id)
                if len(self.anns_by_img[img_id]) >= 2:
                    self.rich_ids.append(img_id)

        self._load_or_build_sha1_cache()

    def _load_or_build_sha1_cache(self) -> None:
        if SHA1_CACHE_PATH.is_file():
            try:
                cached = json.loads(SHA1_CACHE_PATH.read_text(encoding="utf-8"))
                if isinstance(cached, dict) and len(cached) >= len(self.available_ids) // 2:
                    self.sha1_to_id = {str(k): int(v) for k, v in cached.items()}
                    return
            except Exception:
                pass

        mapping: dict[str, int] = {}
        for img_id in self.available_ids:
            fpath = TACO_DATA_DIR / self.images_by_id[img_id]["file_name"]
            try:
                h = hashlib.sha1(fpath.read_bytes()).hexdigest()
                mapping[h] = img_id
            except Exception:
                continue

        self.sha1_to_id = mapping
        try:
            SHA1_CACHE_PATH.parent.mkdir(parents=True, exist_ok=True)
            SHA1_CACHE_PATH.write_text(json.dumps(mapping), encoding="utf-8")
        except Exception:
            pass

    def pick_scene(self, taco_id: int | None = None, prefer_multi: bool = True) -> dict | None:
        self.ensure_loaded()
        if not self.available_ids:
            return None
        if taco_id is not None and taco_id in self.images_by_id:
            fpath = TACO_DATA_DIR / self.images_by_id[taco_id]["file_name"]
            if fpath.is_file():
                return {
                    "taco_id": taco_id,
                    "file_name": self.images_by_id[taco_id]["file_name"],
                    "abs_path": str(fpath),
                    "total_pool": len(self.available_ids),
                }

        pool = self.rich_ids if (prefer_multi and self.rich_ids) else self.available_ids
        chosen_id = random.choice(pool)
        fpath = TACO_DATA_DIR / self.images_by_id[chosen_id]["file_name"]
        return {
            "taco_id": chosen_id,
            "file_name": self.images_by_id[chosen_id]["file_name"],
            "abs_path": str(fpath),
            "total_pool": len(self.available_ids),
        }

    def match_bytes(self, raw_bytes: bytes) -> int | None:
        self.ensure_loaded()
        if not self.sha1_to_id:
            return None
        digest = hashlib.sha1(raw_bytes).hexdigest()
        return self.sha1_to_id.get(digest)

    def get_environment_vi(self, taco_id: int) -> str:
        bg_ids = self.scene_by_img.get(taco_id, [])
        labels = [SCENE_CATEGORY_VI[b] for b in bg_ids if b in SCENE_CATEGORY_VI]
        return " · ".join(labels) if labels else "Khuôn viên / Ngoài trời"

    def analyze_taco_id(self, taco_id: int) -> dict | None:
        self.ensure_loaded()
        img = self.images_by_id.get(taco_id)
        if img is None:
            return None

        width = int(img["width"])
        height = int(img["height"])
        env_vi = self.get_environment_vi(taco_id)
        anns = self.anns_by_img.get(taco_id, [])

        objects = []
        for idx, ann in enumerate(anns):
            cat_id = int(ann["category_id"])
            name_vi, super_vi, treat_vi, wg, color = TACO_CATEGORIES_DETAIL.get(
                cat_id,
                ("Rác chưa phân loại", "Rác khác", "Rác thông thường", "rac_con_lai", "#64748b"),
            )
            seg_polys = []
            raw_seg = ann.get("segmentation")
            if isinstance(raw_seg, list):
                for poly in raw_seg:
                    if isinstance(poly, list) and len(poly) >= 6:
                        seg_polys.append([round(float(v), 1) for v in poly])

            bbox = [round(float(v), 1) for v in ann.get("bbox", [0, 0, 0, 0])]
            if not seg_polys and len(bbox) == 4 and bbox[2] > 0 and bbox[3] > 0:
                x, y, w, h = bbox
                seg_polys = [[x, y, x + w, y, x + w, y + h, x, y + h]]

            area_val = int(round(float(ann.get("area") or (bbox[2] * bbox[3]))))
            objects.append({
                "index": idx,
                "name_detail": name_vi,
                "group_detail": super_vi,
                "treatment_label": treat_vi,
                "waste_group": wg,
                "waste_group_name": WASTE_GROUP_NAMES.get(wg, wg),
                "color": color,
                "area_px2": area_val,
                "confidence": 1.0,
                "bbox": bbox,
                "segmentation": seg_polys,
            })

        return _finalize_payload(
            is_taco=True,
            taco_id=taco_id,
            title=f"Ảnh #{taco_id}",
            width=width,
            height=height,
            environment=env_vi,
            objects=objects,
        )


def _estimate_custom_environment(arr: np.ndarray) -> str:
    border = np.concatenate([arr[0, :], arr[-1, :], arr[:, 0], arr[:, -1]], axis=0)
    r, g, b = np.median(border, axis=0)
    if g > r * 1.12 and g > b * 1.15 and g > 55:
        return "Thảm thực vật / Bãi cỏ"
    if abs(r - g) < 18 and abs(g - b) < 18:
        if r > 185:
            return "Trong nhà / Nền sáng"
        return "Đường nhựa / Vỉa hè"
    if r > b * 1.25 and g > b * 1.10:
        return "Mặt bàn / Sàn ngoài trời"
    return "Ảnh thực tế người dùng"


def _mask_to_polygon(comp_mask: np.ndarray, scale_x: float, scale_y: float, num_rays: int = 36) -> list[float]:
    ys, xs = np.nonzero(comp_mask)
    if len(xs) < 8:
        return []
    cx = float(xs.mean())
    cy = float(ys.mean())
    dx = xs - cx
    dy = ys - cy
    angles = np.arctan2(dy, dx)
    dists = np.hypot(dx, dy)

    bins = np.linspace(-math.pi, math.pi, num_rays + 1)
    radii = np.zeros(num_rays, dtype=np.float32)
    centers = 0.5 * (bins[:-1] + bins[1:])

    for i in range(num_rays):
        in_sector = (angles >= bins[i]) & (angles < bins[i + 1])
        if np.any(in_sector):
            radii[i] = float(np.percentile(dists[in_sector], 96))
        else:
            radii[i] = 0.0

    # Fill empty sectors by circular interpolation & light 3-tap smoothing
    valid = np.nonzero(radii > 0)[0]
    if len(valid) < 4:
        return []
    for i in range(num_rays):
        if radii[i] <= 0:
            nearest = valid[np.argmin(np.abs(valid - i))]
            radii[i] = radii[nearest]

    smoothed = 0.25 * np.roll(radii, -1) + 0.50 * radii + 0.25 * np.roll(radii, 1)
    poly: list[float] = []
    for theta, rad in zip(centers, smoothed):
        px = max(0.0, (cx + float(rad) * math.cos(float(theta))) * scale_x)
        py = max(0.0, (cy + float(rad) * math.sin(float(theta))) * scale_y)
        poly.extend([round(float(px), 1), round(float(py), 1)])
    return poly


def _box_mask_polygon(im: Image.Image, bx: float, by: float, bw: float, bh: float, num_rays: int = 28) -> tuple[list[float], int]:
    """Extract a smooth foreground polygon inside a detected bounding box using pure NumPy."""
    orig_w, orig_h = im.size
    x0 = max(0, int(math.floor(bx)))
    y0 = max(0, int(math.floor(by)))
    x1 = min(orig_w, int(math.ceil(bx + bw)))
    y1 = min(orig_h, int(math.ceil(by + bh)))
    if x1 - x0 < 8 or y1 - y0 < 8:
        poly = [round(bx, 1), round(by, 1), round(bx + bw, 1), round(by, 1),
                round(bx + bw, 1), round(by + bh, 1), round(bx, 1), round(by + bh, 1)]
        return poly, max(1, int(round(bw * bh)))

    crop = im.crop((x0, y0, x1, y1))
    sw = min(96, max(16, x1 - x0))
    sh = min(96, max(16, y1 - y0))
    arr = np.asarray(crop.resize((sw, sh), Image.Resampling.BILINEAR), dtype=np.float32)

    border = np.concatenate([arr[0, :], arr[-1, :], arr[:, 0], arr[:, -1]], axis=0)
    bg_med = np.median(border, axis=0)
    dist = np.linalg.norm(arr - bg_med, axis=2)

    yy, xx = np.ogrid[:sh, :sw]
    rx, ry = max(2.0, sw * 0.45), max(2.0, sh * 0.45)
    center_prior = (((xx - sw / 2.0) / rx) ** 2 + ((yy - sh / 2.0) / ry) ** 2) <= 0.72

    fg = (dist > max(12.0, float(np.percentile(dist, 45)))) | center_prior
    scale_x = (x1 - x0) / sw
    scale_y = (y1 - y0) / sh
    poly = _mask_to_polygon(fg, scale_x, scale_y, num_rays=num_rays)
    if len(poly) >= 6:
        shifted: list[float] = []
        for idx in range(0, len(poly), 2):
            shifted.extend([round(x0 + poly[idx], 1), round(y0 + poly[idx + 1], 1)])
        area_px2 = max(1, int(round(float(fg.sum()) * scale_x * scale_y)))
        return shifted, area_px2

    # Fallback smooth inscribed ellipse
    cx, cy = bx + bw / 2.0, by + bh / 2.0
    erx, ery = bw * 0.46, bh * 0.46
    ellipse_poly: list[float] = []
    for k in range(num_rays):
        theta = (2.0 * math.pi * k) / num_rays
        ellipse_poly.extend([round(cx + erx * math.cos(theta), 1), round(cy + ery * math.sin(theta), 1)])
    return ellipse_poly, max(1, int(round(math.pi * erx * ery)))


def analyze_detected_objects(
    im: Image.Image,
    filename: str,
    detections: list[tuple[list[float], float]],
    classify_batch_fn: Callable[[list[Image.Image]], list[dict]],
    confidence_threshold: float = 0.60,
    model_version: str | None = None,
    detector_version: str | None = None,
) -> dict:
    """
    Analyze an image using Faster R-CNN bounding boxes + EfficientNet-B0 classifier crops.
    Falls back to full-image classification if the detector yields 0 boxes.
    """
    orig_w, orig_h = im.size
    sample_arr = np.asarray(im.resize((min(128, orig_w), min(128, orig_h)), Image.Resampling.BILINEAR), dtype=np.float32)
    env_vi = _estimate_custom_environment(sample_arr)

    used_full_fallback = False
    box_items: list[tuple[float, float, float, float, float]] = []
    for (x1, y1, x2, y2), det_score in detections:
        bx = max(0.0, float(x1))
        by = max(0.0, float(y1))
        bw = max(4.0, min(float(orig_w) - bx, float(x2) - bx))
        bh = max(4.0, min(float(orig_h) - by, float(y2) - by))
        box_items.append((bx, by, bw, bh, float(det_score)))

    if not box_items:
        used_full_fallback = True
        pad_x, pad_y = orig_w * 0.08, orig_h * 0.08
        box_items = [(pad_x, pad_y, max(8.0, orig_w - 2 * pad_x), max(8.0, orig_h - 2 * pad_y), 1.0)]

    crops: list[Image.Image] = []
    for bx, by, bw, bh, _ in box_items:
        if used_full_fallback:
            crops.append(im)
        else:
            pad = 0.1 * max(bw, bh)
            crop_box = (
                max(0, int(bx - pad)),
                max(0, int(by - pad)),
                min(orig_w, int(bx + bw + pad)),
                min(orig_h, int(by + bh + pad)),
            )
            crop_im = im.crop(crop_box) if (crop_box[2] - crop_box[0] >= 12 and crop_box[3] - crop_box[1] >= 12) else im
            crops.append(crop_im)

    clf_results = classify_batch_fn(crops) if crops else []
    objects: list[dict] = []

    for idx, ((bx, by, bw, bh, det_score), r) in enumerate(zip(box_items, clf_results)):
        fine_key = r["label"]
        conf = float(r["confidence"])
        detail = TRAIN_AI_CLASS_DETAIL.get(fine_key) or FINE_CLASS_DETAIL.get(
            fine_key,
            ("Rác chưa phân loại", "Rác khác", "Rác thông thường", "rac_con_lai", "#64748b"),
        )
        name_vi, super_vi, treat_vi, wg, color = detail

        if r.get("group") == "khong_ro" or conf < max(0.35, confidence_threshold * 0.65):
            if conf < 0.35:
                wg = "khong_ro"
                treat_vi = "Cần xác nhận thủ công"

        poly, area_px2 = _box_mask_polygon(im, bx, by, bw, bh, num_rays=28)
        objects.append({
            "index": idx,
            "name_detail": name_vi,
            "group_detail": super_vi,
            "treatment_label": treat_vi,
            "waste_group": wg,
            "waste_group_name": WASTE_GROUP_NAMES.get(wg, wg),
            "color": color,
            "area_px2": area_px2,
            "confidence": round(conf, 4),
            "detector_score": round(det_score, 3),
            "fine_class": fine_key,
            "bbox": [round(bx, 1), round(by, 1), round(bw, 1), round(bh, 1)],
            "segmentation": [poly],
        })

    clean_name = Path(filename or "anh_tai_len.jpg").stem
    payload = _finalize_payload(
        is_taco=False,
        taco_id=None,
        title=f"Ảnh tải lên ({clean_name})",
        width=orig_w,
        height=orig_h,
        environment=env_vi,
        objects=objects,
    )
    payload["model_version"] = model_version
    payload["detector_version"] = detector_version
    payload["used_full_fallback"] = used_full_fallback
    return payload


def _finalize_payload(
    is_taco: bool,
    taco_id: int | None,
    title: str,
    width: int,
    height: int,
    environment: str,
    objects: list[dict],
) -> dict:
    treat_counts: dict[str, dict] = {}
    campus_counts: dict[str, int] = {}

    for obj in objects:
        t_lbl = obj["treatment_label"]
        wg = obj["waste_group"]
        if t_lbl not in treat_counts:
            treat_counts[t_lbl] = {
                "label": t_lbl,
                "count": 0,
                "waste_group": wg,
                "color": obj["color"],
            }
        treat_counts[t_lbl]["count"] += 1
        campus_counts[wg] = campus_counts.get(wg, 0) + 1

    treatment_stats = sorted(treat_counts.values(), key=lambda x: x["count"], reverse=True)
    campus_stats = [
        {
            "waste_group": wg,
            "waste_group_name": WASTE_GROUP_NAMES.get(wg, wg),
            "count": cnt,
        }
        for wg, cnt in sorted(campus_counts.items(), key=lambda item: item[1], reverse=True)
    ]

    if objects:
        # Dominant waste group by count (tie-broken by largest area object)
        dominant_wg = campus_stats[0]["waste_group"]
        largest_in_dom = max(
            (o for o in objects if o["waste_group"] == dominant_wg),
            key=lambda o: o["area_px2"],
        )
        dominant_label = largest_in_dom["name_detail"]
    else:
        dominant_wg = "khong_ro"
        dominant_label = "Không rõ"

    return {
        "ok": True,
        "is_taco": is_taco,
        "taco_id": taco_id,
        "title": title,
        "width": width,
        "height": height,
        "environment": environment,
        "object_count": len(objects),
        "objects": objects,
        "treatment_stats": treatment_stats,
        "campus_stats": campus_stats,
        "dominant_waste_group": dominant_wg,
        "dominant_waste_group_name": WASTE_GROUP_NAMES.get(dominant_wg, dominant_wg),
        "dominant_waste_label": dominant_label,
    }


SCENE_ENGINE = TacoSceneEngine()
