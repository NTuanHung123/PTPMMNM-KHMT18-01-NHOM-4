"""Unit & API tests for the 4-class AI service."""

from __future__ import annotations

import io
import sys
from pathlib import Path

from fastapi.testclient import TestClient
from PIL import Image

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from app import app  # noqa: E402
from config import CLASSES_4, TACO_CAT_ID_TO_CLASS  # noqa: E402


def test_taco_60_categories_mapped_completely() -> None:
    assert set(TACO_CAT_ID_TO_CLASS.keys()) == set(range(60))
    assert set(TACO_CAT_ID_TO_CLASS.values()) == set(CLASSES_4)


def test_health_and_predict_endpoints() -> None:
    with TestClient(app) as client:
        health_res = client.get("/health")
        assert health_res.status_code == 200
        hdata = health_res.json()
        assert hdata["status"] == "ok"
        assert hdata["classes"] == CLASSES_4

        buf = io.BytesIO()
        Image.new("RGB", (256, 256), color=(220, 225, 230)).save(buf, format="JPEG")
        buf.seek(0)

        pred_res = client.post(
            "/predict",
            files={"file": ("sample.jpg", buf, "image/jpeg")},
        )
        assert pred_res.status_code == 200
        pdata = pred_res.json()
        assert pdata["waste_code"] in CLASSES_4
        assert 0.0 <= pdata["confidence"] <= 1.0
        assert set(pdata["probabilities"].keys()) == set(CLASSES_4)
        assert abs(sum(pdata["probabilities"].values()) - 1.0) < 0.02


def test_reject_invalid_upload() -> None:
    with TestClient(app) as client:
        res = client.post(
            "/predict",
            files={"file": ("bad.txt", io.BytesIO(b"not-an-image"), "text/plain")},
        )
        assert res.status_code == 400
