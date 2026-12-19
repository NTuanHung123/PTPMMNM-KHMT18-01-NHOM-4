# Backend PHP test kết quả nhận diện

Luồng: ảnh + khu vực -> `public/api.php` -> dịch vụ AI `POST /detect` -> nhóm rác -> thùng gần nhất theo `data/bins.json`.

## Chạy
1. Chạy dịch vụ AI (thư mục `waste_ai`): `uvicorn app:app --port 8000`. Chưa có thì dùng AI giả: `python3 tools/mock_ai.py`.
2. Cần PHP 8.1+ và extension curl (Ubuntu: `sudo apt install php-cli php-curl`; XAMPP: bật `extension=curl`).
3. Trong thư mục này: `php -S 0.0.0.0:8080 -t public`, mở http://127.0.0.1:8080.
4. AI chạy ở địa chỉ khác: đặt biến `AI_URL`, ví dụ `AI_URL=http://192.168.1.5:8000 php -S 0.0.0.0:8080 -t public`.

## API: POST /api.php (multipart)
Trường `image` (JPEG/PNG/WEBP, tối đa 10 MB) và `zone` (Z1-Z18). Trả `objects` (nhãn, nhóm, độ tin cậy, `bin` gợi ý),
`options` (thùng gần nhất mỗi loại cho trường hợp không xác định), `image` (ảnh đã khoanh tròn, base64).
Lỗi: 400, 405, 413, 415, 502 (không gọi được AI).

## Quy tắc
- `tai_che` -> thùng tái chế. `khong_tai_che` -> thùng rác còn lại. `khong_xac_dinh` -> người dùng chọn.
- Khoảng cách là đường chim bay giữa tọa độ ước lượng trên sơ đồ, chỉ để test. Cần thay bằng đồ thị đường đi và tọa độ đo thực địa.
