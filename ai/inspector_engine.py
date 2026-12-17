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
from scipy import ndimage

from taco_mapping import (
    FINE_CLASS_DETAIL,
    SCENE_CATEGORY_VI,
    TACO_CATEGORIES_DETAIL,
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


def analyze_custom_pil_image(
    im: Image.Image,
    filename: str,
    classify_crop_fn: Callable[[Image.Image], tuple[str, float]],
) -> dict:
    orig_w, orig_h = im.size
    max_side = 320
    scale = min(1.0, max_side / max(1, max(orig_w, orig_h)))
    work_w = max(32, int(round(orig_w * scale)))
    work_h = max(32, int(round(orig_h * scale)))

    small = im.resize((work_w, work_h), Image.Resampling.BILINEAR)
    arr = np.asarray(small, dtype=np.float32)
    env_vi = _estimate_custom_environment(arr)

    # Border background model + spatial center prior
    margin = max(2, min(work_w, work_h) // 16)
    border_pixels = np.concatenate(
        [
            arr[:margin, :, :].reshape(-1, 3),
            arr[-margin:, :, :].reshape(-1, 3),
            arr[:, :margin, :].reshape(-1, 3),
            arr[:, -margin:, :].reshape(-1, 3),
        ],
        axis=0,
    )
    bg_med = np.median(border_pixels, axis=0)
    color_dist = np.linalg.norm(arr - bg_med, axis=2)

    # Local gradient energy helps catch transparent/clear plastic bottles
    gx = np.abs(np.diff(arr.mean(axis=2), axis=1, prepend=arr[:, :1, :].mean(axis=2)))
    gy = np.abs(np.diff(arr.mean(axis=2), axis=0, prepend=arr[:1, :, :].mean(axis=2)))
    grad = ndimage.gaussian_filter(gx + gy, sigma=2.0)

    score = color_dist + 1.4 * grad
    thresh = float(np.percentile(score, 66))
    fg = score > max(14.0, thresh)
    fg = ndimage.binary_closing(fg, structure=np.ones((5, 5)))
    fg = ndimage.binary_fill_holes(fg)
    fg = ndimage.binary_opening(fg, structure=np.ones((3, 3)))

    labeled, num_comp = ndimage.label(fg)
    total_px = work_w * work_h
    min_area = max(36, int(total_px * 0.015))
    max_area = int(total_px * 0.92)

    scale_x = orig_w / work_w
    scale_y = orig_h / work_h

    candidates = []
    for comp_id in range(1, num_comp + 1):
        comp = labeled == comp_id
        area_small = int(comp.sum())
        if area_small < min_area or area_small > max_area:
            continue
        ys, xs = np.nonzero(comp)
        x0, x1 = int(xs.min()), int(xs.max())
        y0, y1 = int(ys.min()), int(ys.max())
        candidates.append((area_small, comp, (x0, y0, x1, y1)))

    candidates.sort(key=lambda item: item[0], reverse=True)
    candidates = candidates[:6]

    # Fallback if photo is very close-up or uniform: segment central salient region
    if not candidates:
        pad_w, pad_h = int(work_w * 0.14), int(work_h * 0.14)
        fallback_mask = np.zeros((work_h, work_w), dtype=bool)
        yy, xx = np.ogrid[:work_h, :work_w]
        rx = max(8.0, (work_w - 2 * pad_w) * 0.48)
        ry = max(8.0, (work_h - 2 * pad_h) * 0.48)
        ellipse = (((xx - work_w / 2.0) / rx) ** 2 + ((yy - work_h / 2.0) / ry) ** 2) <= 1.0
        fallback_mask[ellipse] = True
        candidates = [(int(fallback_mask.sum()), fallback_mask, (pad_w, pad_h, work_w - pad_w, work_h - pad_h))]

    objects = []
    for idx, (area_small, comp, (x0, y0, x1, y1)) in enumerate(candidates):
        bx = round(x0 * scale_x, 1)
        by = round(y0 * scale_y, 1)
        bw = round(max(8.0, (x1 - x0 + 1) * scale_x), 1)
        bh = round(max(8.0, (y1 - y0 + 1) * scale_y), 1)

        pad_x = bw * 0.12
        pad_y = bh * 0.12
        crop_box = (
            max(0, int(bx - pad_x)),
            max(0, int(by - pad_y)),
            min(orig_w, int(bx + bw + pad_x)),
            min(orig_h, int(by + bh + pad_y)),
        )
        crop_im = im.crop(crop_box) if (crop_box[2] - crop_box[0] >= 12 and crop_box[3] - crop_box[1] >= 12) else im
        fine_key, conf = classify_crop_fn(crop_im)
        name_vi, super_vi, treat_vi, wg, color = FINE_CLASS_DETAIL.get(
            fine_key,
            ("Rác chưa phân loại", "Rác khác", "Rác thông thường", "rac_con_lai", "#64748b"),
        )

        poly = _mask_to_polygon(comp, scale_x, scale_y, num_rays=36)
        if len(poly) < 6:
            poly = [bx, by, bx + bw, by, bx + bw, by + bh, bx, by + bh]

        area_orig = int(round(area_small * scale_x * scale_y))
        objects.append({
            "index": idx,
            "name_detail": name_vi,
            "group_detail": super_vi,
            "treatment_label": treat_vi,
            "waste_group": wg,
            "waste_group_name": WASTE_GROUP_NAMES.get(wg, wg),
            "color": color,
            "area_px2": area_orig,
            "confidence": round(float(conf), 4),
            "bbox": [bx, by, bw, bh],
            "segmentation": [poly],
        })

    clean_name = Path(filename or "anh_tai_len.jpg").stem
    return _finalize_payload(
        is_taco=False,
        taco_id=None,
        title=f"Ảnh tải lên ({clean_name})",
        width=orig_w,
        height=orig_h,
        environment=env_vi,
        objects=objects,
    )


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
