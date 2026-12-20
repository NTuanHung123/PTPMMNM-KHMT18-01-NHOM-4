"""AI giả để thử backend khi chưa chạy dịch vụ thật: python3 tools/mock_ai.py (cổng 8000)"""
import base64, io, json
from http.server import BaseHTTPRequestHandler, HTTPServer
from PIL import Image

buf = io.BytesIO(); Image.new("RGB", (320, 200), (90, 140, 90)).save(buf, "JPEG")
FAKE = {"objects": [
    {"label": "chai_nhua", "group": "tai_che", "confidence": 0.91, "reason": None, "box": [10, 10, 80, 120], "detector_score": 0.9},
    {"label": "mang_nhua", "group": "khong_tai_che", "confidence": 0.72, "reason": None, "box": [100, 20, 180, 90], "detector_score": 0.8},
    {"label": "khong_xac_dinh", "group": "khong_xac_dinh", "confidence": 0.55, "reason": "low_confidence", "box": [200, 30, 280, 100], "detector_score": 0.6}],
    "image": base64.b64encode(buf.getvalue()).decode(), "classifier_version": "mock", "detector_version": "mock"}

class H(BaseHTTPRequestHandler):
    def do_POST(self):
        self.rfile.read(int(self.headers.get("Content-Length", 0)))
        body = json.dumps(FAKE).encode()
        self.send_response(200); self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body))); self.end_headers(); self.wfile.write(body)

HTTPServer(("127.0.0.1", 8000), H).serve_forever()
