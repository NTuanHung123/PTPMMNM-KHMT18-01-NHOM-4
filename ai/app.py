"""FastAPI service for 4-class waste recognition."""

from __future__ import annotations

import io
import json
import os
import time
from contextlib import asynccontextmanager
from typing import Any

import torch
import torch.nn.functional as F
from fastapi import FastAPI, File, Form, HTTPException, UploadFile
from PIL import Image, ImageOps, UnidentifiedImageError
from torchvision import transforms

from config import (
    CLASSES_4,
    CLASS_METADATA,
    CONFIDENCE_THRESHOLD,
    LABELS_PATH,
    MAX_IMAGE_BYTES,
    MODEL_PATH,
    ROI_CHECKPOINT_PATH,
)
from detector_roi import TrashROIDetector
from train_classifier import build_model


class WasteInferenceEngine:
    """Loads the trained 4-class PyTorch classifier and runs CPU/GPU inference."""

    def __init__(self) -> None:
        self.device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        self.model = None
        self.classes: list[str] = list(CLASSES_4)
        self.img_size: int = 224
        self.model_version: str = "untrained"
        self.model_mode: str = "not_loaded"
        self.roi_detector = TrashROIDetector(ROI_CHECKPOINT_PATH)
        self.allow_untrained_demo = os.getenv("AI_ALLOW_UNTRAINED_DEMO", "1") == "1"

    def load(self) -> None:
        self.roi_detector.load()

        if MODEL_PATH.exists():
            ckpt = torch.load(MODEL_PATH, map_location=self.device, weights_only=False)
            arch = ckpt.get("arch", "mobilenet_v3_large")
            self.img_size = int(ckpt.get("img_size", 224))
            self.classes = list(ckpt.get("classes", CLASSES_4))
            model, _ = build_model(arch, num_classes=len(self.classes), pretrained=False)
            model.load_state_dict(ckpt["model_state_dict"])
            model.to(self.device)
            model.eval()
            self.model = model
            self.model_mode = "trained_checkpoint"
            if LABELS_PATH.exists():
                labels_json = json.loads(LABELS_PATH.read_text(encoding="utf-8"))
                self.model_version = labels_json.get("model_version", f"{arch}_4class")
            else:
                self.model_version = f"{arch}_4class_e{ckpt.get('epoch', '?')}"
        elif self.allow_untrained_demo:
            self.model_mode = "demo_untrained_fallback"
            self.model_version = "demo_color_heuristic_v1"
        else:
            self.model_mode = "missing_model"

    def _preprocess(self, image: Image.Image) -> torch.Tensor:
        tf = transforms.Compose([
            transforms.Resize((self.img_size, self.img_size)),
            transforms.ToTensor(),
            transforms.Normalize([0.485, 0.456, 0.406], [0.229, 0.224, 0.225]),
        ])
        return tf(image).unsqueeze(0).to(self.device)

    def _demo_heuristic_probs(self, image: Image.Image) -> dict[str, float]:
        """Deterministic lightweight visual heuristic ONLY when no trained weights exist yet."""
        small = image.resize((64, 64))
        pixels = list(small.getdata())
        n = len(pixels)
        avg_r = sum(p[0] for p in pixels) / n
        avg_g = sum(p[1] for p in pixels) / n
        avg_b = sum(p[2] for p in pixels) / n
        brightness = (avg_r + avg_g + avg_b) / 3.0

        # Simple visual cues for local integration testing before model training
        if avg_g > avg_r + 8 and avg_g > avg_b + 5:
            scores = {"tai_che": 0.22, "huu_co": 0.60, "nguy_hai": 0.06, "rac_con_lai": 0.12}
        elif avg_r > avg_g + 25 and avg_r > avg_b + 25:
            scores = {"tai_che": 0.15, "huu_co": 0.12, "nguy_hai": 0.61, "rac_con_lai": 0.12}
        elif brightness > 155:
            scores = {"tai_che": 0.64, "huu_co": 0.08, "nguy_hai": 0.06, "rac_con_lai": 0.22}
        else:
            scores = {"tai_che": 0.34, "huu_co": 0.16, "nguy_hai": 0.12, "rac_con_lai": 0.38}
        return scores

    def predict(self, image: Image.Image, threshold: float) -> dict[str, Any]:
        t0 = time.perf_counter()
        roi_image, roi_box = self.roi_detector.crop_primary_roi(image)

        if self.model is not None:
            tensor = self._preprocess(roi_image)
            with torch.no_grad():
                logits = self.model(tensor)
                probs_tensor = F.softmax(logits, dim=1)[0].cpu()
            probs = {cls_name: round(float(probs_tensor[i]), 4) for i, cls_name in enumerate(self.classes)}
        elif self.allow_untrained_demo:
            probs = self._demo_heuristic_probs(roi_image)
        else:
            raise RuntimeError("Trained model weights not found. Run ai/train_classifier.py first.")

        best_code = max(probs, key=lambda k: probs[k])
        confidence = float(probs[best_code])
        uncertain = confidence < threshold
        meta = CLASS_METADATA[best_code]
        elapsed_ms = round((time.perf_counter() - t0) * 1000, 2)

        return {
            "waste_code": best_code,
            "name_vi": meta["name_vi"],
            "parent_group": meta["parent_group"],
            "parent_group_vi": meta["parent_group_vi"],
            "badge_color": meta["badge_color"],
            "default_instruction": meta["default_instruction"],
            "confidence": round(confidence, 4),
            "threshold": threshold,
            "uncertain": uncertain,
            "message": (
                "Độ tin cậy chưa cao. Vui lòng chụp lại rõ hơn hoặc chọn thủ công nhóm rác bên dưới."
                if uncertain
                else f"Nhận diện: {meta['name_vi']} ({meta['parent_group_vi']})."
            ),
            "probabilities": probs,
            "roi_box": roi_box,
            "model_version": self.model_version,
            "model_mode": self.model_mode,
            "inference_ms": elapsed_ms,
        }


engine = WasteInferenceEngine()


@asynccontextmanager
async def lifespan(_app: FastAPI):
    engine.load()
    yield


app = FastAPI(
    title="Campus Waste Classification AI Service",
    version="1.0.0",
    description="4-class waste recognition API (tai_che, huu_co, nguy_hai, rac_con_lai)",
    lifespan=lifespan,
)


@app.get("/health")
def health() -> dict[str, Any]:
    return {
        "status": "ok" if engine.model_mode != "missing_model" else "degraded",
        "model_mode": engine.model_mode,
        "model_version": engine.model_version,
        "classes": engine.classes,
        "roi_detector_ready": engine.roi_detector.is_ready,
        "confidence_threshold": CONFIDENCE_THRESHOLD,
    }


@app.post("/predict")
async def predict(
    file: UploadFile = File(...),
    confidence_threshold: float = Form(CONFIDENCE_THRESHOLD),
) -> dict[str, Any]:
    raw_bytes = await file.read()
    if not raw_bytes:
        raise HTTPException(status_code=400, detail="Tệp ảnh rỗng.")
    if len(raw_bytes) > MAX_IMAGE_BYTES:
        raise HTTPException(status_code=413, detail="Ảnh vượt quá dung lượng cho phép (10 MB).")

    try:
        with Image.open(io.BytesIO(raw_bytes)) as img:
            rgb_image = ImageOps.exif_transpose(img).convert("RGB")
    except (UnidentifiedImageError, OSError) as exc:
        raise HTTPException(status_code=400, detail="Tệp tải lên không phải ảnh hợp lệ.") from exc

    threshold = max(0.1, min(0.95, float(confidence_threshold)))
    try:
        return engine.predict(rgb_image, threshold=threshold)
    except RuntimeError as exc:
        raise HTTPException(status_code=503, detail=str(exc)) from exc
