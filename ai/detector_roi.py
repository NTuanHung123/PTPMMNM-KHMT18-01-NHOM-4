"""Optional 1-class EfficientDet ROI detector using best-checkpoint-003epoch.bin.

The existing checkpoint in the repo was trained with num_classes=1 (trash localization).
When enabled (AI_ENABLE_ROI_DETECTOR=1 and effdet installed), this module crops the
highest-confidence trash region before passing it to the 4-class classifier.
"""

from __future__ import annotations

import os
from pathlib import Path
from typing import Optional

from PIL import Image


class TrashROIDetector:
    """Lazy-loaded EfficientDet-D4 single-class trash ROI detector."""

    def __init__(self, checkpoint_path: Path, score_threshold: float = 0.35) -> None:
        self.checkpoint_path = checkpoint_path
        self.score_threshold = score_threshold
        self.enabled = os.getenv("AI_ENABLE_ROI_DETECTOR", "0") == "1"
        self._model = None
        self._load_error: Optional[str] = None

    @property
    def is_ready(self) -> bool:
        return self._model is not None

    @property
    def load_error(self) -> Optional[str]:
        return self._load_error

    def load(self) -> bool:
        if not self.enabled or not self.checkpoint_path.exists():
            return False
        try:
            import torch
            from effdet import DetBenchPredict, EfficientDet, get_efficientdet_config

            config = get_efficientdet_config("tf_efficientdet_d4")
            config.num_classes = 1
            config.image_size = (512, 512)
            net = EfficientDet(config, pretrained_backbone=False)
            ckpt = torch.load(self.checkpoint_path, map_location="cpu", weights_only=False)
            net.load_state_dict(ckpt["model_state_dict"], strict=True)
            net.eval()
            self._model = DetBenchPredict(net)
            return True
        except Exception as exc:
            self._load_error = str(exc)
            self._model = None
            return False

    def crop_primary_roi(self, image: Image.Image) -> tuple[Image.Image, Optional[list[float]]]:
        """Return cropped ROI and [x1, y1, x2, y2] in original pixel coords if found."""
        if self._model is None:
            return image, None

        import numpy as np
        import torch

        orig_w, orig_h = image.size
        resized = image.resize((512, 512))
        arr = np.asarray(resized, dtype=np.float32) / 255.0
        mean = np.array([0.485, 0.456, 0.406], dtype=np.float32)
        std = np.array([0.229, 0.224, 0.225], dtype=np.float32)
        arr = (arr - mean) / std
        tensor = torch.from_numpy(arr.transpose(2, 0, 1)).unsqueeze(0)

        with torch.no_grad():
            detections = self._model(tensor)[0].cpu().numpy()

        best_box = None
        best_score = self.score_threshold
        for x1, y1, x2, y2, score, _cls in detections:
            if score >= best_score and x2 > x1 and y2 > y1:
                best_score = float(score)
                best_box = [
                    max(0.0, float(x1) * orig_w / 512.0),
                    max(0.0, float(y1) * orig_h / 512.0),
                    min(float(orig_w), float(x2) * orig_w / 512.0),
                    min(float(orig_h), float(y2) * orig_h / 512.0),
                ]

        if best_box is None:
            return image, None

        crop = image.crop((int(best_box[0]), int(best_box[1]), int(best_box[2]), int(best_box[3])))
        if crop.width < 16 or crop.height < 16:
            return image, None
        return crop, best_box
