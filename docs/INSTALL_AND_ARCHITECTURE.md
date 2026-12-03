# Tài liệu Kiến trúc, Cài đặt và Giấy phép Mã nguồn mở

## 1. Kiến trúc 3 lớp
```
Người dùng (Web/Mobile)
   │  (ảnh rác + khu vực hiện tại)
   ▼
Web Application (PHP 8.3 + Leaflet L.CRS.Simple)
   ├── POST /predict ──────────────► AI Service (Python FastAPI + PyTorch)
   │                                    └── Phân loại 4 nhóm: tai_che, huu_co, nguy_hai, rac_con_lai
   └── Truy vấn CSDL + Dijkstra ───► MySQL 8.0 / MariaDB
                                        └── locations, road_nodes, road_edges, trash_bins, classification_rules
```

## 2. Chạy nhanh bằng Docker (khuyến nghị để demo & chấm bài)
```bash
docker compose up -d --build
```
- Web người dùng: `http://localhost:8080`
- Trang quản trị: `http://localhost:8080/admin/index.php` (mật khẩu mặc định `admin123`, đổi qua biến môi trường `ADMIN_PASSWORD`)
- AI Service Swagger UI: `http://localhost:8001/docs`

> Lưu ý: Khi chưa chạy huấn luyện để sinh tệp `ai/models/waste_4class_best.pth`, AI Service mặc định bật `AI_ALLOW_UNTRAINED_DEMO=1` (trả nhãn thử nghiệm để kiểm thử toàn luồng web & bản đồ). Khi đã có mô hình huấn luyện đặt vào `ai/models/waste_4class_best.pth`, hệ thống tự chuyển sang `model_mode = "trained_checkpoint"`.

## 3. Huấn luyện mô hình 4 lớp từ TACO
1. Tải `annotations.json` và ảnh TACO (bằng script `download.py` của TACO hoặc bản mirror) vào `data/raw/`.
2. (Khuyến khích) Bổ sung ảnh `huu_co` (thức ăn thừa, vỏ trái cây) và `nguy_hai` (pin, vỉ thuốc, găng tay) vào `data/extra/huu_co/` và `data/extra/nguy_hai/` để khắc phục mất cân bằng lớp của TACO.
3. Chuẩn bị tập `train/val/test` (70/15/15):
   ```bash
   python ai/prepare_dataset.py --annotations data/raw/annotations.json --images-dir data/raw --extra-dir data/extra --out-dir data/processed
   ```
4. Huấn luyện (trên Ubuntu có GPU hoặc Google Colab):
   ```bash
   python ai/train_classifier.py --data-dir data/processed --arch mobilenet_v3_large --epochs 20
   ```
5. Đặt `waste_4class_best.pth` và `labels.json` vào `ai/models/`.

## 4. Cài đặt trực tiếp trên Ubuntu Server
Xem kịch bản tự động tại `deploy/ubuntu-setup.sh` và service nền `deploy/waste-ai.service`.

## 5. Giấy phép mã nguồn mở & Trích dẫn
- Mã nguồn dự án: **MIT License** ([LICENSE](../LICENSE))
- PHP, Apache HTTP Server, MySQL/MariaDB, Python, FastAPI, PyTorch, Leaflet: các thư viện mã nguồn mở tương ứng (PHP License, Apache-2.0, GPLv2/BSD, MIT, BSD-3-Clause, BSD-2-Clause).
- Tập dữ liệu TACO: **Pedro F. Proença & Pedro Simões**, *TACO: Trash Annotations in Context for Litter Detection*, 2020 (CC BY 4.0).
