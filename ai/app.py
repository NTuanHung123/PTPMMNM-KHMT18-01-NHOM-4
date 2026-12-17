"""
FastAPI AI Service for Waste Classification (docs/API_CONTRACT.md).
Runs on http://127.0.0.1:8001 by default.
"""

from contextlib import asynccontextmanager
import io
import os
from pathlib import Path

import torch
import torch.nn as nn
from fastapi import FastAPI, File, Form, HTTPException, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from PIL import Image, ImageOps
from torchvision import models, transforms

from inspector_engine import SCENE_ENGINE, analyze_custom_pil_image
from taco_mapping import FINE_CLASSES, WASTE_GROUP_NAMES

MODEL_PATH = Path(
    os.getenv(
        "AI_MODEL_PATH",
        str(Path(__file__).resolve().parent / "models" / "taco_mobilenetv3.pth"),
    )
)
CONFIDENCE_THRESHOLD = float(os.getenv("AI_CONFIDENCE_THRESHOLD", "0.60"))

INFER_TRANSFORM = transforms.Compose([
    transforms.Resize((224, 224)),
    transforms.ToTensor(),
    transforms.Normalize([0.485, 0.456, 0.406], [0.229, 0.224, 0.225]),
])

_DEVICE = torch.device("cuda" if torch.cuda.is_available() else "cpu")
_MODEL = None
_CLASS_NAMES: list[str] = []
_MODEL_VERSION = "taco-mobilenetv3-v1"


def load_model_if_available() -> bool:
    global _MODEL, _CLASS_NAMES, _MODEL_VERSION
    if _MODEL is not None:
        return True
    if not MODEL_PATH.is_file():
        return False

    ckpt = torch.load(MODEL_PATH, map_location=_DEVICE, weights_only=False)
    class_names = ckpt["class_names"]
    model = models.mobilenet_v3_small(weights=None)
    in_features = model.classifier[3].in_features
    model.classifier[3] = nn.Linear(in_features, len(class_names))
    model.load_state_dict(ckpt["model_state_dict"])
    model.to(_DEVICE)
    model.eval()

    _MODEL = model
    _CLASS_NAMES = class_names
    _MODEL_VERSION = ckpt.get("model_version", "taco-mobilenetv3-v1")
    return True


@asynccontextmanager
async def lifespan(_app: FastAPI):
    load_model_if_available()
    SCENE_ENGINE.ensure_loaded()
    yield


app = FastAPI(
    title="Campus Waste TACO AI Service",
    version="1.0.0",
    lifespan=lifespan,
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["*"],
    allow_headers=["*"],
)


def _build_multi_crop_batch(im: Image.Image) -> torch.Tensor:
    """Combine full-frame view and 70% center-crop view for uncropped user photos."""
    w, h = im.size
    views = [INFER_TRANSFORM(im)]
    if w >= 64 and h >= 64:
        cw, ch = int(w * 0.70), int(h * 0.70)
        left = (w - cw) // 2
        top = (h - ch) // 2
        center = im.crop((left, top, left + cw, top + ch))
        views.append(INFER_TRANSFORM(center))
    return torch.stack(views, dim=0).to(_DEVICE)


def classify_pil_image(im: Image.Image) -> dict:
    batch = _build_multi_crop_batch(im)
    with torch.no_grad():
        logits = _MODEL(batch)
        # Weighted average: full view (0.55) + center object view (0.45)
        probs_each = torch.softmax(logits, dim=1)
        if probs_each.size(0) == 2:
            probs = 0.55 * probs_each[0] + 0.45 * probs_each[1]
        else:
            probs = probs_each[0]

    # Aggregate posterior probability over the 4 standard waste groups
    group_probs: dict[str, float] = {}
    best_fine_per_group: dict[str, tuple[float, str]] = {}
    fine_scores: list[dict] = []

    for idx, fine_key in enumerate(_CLASS_NAMES):
        p = float(probs[idx].item())
        wg, vi_label = FINE_CLASSES.get(fine_key, ("rac_con_lai", fine_key))
        group_probs[wg] = group_probs.get(wg, 0.0) + p
        if wg not in best_fine_per_group or p > best_fine_per_group[wg][0]:
            best_fine_per_group[wg] = (p, vi_label)
        fine_scores.append({
            "fine_class": fine_key,
            "waste_label": vi_label,
            "waste_group": wg,
            "waste_group_name": WASTE_GROUP_NAMES.get(wg, wg),
            "probability": round(p, 4),
        })

    fine_scores.sort(key=lambda item: item["probability"], reverse=True)
    best_group = max(group_probs, key=group_probs.get)
    group_confidence = round(float(group_probs[best_group]), 4)
    best_fine_prob, best_label = best_fine_per_group[best_group]
    needs_confirmation = group_confidence < CONFIDENCE_THRESHOLD

    if needs_confirmation:
        return {
            "waste_group": "khong_ro",
            "suggested_waste_group": best_group,
            "waste_label": f"Nghi ngờ: {best_label}",
            "confidence": group_confidence,
            "fine_confidence": round(float(best_fine_prob), 4),
            "needs_confirmation": True,
            "top_predictions": fine_scores[:3],
            "model_version": _MODEL_VERSION,
        }

    return {
        "waste_group": best_group,
        "waste_label": best_label,
        "confidence": group_confidence,
        "fine_confidence": round(float(best_fine_prob), 4),
        "needs_confirmation": False,
        "top_predictions": fine_scores[:3],
        "model_version": _MODEL_VERSION,
    }


@app.get("/health")
def health():
    loaded = load_model_if_available()
    return {
        "ok": True,
        "model_loaded": loaded,
        "model_path": str(MODEL_PATH),
        "model_version": _MODEL_VERSION if loaded else None,
        "device": str(_DEVICE),
    }


@app.post("/predict")
async def predict(image: UploadFile = File(...)):
    if not load_model_if_available():
        raise HTTPException(
            status_code=503,
            detail="Model chưa được huấn luyện. Hãy chạy ai/download_taco.py và ai/train_taco.py trước.",
        )

    raw = await image.read()
    if not raw:
        raise HTTPException(status_code=400, detail="Tệp ảnh rỗng.")

    try:
        with Image.open(io.BytesIO(raw)) as im:
            rgb = ImageOps.exif_transpose(im).convert("RGB")
            return classify_pil_image(rgb)
    except HTTPException:
        raise
    except Exception as exc:
        raise HTTPException(status_code=400, detail=f"Không đọc được ảnh: {exc}")


def _classify_crop_fine(crop_im: Image.Image) -> tuple[str, float]:
    batch = _build_multi_crop_batch(crop_im)
    with torch.no_grad():
        logits = _MODEL(batch)
        probs_each = torch.softmax(logits, dim=1)
        probs = (0.55 * probs_each[0] + 0.45 * probs_each[1]) if probs_each.size(0) == 2 else probs_each[0]
    group_probs: dict[str, float] = {}
    best_fine_in_group: dict[str, tuple[float, str]] = {}
    for idx, fine_key in enumerate(_CLASS_NAMES):
        p = float(probs[idx].item())
        wg, _ = FINE_CLASSES.get(fine_key, ("rac_con_lai", fine_key))
        group_probs[wg] = group_probs.get(wg, 0.0) + p
        if wg not in best_fine_in_group or p > best_fine_in_group[wg][0]:
            best_fine_in_group[wg] = (p, fine_key)
    best_group = max(group_probs, key=group_probs.get)
    return best_fine_in_group[best_group][1], group_probs[best_group]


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

    # Nếu ảnh tải lên khớp với một ảnh gốc trong bộ TACO -> trả về toàn bộ Mask/Box chuẩn
    matched_id = SCENE_ENGINE.match_bytes(raw)
    if matched_id is not None:
        res = SCENE_ENGINE.analyze_taco_id(matched_id)
        if res is not None:
            return res

    if not load_model_if_available():
        raise HTTPException(status_code=503, detail="Model AI chưa sẵn sàng.")

    try:
        with Image.open(io.BytesIO(raw)) as im:
            rgb = ImageOps.exif_transpose(im).convert("RGB")
            return analyze_custom_pil_image(rgb, image.filename or "upload.jpg", _classify_crop_fine)
    except Exception as exc:
        raise HTTPException(status_code=400, detail=f"Không phân tích được ảnh: {exc}")


if __name__ == "__main__":
    import uvicorn

    uvicorn.run("app:app", host="127.0.0.1", port=8001, reload=False)
