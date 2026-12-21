# Nhận diện rác và chỉ đường đến thùng rác phù hợp trong khuôn viên trường

> BTL: **Phát triển phần mềm mã nguồn mở**

Hệ thống cho phép người dùng chụp hoặc tải ảnh rác, AI nhận diện loại rác, hướng dẫn cách phân loại, sau đó chỉ đường từ khu vực người dùng đang đứng đến thùng rác đúng loại gần nhất trên sơ đồ trường.

| Hạng mục | Lựa chọn |
|---|---|
| Hệ điều hành | Ubuntu |
| AI và API | Python |
| Giao diện web | PHP |
| Cơ sở dữ liệu | MySQL hoặc PostgreSQL |
| Dữ liệu huấn luyện | TACO (~1.500 ảnh, 60 loại rác, annotation chuẩn COCO) |

## 1. Hướng Dẫn Cài Đặt

Dưới đây là hướng dẫn cài đặt toàn bộ hệ thống trên hệ điều hành **Ubuntu**.

### 1.1. Yêu cầu hệ thống

- Hệ điều hành: Ubuntu 20.04 hoặc mới hơn
- Python 3.8+ (khuyên dùng Python 3.10)
- PHP 7.4+ (khuyên dùng PHP 8.0+)
- Web server: Apache hoặc Nginx
- Cơ sở dữ liệu: MySQL 5.7+ hoặc PostgreSQL 12+
- Git
- RAM tối thiểu: 4 GB (khuyên dùng 8 GB+ để huấn luyện AI)
- DISK: ít nhất 10 GB trống

### 1.2. Clone mã nguồn

```bash
git clone https://github.com/NTuanHung123/PTPMMNM-KHMT18-01-NHOM-4.git
cd PTPMMNM-KHMT18-01-NHOM-4
```

### 1.3. Cài Python và môi trường ảo

```bash
sudo apt update
sudo apt install python3 python3-pip python3-venv -y

python3 -m venv venv
source venv/bin/activate
pip install --upgrade pip

pip install torch torchvision opencv-python numpy scikit-learn flask flask-cors
# Nếu dùng FastAPI: pip install fastapi uvicorn
```

### 1.4. Cài PHP, Web server và Cơ sở dữ liệu

**Cài PHP và Apache:**

```bash
sudo apt install apache2 php libapache2-mod-php php-mysql php-cli php-curl php-xml php-mbstring -y
sudo systemctl enable apache2
sudo systemctl start apache2
```

**Cài MySQL:**

```bash
sudo apt install mysql-server -y
sudo mysql_secure_installation
```

Hoặc nếu dùng PostgreSQL:

```bash
sudo apt install postgresql postgresql-contrib -y
```

### 1.5. Cài đặt Cơ sở dữ liệu

```bash
sudo mysql -u root -p

CREATE DATABASE trash_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'trash_user'@'localhost' IDENTIFIED BY 'mat_khau_cua_ban';
GRANT ALL PRIVILEGES ON trash_db.* TO 'trash_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

Nhập dữ liệu mẫu (nếu có file SQL):

```bash
mysql -u trash_user -p trash_db < db/schema.sql
```

### 1.6. Tải mô hình AI đã huấn luyện

Tải file mô hình (ví dụ `model.pth` hoặc `model.h5`) và đặt vào thư mục `ai/models/`. Nếu chưa có mô hình, hãy làm theo **Giai đoạn 3: Huấn luyện mô hình AI** trong README để huấn luyện từ bộ dữ liệu TACO.

### 1.7. Cấu hình ứng dụng Web (PHP)

Sao chép mã nguồn web vào thư mục gốc của Apache:

```bash
sudo cp -r web/* /var/www/html/
sudo chown -R www-data:www-data /var/www/html/
sudo chmod -R 755 /var/www/html/
```

Chỉnh sửa file cấu hình kết nối CSDL trong `web/config.php` (hoặc tương ứng) theo thông tin MySQL/PostgreSQL bạn vừa cài.

### 1.8. Chạy AI Service (Python)

```bash
source venv/bin/activate
cd ai
python app.py
# Hoặc: python service.py
```

AI Service sẽ chạy tại `http://localhost:5000` (cổng mặc định).

### 1.9. Truy cập ứng dụng

Mở trình duyệt và truy cập:

```
http://localhost/
```

Hoặc nếu cấu hình domain: `http://ten-mien-cua-ban/`

### 1.10. Kiểm tra cài đặt

1. Truy cập trang chủ của ứng dụng Web.
2. Chụp hoặc tải lên một ảnh rác.
3. Chọn khu vực hiện tại trên sơ đồ trường.
4. Hệ thống hiển thị: loại rác, hướng dẫn phân loại, thùng rác gần nhất và đường đi.

Nếu không có kết quả, vui lòng kiểm tra:
- AI Service đã chạy chưa (`python app.py` trong môi trường ảo).
- Kết nối CSDL đã được cấu hình đúng chưa.
- Các thư viện Python đã cài đầy đủ chưa.

---

---

## Mục lục

- [1. Hướng Dẫn Cài Đặt](#1-hướng-dẫn-cài-đặt)
- [Ý tưởng và luồng hoạt động](#ý-tưởng-và-luồng-hoạt-động)
- [Hướng dẫn cài đặt và chạy](#hướng-dẫn-cài-đặt-và-chạy)
- [Giai đoạn 0: Chốt phạm vi và kiến trúc](#giai-đoạn-0-chốt-phạm-vi-và-kiến-trúc)
- [Giai đoạn 1: Chuẩn bị môi trường Ubuntu](#giai-đoạn-1-chuẩn-bị-môi-trường-ubuntu)
- [Giai đoạn 2: Xử lý dữ liệu TACO](#giai-đoạn-2-xử-lý-dữ-liệu-taco)
- [Giai đoạn 3: Huấn luyện mô hình AI](#giai-đoạn-3-huấn-luyện-mô-hình-ai)
- [Giai đoạn 4: Xây AI Service (Python)](#giai-đoạn-4-xây-ai-service-python)
- [Giai đoạn 5: Thiết kế cơ sở dữ liệu](#giai-đoạn-5-thiết-kế-cơ-sở-dữ-liệu)
- [Giai đoạn 6: Số hóa sơ đồ trường](#giai-đoạn-6-số-hóa-sơ-đồ-trường)
- [Giai đoạn 7: Thuật toán chỉ đường](#giai-đoạn-7-thuật-toán-chỉ-đường)
- [Giai đoạn 8: Xây ứng dụng Web (PHP)](#giai-đoạn-8-xây-ứng-dụng-web-php)
- [Giai đoạn 9: Tích hợp và kiểm thử](#giai-đoạn-9-tích-hợp-và-kiểm-thử)
- [Giai đoạn 10: Triển khai và đóng gói](#giai-đoạn-10-triển-khai-và-đóng-gói)
- [Giai đoạn 11: Tài liệu và báo cáo](#giai-đoạn-11-tài-liệu-và-báo-cáo)
- [Mốc thời gian gợi ý](#mốc-thời-gian-gợi-ý)
- [Rủi ro cần lưu ý](#rủi-ro-cần-lưu-ý)

---

## Ý tưởng và luồng hoạt động

1. Số hóa sơ đồ trường, chia thành các khu vực và đánh dấu vị trí, loại thùng rác ở từng khu vực.
2. Huấn luyện AI từ bộ dữ liệu TACO để phân loại rác theo nhãn.
3. Người dùng gửi ảnh rác và chọn khu vực hiện tại.
4. Hệ thống trả về: loại rác, hướng dẫn phân loại, thùng rác phù hợp gần nhất và đường đi.

```
Người dùng --> Web (PHP) --> AI Service (Python) --> nhãn + nhóm rác
                  |
                  +--> CSDL (khu vực, thùng rác, đồ thị) --> thuật toán chỉ đường --> vẽ lên sơ đồ
```

---

## Hướng dẫn cài đặt và chạy

### 1. Clone mã nguồn

```bash
git clone https://github.com/NTuanHung123/PTPMMNM-KHMT18-01-NHOM-4.git
cd PTPMMNM-KHMT18-01-NHOM-4
```

### 2. Chạy giao diện nhanh trên Windows

**Yêu cầu:** PHP 8.1 trở lên, có bật `fileinfo` và `mbstring`. Khi chưa bật MySQL, hệ thống tự tạo dữ liệu mẫu JSON bên ngoài thư mục web.

Mở PowerShell tại thư mục dự án và chạy:

```powershell
$env:DB_DRIVER = "json"
$env:AI_MOCK_MODE = "1"
php -S 127.0.0.1:8080 -t web
```

Mở `http://127.0.0.1:8080`. Chế độ AI giả lập giúp xem đầy đủ luồng giao diện; nó luôn trả về một nhãn minh họa, nên hãy xác nhận hoặc tự chọn nhóm rác. Để dùng mô hình thật, chạy dịch vụ Python theo phần 4 bên dưới và bỏ dòng `$env:AI_MOCK_MODE = "1"`.

Người dùng tạo tài khoản tại **Tạo tài khoản**. Tài khoản mới có vai trò user. Tài khoản quản trị mặc định khi chạy lần đầu là `admin@dainam.edu.vn` / `admin123`; nên đặt `ADMIN_EMAIL` và `ADMIN_PASSWORD` trước lần khởi chạy đầu tiên nếu cần thông tin khác. Chỉ admin mới vào được `/admin/index.php`.

### 3. Cài đặt trên Ubuntu Server (22.04 / 24.04)

Repo có sẵn script cài đặt tự động Apache, PHP, MySQL, Python venv và khởi tạo database:

```bash
chmod +x deploy/ubuntu-setup.sh
./deploy/ubuntu-setup.sh
```

Sau khi chạy script:
1. Trỏ `DocumentRoot` của Apache về thư mục `web/` của dự án.
2. Cài đặt service AI chạy nền bằng systemd:
   ```bash
   sudo cp deploy/waste-ai.service /etc/systemd/system/
   # Chỉnh sửa WorkingDirectory và User trong /etc/systemd/system/waste-ai.service cho phù hợp
   sudo systemctl daemon-reload
   sudo systemctl enable --now waste-ai
   ```

### 4. Chạy thủ công với AI thật và MySQL (Windows / Linux)

**Yêu cầu:** PHP >= 8.1 (có extension `pdo_mysql`, `curl`, `mbstring`, `fileinfo`), Python >= 3.10, và MySQL 8.0.

1. **Khởi tạo cơ sở dữ liệu MySQL:**
   Tạo database `campus_waste_db` và import lần lượt 2 file SQL:
   ```sql
   CREATE DATABASE IF NOT EXISTS campus_waste_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   ```bash
   mysql -u root -p campus_waste_db < database/migrations/001_init_schema.sql
   mysql -u root -p campus_waste_db < database/migrations/002_users.sql
   mysql -u root -p campus_waste_db < database/seed/001_campus_4_classes.sql
   ```

2. **Chạy AI Service (Python / FastAPI):**
   ```bash
   python -m venv ai/.venv
   # Linux/macOS: source ai/.venv/bin/activate
   # Windows (PowerShell): .\ai\.venv\Scripts\Activate.ps1
   pip install -r ai/requirements.txt

   # Nếu chưa có file model đã huấn luyện, bật chế độ demo:
   # Linux/macOS: export AI_ALLOW_UNTRAINED_DEMO=1
   # Windows (PowerShell): $env:AI_ALLOW_UNTRAINED_DEMO="1"
   uvicorn app:app --app-dir ai --host 127.0.0.1 --port 8001
   ```

3. **Chạy Web (PHP):**
   Mở một terminal khác ở thư mục gốc dự án và chạy:
   ```bash
   php -S 127.0.0.1:8080 -t web
   ```
   Mở trình duyệt và truy cập `http://127.0.0.1:8080`.

   *(Tùy chọn)* Cấu hình kết nối DB/AI qua biến môi trường nếu khác mặc định trong `web/config/config.php`: `DB_DRIVER` (`auto`, `mysql` hoặc `json`), `DB_HOST` (`127.0.0.1`), `DB_PORT` (`3306`), `DB_NAME` (`campus_waste_db`), `DB_USER` (`root`), `DB_PASS` (`""`), `AI_SERVICE_URL` (`http://127.0.0.1:8001`), `ADMIN_EMAIL` và `ADMIN_PASSWORD`.

---

## Giai đoạn 0: Chốt phạm vi và kiến trúc

- [ ] Xác định đầu vào (ảnh upload hoặc camera) và đầu ra (nhãn rác, nhóm phân loại, thùng phù hợp, đường đi).
- [ ] Chọn kiến trúc 3 lớp:
  - **Web (PHP):** giao diện người dùng, bản đồ, trang quản trị.
  - **AI Service (Python):** nhận ảnh, trả về nhãn dự đoán.
  - **CSDL:** lưu khu vực, thùng rác, nhóm rác, lịch sử nhận diện.
- [ ] Chọn công cụ mã nguồn mở và ghi rõ giấy phép từng thành phần (yêu cầu của môn học).
- [ ] Phân công thành viên, chia nhánh Git, tạo repo trên GitHub.

## Giai đoạn 1: Chuẩn bị môi trường Ubuntu

- [ ] Cài Python (kèm môi trường ảo), PHP, web server (Apache hoặc Nginx), MySQL/PostgreSQL, Git.
- [ ] Cài thư viện AI (PyTorch hoặc TensorFlow, OpenCV) và thư viện web service Python (Flask hoặc FastAPI).
- [ ] Kiểm tra máy có GPU không. Nếu không, huấn luyện trên Google Colab hoặc Kaggle rồi mang mô hình về Ubuntu.
- [ ] Tổ chức thư mục dự án: `data/`, `ai/`, `web/`, `db/`, `docs/`.

## Giai đoạn 2: Xử lý dữ liệu TACO

- [ ] Giải nén và đọc cấu trúc. Bản GitHub chủ yếu chứa file annotation và script tải; **ảnh thật phải tải về qua script** vì lưu trên Flickr.
- [ ] Khảo sát dữ liệu: số ảnh theo từng nhãn, mức độ mất cân bằng giữa các lớp.
- [ ] **Gộp 60 nhãn thành 4–6 nhóm phân loại**, ví dụ:
  - Tái chế (nhựa, giấy, kim loại, thủy tinh)
  - Rác hữu cơ
  - Rác nguy hại (pin, bình xịt)
  - Rác thải thông thường

  TACO ít nhãn hữu cơ, nên cân nhắc bổ sung ảnh hoặc ghi rõ giới hạn này trong báo cáo.
- [ ] Lập bảng ánh xạ **nhãn gốc → nhóm rác → loại thùng**.
- [ ] Chia tập train / validation / test (ví dụ 70/15/15) và giữ cố định để so sánh các lần huấn luyện.
- [ ] Làm sạch và tăng cường dữ liệu (xoay, lật, đổi sáng, cắt ảnh).

## Giai đoạn 3: Huấn luyện mô hình AI

- [ ] Chọn hướng tiếp cận:
  - **Phân loại ảnh:** đơn giản, phù hợp mỗi ảnh một vật thể.
  - **Phát hiện vật thể:** dùng đúng annotation COCO của TACO, nhưng nặng hơn.
- [ ] Dùng **transfer learning** từ mô hình tiền huấn luyện vì dữ liệu chỉ ~1.500 ảnh.
- [ ] Huấn luyện, theo dõi loss và accuracy, điều chỉnh siêu tham số.
- [ ] Đánh giá trên tập test: accuracy, precision/recall/F1 từng lớp, ma trận nhầm lẫn.
- [ ] Phân tích lỗi: nhãn nào hay bị nhầm, vì sao, hướng cải thiện.
- [ ] Lưu mô hình tốt nhất kèm file mô tả nhãn.

## Giai đoạn 4: Xây AI Service (Python)

- [ ] Đóng gói mô hình thành API nhận ảnh và trả về: nhãn, độ tin cậy, nhóm rác.
- [ ] Xử lý ngưỡng tin cậy: nếu thấp thì trả về "không chắc chắn" và đề nghị chụp lại.
- [ ] Kiểm thử API bằng ảnh thật, kể cả ảnh chụp bằng điện thoại.
- [ ] Chạy dịch vụ như tiến trình nền trên Ubuntu.

## Giai đoạn 5: Thiết kế cơ sở dữ liệu

- [ ] Thiết kế các bảng chính:
  - **Khu vực:** tên, tọa độ trên sơ đồ.
  - **Thùng rác:** loại, khu vực, vị trí.
  - **Nhóm rác / nhãn rác:** kèm ánh xạ sang loại thùng.
  - **Nút và cạnh của đồ thị đường đi:** nối các khu vực, kèm khoảng cách.
  - **Lịch sử nhận diện:** tùy chọn, phục vụ thống kê.
- [ ] Vẽ sơ đồ quan hệ (ERD) và nhập dữ liệu mẫu.
- [ ] Viết hướng dẫn phân loại cho từng nhóm rác (ví dụ "chai nhựa: đổ hết nước, bỏ vào thùng tái chế") và lưu trong CSDL.

## Giai đoạn 6: Số hóa sơ đồ trường

- [ ] Phân chia khu vực (cổng, tòa nhà A/B/C, căng tin, sân…).
- [ ] Đánh dấu vị trí và loại thùng rác ở từng khu vực.
- [ ] **Mô hình hóa sơ đồ thành đồ thị:** khu vực hoặc giao lộ là nút, lối đi là cạnh, khoảng cách là trọng số.
- [ ] Chọn cách hiển thị: ảnh sơ đồ có lớp phủ (SVG hoặc canvas) hoặc bản đồ mã nguồn mở như OpenStreetMap với Leaflet.

## Giai đoạn 7: Thuật toán chỉ đường

- [ ] Chọn thuật toán tìm đường ngắn nhất (Dijkstra hoặc A*).
- [ ] Logic: xác định loại thùng cần tìm, lọc các thùng đúng loại, tìm thùng gần nhất tính từ khu vực người dùng chọn.
- [ ] Xử lý trường hợp đặc biệt: khu vực không có thùng đúng loại, thùng hỏng hoặc đầy, đường bị chặn.
- [ ] Trả về danh sách điểm đi qua để vẽ lên bản đồ.

## Giai đoạn 8: Xây ứng dụng Web (PHP)

- [ ] Luồng người dùng:
  1. Tải hoặc chụp ảnh rác
  2. Chọn khu vực hiện tại
  3. Xem kết quả: loại rác, hướng dẫn phân loại, thùng gần nhất và đường đi
- [ ] PHP nhận ảnh, gọi API của AI Service, đọc CSDL và gọi chức năng chỉ đường.
- [ ] Vẽ đường đi trên sơ đồ.
- [ ] Trang quản trị: thêm, sửa, xóa khu vực, thùng rác và nội dung hướng dẫn.
- [ ] Bảo mật cơ bản: kiểm tra file upload, chống SQL injection, giới hạn dung lượng ảnh.

## Giai đoạn 9: Tích hợp và kiểm thử

- [ ] Kiểm thử từng module, sau đó kiểm thử toàn luồng.
- [ ] Thử với ảnh rác thật chụp trong trường, nhờ vài bạn dùng thử và ghi nhận phản hồi.
- [ ] Ghi lại các lỗi gặp phải và cách khắc phục.
- [ ] Đo thời gian phản hồi và tối ưu nếu chậm.

## Giai đoạn 10: Triển khai và đóng gói

- [ ] Triển khai trên Ubuntu server hoặc máy ảo, cấu hình các dịch vụ tự khởi động.
- [ ] Chuẩn bị gói nộp: mã nguồn, file backup CSDL, mô hình đã huấn luyện, hướng dẫn cài đặt từng bước.
- [ ] Có thể dùng Docker để giáo viên chạy lại dễ dàng.

## Giai đoạn 11: Tài liệu và báo cáo

- [ ] Đặt giấy phép mã nguồn mở cho dự án (MIT hoặc Apache 2.0), liệt kê giấy phép của các thư viện và dataset. TACO có điều khoản riêng về ảnh, cần ghi rõ nguồn trích dẫn.
- [ ] Viết README, hướng dẫn cài đặt, sơ đồ kiến trúc và ERD.
- [ ] Báo cáo: mục tiêu, phương pháp, kết quả đánh giá mô hình, hạn chế và hướng phát triển.
- [ ] Chuẩn bị slide và kịch bản demo (nên có video dự phòng).

---

## Mốc thời gian gợi ý

| Tuần | Công việc |
|---|---|
| 1 | Giai đoạn 0–2 (môi trường, dữ liệu) |
| 2–3 | Giai đoạn 3 (huấn luyện) và 5–6 (CSDL, sơ đồ trường) |
| 4 | Giai đoạn 4 và 7 (API AI, chỉ đường) |
| 5 | Giai đoạn 8 (web) |
| 6 | Giai đoạn 9–11 (kiểm thử, đóng gói, báo cáo) |

## Rủi ro cần lưu ý

- Dữ liệu ít và mất cân bằng nên độ chính xác có thể thấp; cần gộp nhóm hợp lý.
- Ảnh TACO có thể không còn tải được hết từ Flickr.
- Mô hình thực tế thường kém hơn trên ảnh chụp mới; cần thử sớm bằng ảnh tự chụp.

---

## Giấy phép

Dự kiến: MIT hoặc Apache 2.0 (chốt ở Giai đoạn 11). Dataset TACO tuân theo điều khoản riêng của tác giả.
