# Project AI Agent Skills (`waste-campus`)

Bộ kỹ năng chuẩn hóa quy ước phát triển phần mềm mã nguồn mở (**house rules**) dành cho AI Agent và thành viên đóng góp trong dự án **Hệ thống AI nhận dạng rác, hướng dẫn phân loại tại chỗ và chỉ đường đến thùng rác phù hợp tại Trường Đại học Đại Nam**.

Cấu trúc thư mục `skills/` được tổ chức theo mô hình chuẩn của [FIT-DNU](https://github.com/FIT-DNU/Business-Internship/tree/main/skills): mỗi thư mục là một bộ quy ước chuyên biệt (`SKILL.md`), ngắn gọn ở phần đầu vào và tách tài liệu tham chiếu chi tiết khi cần thiết.

## Danh mục Skills

| Skill | Phạm vi áp dụng | Khi nào AI Agent kích hoạt |
|---|---|---|
| [`waste-git`](./waste-git/SKILL.md) | Git commit, nhánh, PR, test tái hiện lỗi | Khi viết/sửa commit message, tạo nhánh, mở hoặc cập nhật Pull Request |
| [`waste-guidelines`](./waste-guidelines/SKILL.md) | Kiến trúc code, AI/TACO, MySQL 9 bảng, PHP, OSS hygiene | Khi thiết kế hoặc sửa mã nguồn `ai/`, `database/`, `web/`, `docker-compose.yml`, tài liệu OSS |
| [`waste-review`](./waste-review/SKILL.md) | Quy trình tự kiểm tra & review code/PR | Khi review diff, kiểm tra lỗ hổng logic, data leakage, hay nghiệm thu tính năng |
| [`waste-security`](./waste-security/SKILL.md) | Bảo mật upload, SQL, FastAPI nội bộ, Admin CSRF, XSS, secret | Khi xử lý file tải lên, truy vấn DB, API, xác thực Admin, `embed.php`, `.env` |
| [`waste-stable-policy`](./waste-stable-policy/SKILL.md) | Chính sách nhánh ổn định (`main`) & kiểm soát mô hình/dữ liệu | Khi sửa lỗi trên nhánh demo/phát hành, đổi API/schema, hoặc công bố checkpoint AI |
| [`waste-web-guidelines`](./waste-web-guidelines/SKILL.md) | Giao diện người dùng, Leaflet `L.CRS.Simple`, Mobile, `embed.php` | Khi xây dựng hoặc chỉnh sửa `web/index.php`, `web/embed.php`, `web/assets/` |
| [`waste-oss-delivery`](./waste-oss-delivery/SKILL.md) | License OSS, template GitHub nhóm, CI/CD, Docker, GitHub Releases | Khi thiết lập `LICENSE`/`CONTRIBUTING`/CI, đóng gói Docker hoặc phát hành model `.pth` |
| [`waste-ai-ops`](./waste-ai-ops/SKILL.md) | Thu thập ảnh nhóm (`data_extra/`), train lặp, phân tích Confusion Matrix | Khi gộp ảnh chụp thực tế của nhóm, train lại `waste_4class_best.pth` hoặc sửa lỗi nhận diện |

## Nguyên tắc chung
1. **Đây là quy tắc bắt buộc (house rules)** của dự án mã nguồn mở này, không phải gợi ý chung chung.
2. **Tách biệt trách nhiệm:** AI chỉ dự đoán 4 nhóm rác (`tai_che`, `huu_co`, `nguy_hai`, `rac_con_lai`); toàn bộ quy tắc địa điểm (`Z1`–`Z18`), màu thùng (`B01`–`B18`) và tìm đường Dijkstra do Backend PHP + MySQL xử lý.
3. **Minh bạch mã nguồn mở:** Không commit bí mật, tuân thủ giấy phép (`LICENSE`, TACO citation, pretrained weights), và giữ khả năng chạy lại sạch từ đầu theo [HUONG_DAN_CAI_DAT.md](../HUONG_DAN_CAI_DAT.md).
