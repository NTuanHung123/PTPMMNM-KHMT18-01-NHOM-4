"""
FastAPI AI Service for Waste Detection & Classification (docs/API_CONTRACT.md).
Integrates:
  - Faster R-CNN MobileNetV3-Large FPN (ai/models/detector.pt) for multi-object localization
  - EfficientNet-B0 14-class classifier (ai/models/classifier.pt) for fine-grained waste classification
Runs on http://127.0.0.1:8001 by default.
"""

import base64
from contextlib import asynccontextmanager
import io
import os
from pathlib import Path

import torch
import torch.nn as nn
from fastapi import FastAPI, File, Form, HTTPException, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from PIL import Image, ImageDraw, ImageOps
from torchvision import models, transforms
from torchvision.models.detection import fasterrcnn_mobilenet_v3_large_fpn
from torchvision.models.detection.faster_rcnn import FastRCNNPredictor
from torchvision.transforms.functional import to_tensor

from inspector_engine import SCENE_ENGINE, analyze_detected_objects
from taco_mapping import TRAIN_AI_CLASS_DETAIL, WASTE_GROUP_NAMES

MODELS_DIR = Path(__file__).resolve().parent / "models"
CLASSIFIER_PATH = Path(os.getenv("AI_CLASSIFIER_PATH", str(MODELS_DIR / "classifier.pt")))
DETECTOR_PATH = Path(os.getenv("AI_DETECTOR_PATH", str(MODELS_DIR / "detector.pt")))

CONFIDENCE_THRESHOLD_ENV = os.getenv("AI_CONFIDENCE_THRESHOLD")
DET_THRESHOLD = float(os.getenv("AI_DET_THRESHOLD", "0.40"))
DET_SIZE = int(os.getenv("AI_DET_SIZE", "640"))
MAX_BYTES = 10 * 1024 * 1024
MIN_SIDE = 32
MAX_OBJECTS = 30

EVAL_TF = transforms.Compose([
    transforms.Resize((224, 224)),
    transforms.ToTensor(),
    transforms.Normalize([0.485, 0.456, 0.406], [0.229, 0.224, 0.225]),
])

_DEVICE = torch.device("cuda" if torch.cuda.is_available() else "cpu")
_CLASSIFIER = None
_CLASS_NAMES: list[str] = []
_CLF_THRESHOLD: float = 0.60
_CLF_VERSION: str | None = None

_DETECTOR = None
_DET_VERSION: str | None = None

_DRAW_COLORS = {
    "tai_che": "lime",
    "nguy_hai": "orange",
    "rac_con_lai": "red",
    "khong_ro": "yellow",
}


def _build_classifier(num_classes: int) -> nn.Module:
    model = models.efficientnet_b0(weights=None)
    model.classifier[1] = nn.Linear(model.classifier[1].in_features, num_classes)
    return model


def _build_detector(det_size: int = 640) -> nn.Module:
    model = fasterrcnn_mobilenet_v3_large_fpn(
        weights=None,
        weights_backbone=None,
        min_size=det_size,
        max_size=det_size,
    )
    in_features = model.roi_heads.box_predictor.cls_score.in_features
    model.roi_heads.box_predictor = FastRCNNPredictor(in_features, 2)
    return model


def load_models_if_available() -> bool:
    global _CLASSIFIER, _CLASS_NAMES, _CLF_THRESHOLD, _CLF_VERSION
    global _DETECTOR, _DET_VERSION

    if _CLASSIFIER is None and CLASSIFIER_PATH.is_file():
        ckpt = torch.load(CLASSIFIER_PATH, map_location=_DEVICE, weights_only=False)
        classes = list(ckpt["classes"])
        clf = _build_classifier(len(classes))
        clf.load_state_dict(ckpt["state"])
        clf.to(_DEVICE)
        clf.eval()
        _CLASSIFIER = clf
        _CLASS_NAMES = classes
        _CLF_THRESHOLD = (
            float(CONFIDENCE_THRESHOLD_ENV)
            if CONFIDENCE_THRESHOLD_ENV is not None
            else float(ckpt.get("threshold", 0.60))
        )
        _CLF_VERSION = str(ckpt.get("version", "efficientnet-b0"))

    if _DETECTOR is None and DETECTOR_PATH.is_file():
        det_ckpt = torch.load(DETECTOR_PATH, map_location=_DEVICE, weights_only=False)
        det = _build_detector(DET_SIZE)
        det.load_state_dict(det_ckpt["state"])
        det.to(_DEVICE)
        det.eval()
        _DETECTOR = det
        _DET_VERSION = str(det_ckpt.get("version", "fasterrcnn-mv3"))

    return _CLASSIFIER is not None


@asynccontextmanager
async def lifespan(_app: FastAPI):
    load_models_if_available()
    SCENE_ENGINE.ensure_loaded()
    yield


app = FastAPI(
    title="Campus Waste Detection & Classification AI Service",
    version="2.0.0",
    lifespan=lifespan,
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["*"],
    allow_headers=["*"],
)


def _decode_upload_image(raw: bytes) -> Image.Image:
    if not raw:
        raise HTTPException(status_code=400, detail="Tệp ảnh rỗng.")
    if len(raw) > MAX_BYTES:
        raise HTTPException(status_code=413, detail="Ảnh lớn hơn 10 MB.")
    try:
        with Image.open(io.BytesIO(raw)) as im:
            if im.format not in ("JPEG", "PNG", "WEBP", None):
                raise HTTPException(status_code=415, detail="Chỉ nhận JPEG, PNG, WEBP.")
            rgb = ImageOps.exif_transpose(im).convert("RGB")
    except HTTPException:
        raise
    except Exception as exc:
        raise HTTPException(status_code=400, detail=f"Không đọc được ảnh: {exc}")
    if min(rgb.size) < MIN_SIDE:
        raise HTTPException(status_code=400, detail=f"Ảnh quá nhỏ, cạnh tối thiểu {MIN_SIDE}px.")
    return rgb


def _run_detector(im: Image.Image, threshold: float = DET_THRESHOLD) -> list[tuple[list[float], float]]:
    if _DETECTOR is None:
        return []
    det_im = im.copy()
    det_im.thumbnail((1280, 1280))
    sx = im.width / max(1, det_im.width)
    sy = im.height / max(1, det_im.height)

    with torch.no_grad():
        out = _DETECTOR([to_tensor(det_im).to(_DEVICE)])[0]

    found: list[tuple[list[float], float]] = []
    for box, score in zip(out["boxes"].tolist(), out["scores"].tolist()):
        if score >= threshold:
            x1, y1, x2, y2 = box
            found.append(([x1 * sx, y1 * sy, x2 * sx, y2 * sy], float(score)))
    return found[:MAX_OBJECTS]


def _probs_to_group_result(probs: torch.Tensor, thr: float) -> dict:
    group_probs: dict[str, float] = {}
    best_fine_per_group: dict[str, tuple[float, str, str]] = {}
    fine_scores: list[dict] = []

    for idx, fine_key in enumerate(_CLASS_NAMES):
        p = float(probs[idx].item())
        name_vi, _super_vi, _treat_vi, wg, _color = TRAIN_AI_CLASS_DETAIL.get(
            fine_key,
            (fine_key, "Rác khác", "Rác thông thường", "rac_con_lai", "#64748b"),
        )
        group_probs[wg] = group_probs.get(wg, 0.0) + p
        if wg not in best_fine_per_group or p > best_fine_per_group[wg][0]:
            best_fine_per_group[wg] = (p, fine_key, name_vi)
        fine_scores.append({
            "fine_class": fine_key,
            "waste_label": name_vi,
            "waste_group": wg,
            "waste_group_name": WASTE_GROUP_NAMES.get(wg, wg),
            "probability": round(p, 4),
        })

    fine_scores.sort(key=lambda item: item["probability"], reverse=True)
    best_group = max(group_probs, key=group_probs.get)
    group_conf = float(group_probs[best_group])
    best_fine_prob, best_fine_key, best_vi_label = best_fine_per_group[best_group]

    known_groups = {k: v for k, v in group_probs.items() if k != "khong_ro"}
    suggested_group = max(known_groups, key=known_groups.get) if known_groups else "rac_con_lai"
    needs_confirmation = best_group == "khong_ro" or group_conf < thr

    return {
        "label": best_fine_key,
        "waste_label": best_vi_label,
        "group": "khong_ro" if needs_confirmation else best_group,
        "raw_group": best_group,
        "suggested_waste_group": suggested_group,
        "confidence": round(group_conf, 4),
        "fine_confidence": round(best_fine_prob, 4),
        "needs_confirmation": needs_confirmation,
        "top_predictions": fine_scores[:3],
    }


def _classify_batch(images: list[Image.Image], thr: float | None = None) -> list[dict]:
    threshold = _CLF_THRESHOLD if thr is None else thr
    batch = torch.stack([EVAL_TF(im) for im in images]).to(_DEVICE)
    with torch.no_grad():
        probs = _CLASSIFIER(batch).softmax(dim=1).cpu()
    return [_probs_to_group_result(p, threshold) for p in probs]


def predict_pil_image(im: Image.Image) -> dict:
    detections = _run_detector(im, threshold=DET_THRESHOLD)
    views: list[Image.Image] = [im]

    w, h = im.size
    if w >= 64 and h >= 64:
        cw, ch = int(w * 0.70), int(h * 0.70)
        left, top = (w - cw) // 2, (h - ch) // 2
        views.append(im.crop((left, top, left + cw, top + ch)))

    top_det_info = None
    if detections:
        # Prefer high-confidence primary object box
        (x1, y1, x2, y2), det_score = max(
            detections,
            key=lambda item: item[1] * min(1.0, ((item[0][2] - item[0][0]) * (item[0][3] - item[0][1])) / max(1.0, w * h) * 4.0),
        )
        bw, bh = x2 - x1, y2 - y1
        if min(bw, bh) >= 24:
            pad = 0.1 * max(bw, bh)
            crop_box = (
                max(0, int(x1 - pad)),
                max(0, int(y1 - pad)),
                min(w, int(x2 + pad)),
                min(h, int(y2 + pad)),
            )
            views.append(im.crop(crop_box))
            top_det_info = (det_score, bw, bh, (bw * bh) / max(1.0, w * h))

    batch = torch.stack([EVAL_TF(v) for v in views]).to(_DEVICE)
    with torch.no_grad():
        probs_each = _CLASSIFIER(batch).softmax(dim=1).cpu()

    if len(views) >= 2:
        fc_probs = 0.55 * probs_each[0] + 0.45 * probs_each[1]
    else:
        fc_probs = probs_each[0]

    if top_det_info is not None and probs_each.size(0) >= 3:
        det_probs = probs_each[2]
        det_score, bw, bh, area_ratio = top_det_info
        fc_max = float(fc_probs.max().item())
        det_max = float(det_probs.max().item())

        if fc_max >= 0.85 and area_ratio < 0.25 and det_max < fc_max:
            final_probs = 0.75 * fc_probs + 0.25 * det_probs
        elif det_score >= 0.60 and min(bw, bh) >= 36 and det_max >= fc_max:
            final_probs = 0.75 * det_probs + 0.25 * fc_probs
        else:
            final_probs = 0.55 * det_probs + 0.45 * fc_probs
    else:
        final_probs = fc_probs

    res = _probs_to_group_result(final_probs, _CLF_THRESHOLD)
    if res["needs_confirmation"]:
        sug_group = res["suggested_waste_group"]
        sug_label = next(
            (p["waste_label"] for p in res["top_predictions"] if p["waste_group"] == sug_group),
            res["waste_label"],
        )
        return {
            "waste_group": "khong_ro",
            "suggested_waste_group": sug_group,
            "waste_label": f"Nghi ngờ: {sug_label}",
            "confidence": res["confidence"],
            "fine_confidence": res["fine_confidence"],
            "needs_confirmation": True,
            "top_predictions": res["top_predictions"],
            "detected_objects_count": len(detections),
            "model_version": _CLF_VERSION,
            "detector_version": _DET_VERSION,
        }

    return {
        "waste_group": res["group"],
        "waste_label": res["waste_label"],
        "confidence": res["confidence"],
        "fine_confidence": res["fine_confidence"],
        "needs_confirmation": False,
        "top_predictions": res["top_predictions"],
        "detected_objects_count": len(detections),
        "model_version": _CLF_VERSION,
        "detector_version": _DET_VERSION,
    }


@app.get("/health")
def health():
    loaded = load_models_if_available()
    return {
        "ok": True,
        "model_loaded": loaded,
        "classifier_loaded": _CLASSIFIER is not None,
        "detector_loaded": _DETECTOR is not None,
        "model_path": str(CLASSIFIER_PATH),
        "detector_path": str(DETECTOR_PATH),
        "model_version": _CLF_VERSION if loaded else None,
        "detector_version": _DET_VERSION,
        "threshold": _CLF_THRESHOLD,
        "classes": _CLASS_NAMES,
        "device": str(_DEVICE),
    }


@app.post("/predict")
async def predict(image: UploadFile = File(...)):
    if not load_models_if_available():
        raise HTTPException(
            status_code=503,
            detail="Model chưa sẵn sàng. Hãy kiểm tra ai/models/classifier.pt và ai/models/detector.pt.",
        )
    rgb = _decode_upload_image(await image.read())
    return predict_pil_image(rgb)


@app.post("/detect")
async def detect(
    file: UploadFile = File(...),
    threshold: float = DET_THRESHOLD,
    confidence: float | None = None,
):
    if not load_models_if_available() or _DETECTOR is None:
        raise HTTPException(status_code=503, detail="Chưa có classifier.pt hoặc detector.pt")
    img = _decode_upload_image(await file.read())
    img.thumbnail((1280, 1280))
    found = _run_detector(img, threshold=threshold)
    crops = []
    for (x1, y1, x2, y2), _ in found:
        pad = 0.1 * max(x2 - x1, y2 - y1)
        crops.append(
            img.crop((
                int(max(0, x1 - pad)),
                int(max(0, y1 - pad)),
                int(min(img.width, x2 + pad)),
                int(min(img.height, y2 + pad)),
            ))
        )
    clf_thr = None if confidence is None else min(max(confidence, 0.1), 0.95)
    results = _classify_batch(crops, clf_thr) if crops else []

    draw = ImageDraw.Draw(img)
    objects = []
    for ((x1, y1, x2, y2), score), r in zip(found, results):
        color = _DRAW_COLORS.get(r["group"], "yellow")
        dx, dy = (x2 - x1) * 0.15, (y2 - y1) * 0.15
        draw.ellipse((x1 - dx, y1 - dy, x2 + dx, y2 + dy), outline=color, width=4)
        pos = (max(0, x1), max(0, y1 - dy - 20))
        text = f"{r['label']} {r['confidence']:.0%}"
        draw.rectangle(draw.textbbox(pos, text, font_size=18), fill="black")
        draw.text(pos, text, fill=color, font_size=18)
        objects.append({
            "label": r["label"],
            "waste_label": r["waste_label"],
            "group": r["group"],
            "confidence": r["confidence"],
            "box": [round(v) for v in (x1, y1, x2, y2)],
            "detector_score": round(score, 3),
        })

    buf = io.BytesIO()
    img.save(buf, "JPEG", quality=90)
    return {
        "objects": objects,
        "image": base64.b64encode(buf.getvalue()).decode(),
        "classifier_version": _CLF_VERSION,
        "detector_version": _DET_VERSION,
    }


@app.get("/taco_scene")
def taco_scene(taco_id: int | None = None):
    picked = SCENE_ENGINE.pick_scene(taco_id=taco_id, prefer_multi=(taco_id is None))
    if picked is None:
        raise HTTPException(status_code=404, detail="Không tìm thấy ảnh TACO trên máy chủ.")
    analysis = SCENE_ENGINE.analyze_taco_id(picked["taco_id"])
    return {
        "ok": True,
        "taco_id": picked["taco_id"],
        "file_name": picked["file_name"],
        "total_pool": picked["total_pool"],
        "analysis": analysis,
    }


@app.post("/analyze")
async def analyze(
    image: UploadFile | None = File(default=None),
    taco_id: int | None = Form(default=None),
    threshold: float = Form(default=DET_THRESHOLD),
):
    if taco_id is not None:
        res = SCENE_ENGINE.analyze_taco_id(int(taco_id))
        if res is not None:
            return res

    if image is None:
        raise HTTPException(status_code=400, detail="Thiếu tệp ảnh hoặc taco_id.")

    raw = await image.read()
    if not raw:
        raise HTTPException(status_code=400, detail="Tệp ảnh rỗng.")

    matched_id = SCENE_ENGINE.match_bytes(raw)
    if matched_id is not None:
        res = SCENE_ENGINE.analyze_taco_id(matched_id)
        if res is not None:
            return res

    if not load_models_if_available():
        raise HTTPException(status_code=503, detail="Model AI chưa sẵn sàng.")

    rgb = _decode_upload_image(raw)
    detections = _run_detector(rgb, threshold=threshold)
    if not detections and threshold > 0.25:
        detections = _run_detector(rgb, threshold=0.25)

    return analyze_detected_objects(
        rgb,
        image.filename or "upload.jpg",
        detections,
        _classify_batch,
        confidence_threshold=_CLF_THRESHOLD,
        model_version=_CLF_VERSION,
        detector_version=_DET_VERSION,
    )


if __name__ == "__main__":
    import uvicorn

    uvicorn.run("app:app", host="127.0.0.1", port=8001, reload=False)
