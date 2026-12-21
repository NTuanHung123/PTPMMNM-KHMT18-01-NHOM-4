# Hợp đồng API & Dữ liệu — Nhóm 4 (Đề tài 8)

> Tài liệu do **Thành viên 3 (Bùi Văn Minh — Backend PHP / Quy tắc)** tổng hợp để **TV1 (Frontend)**, **TV2 (AI Python)** và **TV4 (Bản đồ / Định tuyến)** phát triển song song và tích hợp.

---

## 1. Quy ước mã chuẩn toàn hệ thống

### 1.1. Mã nhóm rác (`waste_group`)
| Mã chuẩn | Tên hiển thị | Ghi chú |
|---|---|---|
| `tai_che` | Rác tái chế | Chai nhựa, lon, giấy, thủy tinh sạch |
| `huu_co` | Rác hữu cơ | Thức ăn thừa, vỏ trái cây, lá cây |
| `nguy_hai` | Rác nguy hại | Pin, bình xịt, bóng đèn, hóa chất |
| `rac_con_lai` | Rác còn lại | Túi nilon bẩn, hộp xốp, giấy ăn bẩn |
| `khong_ro` | Không rõ | Dùng khi AI không chắc chắn hoặc người dùng chọn "Không rõ" |

### 1.2. Trạng thái thùng rác (`bin_status`)
- `active`: Đang hoạt động bình thường
- `full`: Thùng đã đầy (không tiếp nhận thêm)
- `maintenance`: Đang bảo trì / tạm ngưng

### 1.3. Cấu trúc lỗi chuẩn (Mọi API PHP)
```json
{
  "ok": false,
  "error": {
    "code": "INVALID_FILE_TYPE",
    "message": "Định dạng tệp không được hỗ trợ. Chỉ chấp nhận JPG, PNG, WEBP.",
    "field": "image"
  }
}
```
Các mã lỗi chính:
- `MISSING_LOCATION` (`field: "location_id"`) — Chưa chọn địa điểm hoặc địa điểm không tồn tại.
- `MISSING_IMAGE` (`field: "image"`) — Chưa chọn tệp ảnh.
- `INVALID_FILE_TYPE` (`field: "image"`) — Tệp không phải ảnh hợp lệ (kiểm tra MIME thực tế).
- `FILE_TOO_LARGE` (`field: "image"`) — Ảnh vượt quá dung lượng cho phép (mặc định 5 MB).
- `AI_TIMEOUT` — Dịch vụ Python quá thời gian chờ (cho phép thử lại với cùng `request_id` hoặc chọn tay).
- `AI_UNAVAILABLE` — Không kết nối được dịch vụ Python hoặc phản hồi lỗi.
- `INVALID_WASTE_GROUP` (`field: "waste_group"`) — Mã nhóm rác không hợp lệ.
- `REQUEST_NOT_FOUND` (`field: "request_id"`) — Không tìm thấy mã yêu cầu nhận diện.
- `METHOD_NOT_ALLOWED` — Sai phương thức HTTP.

---

## 2. Hợp đồng giữa PHP ↔ Python AI Service (TV2 — Hải)

PHP gọi `POST {AI_SERVICE_URL}/predict` (`multipart/form-data` với field `image`).

**Response mong đợi từ Python (`200 OK`):**
```json
{
  "waste_group": "tai_che",
  "waste_label": "Chai nhựa",
  "confidence": 0.91,
  "needs_confirmation": false,
  "model_version": "taco-mobilenet-v1"
}
```
- Nếu `confidence < ngưỡng` hoặc vật ngoài danh mục, Python trả `needs_confirmation: true` (có thể kèm `waste_group: "khong_ro"`).
- Nếu Python timeout hoặc trả HTTP >= 500, PHP trả `AI_TIMEOUT` / `AI_UNAVAILABLE` để Frontend cho phép **thử lại** (giữ nguyên `request_id`) hoặc **chọn loại vật thủ công**.

---

## 3. Hợp đồng API PHP cho Frontend (TV1 — Hoàng) & Bản đồ (TV4 — Hùng)

### 3.1. `GET /api/locations.php`
Lấy danh sách địa điểm và danh sách 4 nhóm rác chuẩn để hiển thị trên giao diện.

**Response (`200 OK`):**
```json
{
  "ok": true,
  "data": {
    "locations": [
      { "id": 1, "code": "TOA_A", "name": "Tòa nhà A - Sảnh chính", "description": "Khu vực giảng đường A" },
      { "id": 2, "code": "CAN_TIN", "name": "Căng tin Đại Nam", "description": "Khu vực ăn uống" }
    ],
    "waste_groups": [
      { "code": "tai_che", "name": "Rác tái chế" },
      { "code": "huu_co", "name": "Rác hữu cơ" },
      { "code": "nguy_hai", "name": "Rác nguy hại" },
      { "code": "rac_con_lai", "name": "Rác còn lại" },
      { "code": "khong_ro", "name": "Không rõ" }
    ]
  }
}
```

### 3.2. `POST /api/recognize.php` (`multipart/form-data`)
Gửi ảnh và địa điểm để nhận diện.

**Input:**
- `location_id` (int, bắt buộc)
- `image` (file, bắt buộc: JPG/PNG/WEBP, <= 5MB)
- `request_id` (string UUID, tùy chọn — gửi lại cùng `request_id` khi retry để không tạo bản ghi trùng)
- `image_source` (string, tùy chọn: `upload` | `camera` | `taco_sample`, mặc định `upload`)

**Response (`200 OK`):**
```json
{
  "ok": true,
  "data": {
    "request_id": "req_6762a1f0b1234",
    "location": { "id": 1, "code": "TOA_A", "name": "Tòa nhà A - Sảnh chính" },
    "image_path": "uploads/20261218_req_6762a1f0b1234.jpg",
    "image_source": "upload",
    "ai": {
      "status": "ok",
      "waste_group": "tai_che",
      "waste_label": "Chai nhựa",
      "confidence": 0.91,
      "needs_confirmation": false
    }
  }
}
```
> Khi AI lỗi/timeout, HTTP trả `503` hoặc `504` kèm `request_id` đã lưu trong `error.request_id` (nếu ảnh đã được lưu hợp lệ) để người dùng có thể bấm **Thử lại** hoặc **Chọn loại vật bằng tay** mà không mất dữ liệu.

### 3.3. `POST /api/confirm.php` (`application/json` hoặc `form-urlencoded`)
Người dùng xác nhận/sửa loại rác (hoặc đổi địa điểm) và tra hướng dẫn tại chỗ.

**Input:**
```json
{
  "request_id": "req_6762a1f0b1234",
  "location_id": 1,
  "waste_group": "tai_che",
  "waste_label": "Chai nhựa"
}
```
*(Ghi chú: `request_id` có thể bỏ qua nếu người dùng chỉ đổi địa điểm trên thẻ kết quả đã có sẵn `waste_group`.)*

**Response (`200 OK`):**
```json
{
  "ok": true,
  "data": {
    "location": { "id": 1, "code": "TOA_A", "name": "Tòa nhà A - Sảnh chính" },
    "waste_group": { "code": "tai_che", "name": "Rác tái chế" },
    "waste_label": "Chai nhựa",
    "has_rule": true,
    "bin": {
      "id": 1,
      "code": "BIN_A_NHUA",
      "name": "Thùng Xanh Dương (Nhựa & Lon)",
      "status": "active",
      "status_label": "Đang hoạt động"
    },
    "instruction": "Đổ hết nước thừa, bóp gọn chai nhựa trước khi bỏ vào thùng.",
    "notes": "Áp dụng tại sảnh Tòa A.",
    "message": null,
    "routing": null
  }
}
```
- Nếu loại vật **chưa có quy tắc** tại địa điểm: `has_rule: false`, `bin: null`, `message: "Loại rác này chưa có hướng dẫn tại địa điểm đã chọn."`.
- Nếu thùng tương ứng đang `full` hoặc `maintenance`: `bin.status` phản ánh đúng trạng thái và `message` cảnh báo rõ (để TV4 kết hợp định tuyến sang thùng khả dụng gần nhất ở trường `routing`).

### 3.4. `POST /api/feedback.php` (`application/json` hoặc `form-urlencoded`)
Người dùng báo hướng dẫn chưa đúng ngay trên thẻ kết quả.

**Input:**
```json
{
  "request_id": "req_6762a1f0b1234",
  "location_id": 1,
  "waste_group": "tai_che",
  "message": "Tại sảnh A thùng xanh dương đã đầy, cần chuyển sang thùng tái chế tầng 1."
}
```

### 3.5. `GET /api/guide_card.php` (Đầu ra dùng lại — Thẻ hướng dẫn nhúng)
- Tham số query: `location_id` (bắt buộc), `waste_group` (bắt buộc), `format=html|json` (mặc định `html`).
- Cho phép các trang web khác nhúng trực tiếp qua `<iframe>` hoặc lấy JSON. Xem ví dụ tại `web/embed_demo.html`.
