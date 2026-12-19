# Dịch vụ nhận diện rác (TACO)

## Thiết kế
1. Detector 1 lớp ("rác") khoanh tròn từng vật.
2. Bộ phân loại 14 lớp chi tiết nhận ảnh từng vật đã cắt.
3. Bảng tra (`common.py`) chuyển lớp chi tiết sang 3 nhóm: `tai_che`, `khong_tai_che`, `khong_xac_dinh`.
4. Độ tin cậy của nhóm (tổng xác suất các lớp chi tiết cùng nhóm) thấp hơn ngưỡng -> `khong_xac_dinh`. Đổi ngưỡng khi chạy API bằng biến `WASTE_THRESHOLD`; thử ngưỡng khác khi đánh giá bằng `python test.py 0.5`.

Chia dữ liệu theo ảnh (80/10/10). Sửa bảng nhãn trong `common.py` rồi chạy lại từ bước dữ liệu.

## Train trên Colab
Mở `train_colab.ipynb`, chọn T4 GPU, chạy lần lượt. Tải về `ket_qua.zip`
(`classifier.pt`, `detector.pt`, `label_map.json`, `report_classifier.txt`, `report_detect.txt`, `crops/test`).

## Chạy trên máy
Giải nén `ket_qua.zip` vào thư mục này.

    python3 -m venv .venv && source .venv/bin/activate   # Windows: .venv\Scripts\activate
    pip install -r requirements.txt
    python test.py                     # đánh giá trên crops/test
    uvicorn app:app --port 8000        # mở http://127.0.0.1:8000

## API
- `POST /detect` (file ảnh): danh sách vật (khung, nhãn chi tiết, nhóm, độ tin cậy, `reason`) và ảnh đã khoanh tròn.
- `POST /predict` (file ảnh một vật): nhãn chi tiết, nhóm, độ tin cậy, `status` (`ok` hoặc `uncertain`).
- `GET /health`: phiên bản mô hình, ngưỡng.
- Lỗi: 400 (không phải ảnh, quá nhỏ), 413 (quá 10 MB), 415 (sai định dạng), 503 (thiếu detector).
- `reason`: `not_in_list` (nhãn ngoài hai nhóm) hoặc `low_confidence`.

## Thông tin cho báo cáo
- Dữ liệu: TACO (github.com/pedropro/TACO), 1500 ảnh, 4784 vật. Trích dẫn: Proença & Simões, arXiv:2003.06975. Giấy phép: xem LICENSE của TACO, giấy phép từng ảnh kiểm tra riêng.
- Mô hình: Faster R-CNN MobileNetV3-Large FPN (detector), EfficientNet-B0 (phân loại), torchvision, transfer learning.
- Chỉ số: `report_classifier.txt`, `report_detect.txt`. Phiên bản: `/health`.
- Hạn chế: không có dữ liệu hữu cơ và nguy hại, vật nhỏ khó phát hiện, bảng nhãn là quy ước.
