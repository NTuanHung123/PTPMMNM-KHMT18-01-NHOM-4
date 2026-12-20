"""Dịch vụ nhận diện: uvicorn app:app --port 8000
POST /detect  : ảnh có nhiều vật -> khoanh tròn, nhãn chi tiết, nhóm
POST /predict : ảnh một vật -> nhãn chi tiết, nhóm
GET  /health  : phiên bản mô hình"""
import base64, io, os
from pathlib import Path
import torch
from typing import Optional
from fastapi import FastAPI, File, HTTPException, UploadFile
from fastapi.responses import HTMLResponse
from PIL import Image, ImageDraw, ImageOps
from torchvision.transforms.functional import to_tensor
import train, train_detect
from common import GROUPS, GROUP_OF

MAX_BYTES, MIN_SIDE, MAX_OBJECTS = 10 * 1024 * 1024, 64, 30
COLORS = {"tai_che": "lime", "khong_tai_che": "red", "khong_xac_dinh": "yellow"}

ckpt = torch.load("classifier.pt", map_location="cpu")
classes = ckpt["classes"]
THRESHOLD = float(os.environ.get("WASTE_THRESHOLD", ckpt["threshold"]))  # có thể đổi bằng biến môi trường
GROUP_CLASSES = {g: [k for k, c in enumerate(classes) if GROUP_OF[c] == g] for g in GROUPS}
classifier = train.build(len(classes))
classifier.load_state_dict(ckpt["state"])
classifier.eval()
detector, det_version = None, None
if Path("detector.pt").exists():
    d = torch.load("detector.pt", map_location="cpu")
    detector, det_version = train_detect.build(), d["version"]
    detector.load_state_dict(d["state"])
    detector.eval()
    size = int(os.environ.get("WASTE_DET_SIZE", 640))  # cỡ ảnh đưa vào detector; tăng (ví dụ 1024) để thấy vật nhỏ hơn
    detector.transform.min_size, detector.transform.max_size = (size,), size
app = FastAPI(title="Waste recognition")

def read_image(file):
    raw = file.file.read(MAX_BYTES + 1)
    if len(raw) > MAX_BYTES:
        raise HTTPException(413, "Ảnh lớn hơn 10 MB")
    try:
        img = Image.open(io.BytesIO(raw))
        if img.format not in ("JPEG", "PNG", "WEBP"):
            raise HTTPException(415, "Chỉ nhận JPEG, PNG, WEBP")
        img = ImageOps.exif_transpose(img).convert("RGB")
    except HTTPException:
        raise
    except Exception:
        raise HTTPException(400, "File không phải ảnh hợp lệ")
    if min(img.size) < MIN_SIDE:
        raise HTTPException(400, f"Ảnh quá nhỏ, cạnh tối thiểu {MIN_SIDE}px")
    return img

def classify(images, thr=None):
    thr = THRESHOLD if thr is None else thr
    with torch.no_grad():
        probs = classifier(torch.stack([train.EVAL_TF(i) for i in images])).softmax(1)
    out = []
    for p in probs:
        gp = torch.stack([p[GROUP_CLASSES[g]].sum() for g in GROUPS])  # cộng xác suất theo nhóm
        conf, gi = gp.max(0)
        group, reason = GROUPS[gi], None
        ks = GROUP_CLASSES[group]
        fine = classes[ks[int(p[ks].argmax())]]  # nhãn chi tiết tốt nhất trong nhóm thắng
        if group == "khong_xac_dinh":
            reason = "not_in_list"
        elif conf.item() < thr:
            group, reason = "khong_xac_dinh", "low_confidence"
        out.append({"label": fine, "group": group, "confidence": round(conf.item(), 4), "reason": reason})
    return out

@app.get("/health")
def health():
    return {"status": "ok", "classifier_version": ckpt["version"], "detector_version": det_version,
            "threshold": THRESHOLD, "classes": classes}

@app.post("/predict")
def predict(file: UploadFile = File(...)):
    r = classify([read_image(file)])[0]
    return {**r, "status": "ok" if r["group"] != "khong_xac_dinh" else "uncertain",
            "model_version": ckpt["version"]}

@app.post("/detect")
def detect(file: UploadFile = File(...), threshold: float = 0.4, confidence: Optional[float] = None):
    if detector is None:
        raise HTTPException(503, "Chưa có detector.pt")
    img = read_image(file)
    img.thumbnail((1280, 1280))
    with torch.no_grad():
        out = detector([to_tensor(img)])[0]
    found = [(b, s) for b, s in zip(out["boxes"].tolist(), out["scores"].tolist()) if s >= threshold]
    found = found[:MAX_OBJECTS]
    crops = []
    for (x1, y1, x2, y2), _ in found:
        pad = 0.1 * max(x2 - x1, y2 - y1)
        crops.append(img.crop((int(max(0, x1 - pad)), int(max(0, y1 - pad)),
                               int(min(img.width, x2 + pad)), int(min(img.height, y2 + pad)))))
    results = classify(crops, None if confidence is None else min(max(confidence, 0.1), 0.95)) if crops else []
    draw, objects = ImageDraw.Draw(img), []
    for ((x1, y1, x2, y2), score), r in zip(found, results):
        color = COLORS[r["group"]]
        dx, dy = (x2 - x1) * 0.15, (y2 - y1) * 0.15
        draw.ellipse((x1 - dx, y1 - dy, x2 + dx, y2 + dy), outline=color, width=4)
        pos, text = (max(0, x1), max(0, y1 - dy - 20)), f"{r['label']} {r['confidence']:.0%}"
        draw.rectangle(draw.textbbox(pos, text, font_size=18), fill="black")
        draw.text(pos, text, fill=color, font_size=18)
        objects.append({**r, "box": [round(v) for v in (x1, y1, x2, y2)], "detector_score": round(score, 3)})
    buf = io.BytesIO()
    img.save(buf, "JPEG", quality=90)
    return {"objects": objects, "image": base64.b64encode(buf.getvalue()).decode(),
            "classifier_version": ckpt["version"], "detector_version": det_version}

PAGE = """<!doctype html><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<h2>Nhận diện rác</h2><input type="file" id="f" accept="image/*">
<p id="s"></p><img id="i" style="max-width:100%"><ul id="l"></ul>
<script>
const VI = {tai_che: "Tái chế", khong_tai_che: "Không tái chế", khong_xac_dinh: "Không xác định"};
f.onchange = async () => {
  s.textContent = "Đang nhận diện..."; l.innerHTML = ""; i.removeAttribute("src");
  const body = new FormData(); body.append("file", f.files[0]);
  const r = await fetch("/detect", {method: "POST", body});
  const d = await r.json();
  if (!r.ok) { s.textContent = d.detail; return; }
  i.src = "data:image/jpeg;base64," + d.image;
  s.textContent = d.objects.length ? "Tìm thấy " + d.objects.length + " vật" : "Không tìm thấy vật, hãy chụp gần và rõ hơn";
  d.objects.forEach(o => { const li = document.createElement("li");
    li.textContent = VI[o.group] + " (" + o.label + ", " + Math.round(o.confidence * 100) + "%)"; l.appendChild(li); });
};
</script>"""

@app.get("/", response_class=HTMLResponse)
def home():
    return PAGE
