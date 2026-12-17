-- Dữ liệu mẫu cho Trường Đại học Đại Nam (Đề tài 8)
-- Thiết kế phục vụ ca demo: cùng một chai nhựa ở 2 địa điểm ra tên thùng và hướng dẫn khác nhau,
-- có thùng active/full/maintenance và có cặp địa điểm-loại rác chưa có quy tắc để kiểm thử.

INSERT INTO waste_groups (code, name, description, sort_order) VALUES
('tai_che', 'Rác tái chế', 'Chai nhựa, lon kim loại, giấy sạch, thủy tinh', 1),
('huu_co', 'Rác hữu cơ', 'Thức ăn thừa, vỏ trái cây, bã trà/cà phê', 2),
('nguy_hai', 'Rác nguy hại', 'Pin, bình xịt, bóng đèn, rác điện tử nhỏ', 3),
('rac_con_lai', 'Rác còn lại', 'Túi nilon bẩn, hộp xốp, giấy ăn đã dùng', 4),
('khong_ro', 'Không rõ', 'Người dùng hoặc AI chưa xác định chắc chắn loại vật', 5)
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description);

INSERT INTO locations (id, code, name, description) VALUES
(1, 'TOA_A', 'Tòa nhà A - Sảnh chính', 'Khu vực sảnh tầng 1 giảng đường A'),
(2, 'CAN_TIN', 'Căng tin Đại Nam', 'Khu vực ăn uống sinh viên'),
(3, 'SAN_BONG', 'Khu vực Sân thể thao', 'Khu vực ngoài trời gần sân bóng')
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description);

INSERT INTO bins (id, code, name, location_id, status, note) VALUES
(1, 'BIN_A_RECYCLE', 'Thùng Xanh Dương - Tái chế (Sảnh A)', 1, 'active', 'Đặt cạnh cầu thang bộ tầng 1'),
(2, 'BIN_A_ORGANIC', 'Thùng Xanh Lá - Hữu cơ (Sảnh A)', 1, 'active', 'Đặt cạnh khu nước uống'),
(3, 'BIN_A_OTHER', 'Thùng Xám - Rác còn lại (Sảnh A)', 1, 'active', 'Đặt cạnh cửa ra vào'),
(4, 'BIN_CT_PLASTIC', 'Thùng Vàng - Thu gom Nhựa & Lon (Căng tin)', 2, 'active', 'Khu vực phân loại riêng cho chai nhựa và lon nước'),
(5, 'BIN_CT_ORGANIC', 'Thùng Xanh Lá - Thức ăn thừa (Căng tin)', 2, 'active', 'Đặt cạnh quầy thu khay'),
(6, 'BIN_CT_OTHER', 'Thùng Xám - Rác còn lại (Căng tin)', 2, 'full', 'Thùng đang đầy, chờ thu gom'),
(7, 'BIN_SB_GENERAL', 'Thùng Đôi Ngoài Trời - Tái chế (Sân bóng)', 3, 'maintenance', 'Đang bảo trì nắp thùng')
ON DUPLICATE KEY UPDATE name = VALUES(name), status = VALUES(status), note = VALUES(note);

-- Quy tắc tại Tòa A vs Căng tin cho cùng loại 'tai_che' (chai nhựa) ra 2 thùng khác nhau
INSERT INTO sorting_rules (location_id, waste_group_code, bin_id, instruction, notes) VALUES
(1, 'tai_che', 1, 'Đổ hết nước thừa, tháo nắp và bỏ chai nhựa/lon/giấy sạch vào Thùng Xanh Dương - Tái chế (Sảnh A).', 'Quy ước chuẩn tại giảng đường A'),
(1, 'huu_co', 2, 'Bỏ vỏ trái cây, thực phẩm thừa vào Thùng Xanh Lá - Hữu cơ (Sảnh A).', 'Không bỏ kèm túi nilon'),
(1, 'rac_con_lai', 3, 'Bỏ túi nilon bẩn, hộp xốp và giấy ăn đã dùng vào Thùng Xám - Rác còn lại (Sảnh A).', NULL),

(2, 'tai_che', 4, 'Rửa sơ hoặc đổ hết nước ngọt, bỏ chai nhựa và lon vào Thùng Vàng - Thu gom Nhựa & Lon (Căng tin).', 'Căng tin tách riêng thùng vàng cho nhựa & lon'),
(2, 'huu_co', 5, 'Gạt bỏ thức ăn thừa vào Thùng Xanh Lá - Thức ăn thừa (Căng tin) trước khi trả khay.', NULL),
(2, 'rac_con_lai', 6, 'Bỏ giấy ăn, ống hút, túi bẩn vào Thùng Xám (Căng tin).', 'Thùng này hiện đang đầy trong dữ liệu mẫu để test cảnh báo'),

(3, 'tai_che', 7, 'Bỏ chai nước thể thao vào Thùng Đôi Ngoài Trời - Tái chế (Sân bóng).', 'Thùng mẫu đang ở trạng thái maintenance')
ON DUPLICATE KEY UPDATE bin_id = VALUES(bin_id), instruction = VALUES(instruction), notes = VALUES(notes);

-- Lưu ý: cố ý CHƯA tạo quy tắc cho 'nguy_hai' ở các địa điểm trên để kiểm thử ca
-- "báo nếu một loại vật chưa có hướng dẫn tại địa điểm đó".

INSERT INTO feedbacks (request_uuid, location_id, waste_group_code, message, status) VALUES
('req_sample_001', 2, 'rac_con_lai', 'Thùng Xám ở căng tin đã đầy từ trưa nay.', 'new');
