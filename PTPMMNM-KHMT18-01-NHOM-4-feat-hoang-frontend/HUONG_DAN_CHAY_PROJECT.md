# Hướng dẫn cài đặt và chạy Project (Nhận diện rác AI + Web phân loại & chỉ đường)

Tài liệu này hướng dẫn chi tiết cách cài đặt và khởi chạy hệ thống **Nhận diện & Phân loại rác thải** sau khi đã tích hợp hai mô hình AI từ thư mục `Train AI/waste_ai` vào giao diện web frontend `PTPMMNM-KHMT18-01-NHOM-4-feat-hoang-frontend`.

---

## 1. Kiến trúc hệ thống sau tích hợp

Hệ thống gồm 2 thành phần chạy song song:

1. **AI Service (Python / FastAPI — mặc định cổng `8001`)** trong thư mục `ai/`:
   - **`ai/models/detector.pt`**: Mô hình **Faster R-CNN MobileNetV3-Large FPN** phát hiện vùng chứa vật thể rác (`bounding boxes`).
   - **`ai/models/classifier.pt`**: Mô hình **EfficientNet-B0** phân loại 14 lớp rác chi tiết (`chai_nhua`, `nap_chai_nhua`, `lon`, `chai_thuy_tinh`, `tai_che_khac`, `thuoc_la`, `mang_nhua`, `bao_bi_nhua`, `ong_hut_nhua`, `thuy_tinh_vo`, `xop`, `coc_nhua`, `khong_tai_che_khac`, `khong_xac_dinh`) rồi ánh xạ sang 4 nhóm chuẩn trên giao diện (`tai_che`, `nguy_hai`, `rac_con_lai`, `khong_ro`).
   - Cung cấp các endpoint:
     - `GET /health` — Kiểm tra trạng thái nạp `classifier.pt` và `detector.pt`.
     - `POST /predict` — Nhận diện ảnh phục vụ trang chủ (`web/api/recognize.php`).
     - `POST /analyze` — Khoanh vùng đa vật thể (Mask/Box), thống kê xử lý rác cho `TacoInspectorWidget` (`web/api/analyze.php`).
     - `POST /detect` — Trả về danh sách vật thể và ảnh đã vẽ khung nhận diện (base64).

2. **Web Frontend & Backend API (PHP 8.1+ — mặc định cổng `8080`)** trong thư mục `web/`:
   - Trang chủ nhận diện, xác nhận nhóm rác & bản đồ chỉ đường: `http://127.0.0.1:8080/` (`web/index.php`)
   - Trang phân tích Mask/Box đa vật thể & thẻ nhúng: `http://127.0.0.1:8080/embed_demo.html`
   - Trang quản trị quy tắc & thùng rác: `http://127.0.0.1:8080/admin/index.php` (mật khẩu mặc định: `admin123`)
   - **Cơ sở dữ liệu**: Mặc định `DB_DRIVER=auto` sẽ tự động dùng kho JSON cục bộ (`web/storage/local_db.json`) khi chưa bật MySQL, giúp chạy thử ngay không cần cài MySQL.

---

## 2. Yêu cầu môi trường

- **Python**: `3.10` hoặc `3.11` (đã cài sẵn thư viện trong `..\waste_ai\.venv` hoặc tạo mới từ `ai/requirements.txt`).
- **PHP**: `8.1+` CLI có bật các extension: `curl`, `fileinfo`, `mbstring` (và `pdo_mysql` nếu kết nối MySQL).
  - *Trên Windows*: Có thể cài PHP qua [XAMPP](https://www.apachefriends.org/) (`C:\xampp\php\php.exe`), [Laragon](https://laragon.org/), hoặc tải PHP Thread Safe/Non-Thread Safe rồi thêm thư mục chứa `php.exe` vào biến môi trường `PATH`.
  - *Kiểm tra PHP trong PowerShell*:
    ```powershell
    php -v
    ```
  - Nếu dùng XAMPP, nhớ mở `C:\xampp\php\php.ini` và bỏ dấu `;` ở dòng:
    ```ini
    extension=curl
    extension=fileinfo
    extension=mbstring
    ```

---

## 3. Cài đặt môi trường Python

Di chuyển vào thư mục gốc của project:

```powershell
cd "c:\Fake D\PTPMMNM\Train AI\PTPMMNM-KHMT18-01-NHOM-4-feat-hoang-frontend"
```

### Lựa chọn A — Dùng lại môi trường ảo `.venv` có sẵn trong `Train AI\waste_ai` (Nhanh nhất)

Thư mục `c:\Fake D\PTPMMNM\Train AI\waste_ai\.venv` đã cài sẵn `torch`, `torchvision`, `fastapi`, `uvicorn`, `pillow`, `numpy`, `requests`, `python-multipart`. Bạn có thể kích hoạt trực tiếp:

```powershell
& "..\waste_ai\.venv\Scripts\Activate.ps1"
```

### Lựa chọn B — Tạo môi trường ảo mới riêng cho project

```powershell
python -m venv ai\.venv
.\ai\.venv\Scripts\Activate.ps1
pip install --upgrade pip
pip install -r ai\requirements.txt
```

*(Trên Ubuntu/Linux dùng: `source ai/.venv/bin/activate` thay cho `.\ai\.venv\Scripts\Activate.ps1`.)*

---

## 4. Cách chạy Project

### Cách 1: Khởi chạy tự động cả AI Service + Web PHP bằng 1 lệnh (Khuyên dùng)

Sau khi đã kích hoạt Python venv ở Bước 3, chạy tại thư mục gốc project:

```powershell
python run_dev.py
```

Hoặc chạy trực tiếp bằng Python trong `waste_ai\.venv` mà không cần activate trước:

```powershell
& "..\waste_ai\.venv\Scripts\python.exe" run_dev.py
```

Script `run_dev.py` sẽ tự động:
1. Khởi động **AI Service** tại `http://127.0.0.1:8001`
2. Tự dò **PHP CLI** (ưu tiên `PATH`, `C:\xampp\php\php.exe`, `C:\php\php.exe`, Laragon; nếu chưa cài trên Windows sẽ tự động dùng **PHP trong WSL** nếu máy đã cài WSL PHP) và khởi động **PHP Web Server** tại `http://127.0.0.1:8080`
3. Kiểm tra `/health` và in ra các URL truy cập.

---

### Cách 2: Chạy thủ công bằng 2 cửa sổ Terminal

**Terminal 1 — Chạy Python AI Service:**
```powershell
cd "c:\Fake D\PTPMMNM\Train AI\PTPMMNM-KHMT18-01-NHOM-4-feat-hoang-frontend\ai"
& "..\..\waste_ai\.venv\Scripts\python.exe" -m uvicorn app:app --host 0.0.0.0 --port 8001
```

**Terminal 2 — Chạy PHP Web Server:**
- Nếu có `php` trực tiếp trên Windows:
  ```powershell
  cd "c:\Fake D\PTPMMNM\Train AI\PTPMMNM-KHMT18-01-NHOM-4-feat-hoang-frontend"
  php -S 127.0.0.1:8080 -t web
  ```
- Nếu dùng **PHP trong WSL (Ubuntu)** trên máy hiện tại:
  ```powershell
  wsl bash -c "cd '/mnt/c/Fake D/PTPMMNM/Train AI/PTPMMNM-KHMT18-01-NHOM-4-feat-hoang-frontend' && AI_SERVICE_URL=http://$(wsl bash -c \"ip route show default | awk '{print \$3; exit}'\"):8001 php -S 0.0.0.0:8080 -t web"
  ```

---

## 5. Truy cập và sử dụng trên trình duyệt

Sau khi cả hai dịch vụ đã khởi động, mở trình duyệt:

| Chức năng | Đường dẫn |
|---|---|
| **Trang chủ nhận diện & chỉ đường** | `http://127.0.0.1:8080/` |
| **Bảng phân tích đa vật thể (Mask/Box)** | `http://127.0.0.1:8080/embed_demo.html` |
| **Trang quản trị quy tắc phân loại** | `http://127.0.0.1:8080/admin/index.php` |
| **Kiểm tra trạng thái AI Service** | `http://127.0.0.1:8001/health` |
| **Tài liệu Swagger UI của FastAPI** | `http://127.0.0.1:8001/docs` |

### Luồng thao tác kiểm tra nhanh:
1. Mở `http://127.0.0.1:8080/`.
2. Chọn **Khu vực đang đứng** (hoặc nhập tọa độ `(X, Y)` / bấm trực tiếp lên sơ đồ).
3. Tải ảnh rác từ máy, chụp ảnh hoặc chọn nhanh 1 trong 6 ảnh mẫu TACO ở dưới cùng -> bấm **🔍 Nhận diện bằng AI**.
4. Hệ thống hiển thị:
   - **Bảng Inspector** (trên cùng): khoanh vùng Mask/Box từng vật thể, thống kê số lượng và độ tin cậy.
   - **Thẻ kết quả** (cột phải): tên vật thể, nhóm rác, độ tin cậy -> bấm **Xác nhận nhóm rác** để xem thùng rác quy định và lộ trình đi bộ ngắn nhất trên bản đồ (tự động né thùng đầy/bảo trì).

---

## 6. Cấu hình nâng cao (Tùy chọn)

### 6.1. Biến môi trường AI Service
- `AI_CONFIDENCE_THRESHOLD`: Ngưỡng tin cậy phân loại nhóm rác (mặc định đọc từ `classifier.pt` là `0.60`). Nếu thấp hơn ngưỡng này, hệ thống báo `khong_ro` và gợi ý người dùng xác nhận lại.
- `AI_DET_THRESHOLD`: Ngưỡng phát hiện vật thể của Faster R-CNN (mặc định `0.40`).
- `AI_DET_SIZE`: Kích thước ảnh đưa vào detector (mặc định `640`, có thể tăng lên `1024` để bắt vật nhỏ tốt hơn nhưng chậm hơn trên CPU).

### 6.2. Dùng MySQL thay cho JSON cục bộ (Tùy chọn)
Mặc định hệ thống dùng `web/storage/local_db.json` khi không có MySQL. Nếu muốn dùng MySQL:
1. Tạo database và import schema + dữ liệu mẫu:
   ```sql
   CREATE DATABASE IF NOT EXISTS campus_waste_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   ```powershell
   mysql -u root -p campus_waste_db < database\migrations\001_init_schema.sql
   mysql -u root -p campus_waste_db < database\seed\001_sample_data.sql
   ```
2. Đặt biến môi trường trước khi chạy PHP:
   ```powershell
   $env:DB_HOST="127.0.0.1"
   $env:DB_NAME="campus_waste_db"
   $env:DB_USER="root"
   $env:DB_PASS="mat_khau_cua_ban"
   ```

---

## 7. Kiểm thử (Tests)

- **Kiểm thử logic PHP Backend:**
  ```powershell
  php web\tests\run_tests.php
  ```
- **Kiểm thử End-to-End (Python AI + PHP API):**
  ```powershell
  & "..\waste_ai\.venv\Scripts\python.exe" ai\verify_e2e.py
  ```
  *(Lưu ý: Test #6 trong `verify_e2e.py` kiểm tra bộ ảnh TACO gốc `TACO/data/batch_*`; nếu chưa tải 1.500 ảnh TACO từ Flickr, các endpoint upload/ảnh mẫu vẫn hoạt động bình thường qua fallback.)*

---

## 8. Xử lý lỗi thường gặp

| Lỗi | Nguyên nhân | Cách khắc phục |
|---|---|---|
| `php is not recognized` hoặc `[ERROR] Không tìm thấy PHP CLI` | Máy chưa cài PHP hoặc chưa thêm vào `PATH` | Cài XAMPP/PHP 8.1+ và thêm `C:\xampp\php` vào System `PATH`, sau đó mở lại terminal |
| `Call to undefined function curl_init()` | PHP chưa bật extension `curl` | Mở `php.ini`, bỏ dấu `;` ở `extension=curl` và `extension=fileinfo` |
| Web báo `Dịch vụ nhận diện AI hiện không khả dụng` | AI Service cổng `8001` chưa chạy | Kiểm tra `http://127.0.0.1:8001/health` hoặc khởi động lại `run_dev.py` |
| Lần đầu nhận diện hơi chậm (2–5 giây) | Chạy Faster R-CNN + EfficientNet-B0 trên CPU | Bình thường cho lần gọi đầu tiên trên CPU; các lần sau nhanh hơn (~0.2–1s) |
