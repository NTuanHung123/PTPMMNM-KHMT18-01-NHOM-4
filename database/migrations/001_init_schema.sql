-- ============================================================================
-- FIT4111 - Đề tài 8: Ứng dụng nhận dạng rác và hướng dẫn phân loại
-- Cơ sở dữ liệu MySQL (tương thích MySQL 8.0+ / MariaDB 10.6+)
-- Hệ tọa độ bản đồ Leaflet L.CRS.Simple dựa trên ảnh docs/so_do_truong_dai_nam.jpg
-- Kích thước ảnh chuẩn: width = 715 px, height = 429 px
-- Quy đổi Leaflet: leaflet_lat = 429 - pixel_y, leaflet_lng = pixel_x
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS feedback_reports;
DROP TABLE IF EXISTS recognition_logs;
DROP TABLE IF EXISTS classification_rules;
DROP TABLE IF EXISTS trash_bins;
DROP TABLE IF EXISTS waste_types;
DROP TABLE IF EXISTS locations;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Khu vực / Địa điểm trong Trường Đại học Đại Nam
CREATE TABLE locations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE COMMENT 'Mã khu vực, vd: CANTEEN, QUANG_TRUONG',
    name VARCHAR(120) NOT NULL COMMENT 'Tên hiển thị trên web và bản đồ',
    zone_group ENUM('hoc_tap', 'hanh_chinh', 'sinh_hoat', 'ky_tuc_xa', 'thuc_hanh', 'the_thao', 'giao_thong') NOT NULL,
    policy_profile VARCHAR(60) NOT NULL COMMENT 'Nhóm quy ước phân loại của khu vực',
    description VARCHAR(255) DEFAULT NULL,
    pixel_x DECIMAL(7,2) NOT NULL COMMENT 'Tọa độ X (tính từ trái, 0..715)',
    pixel_y DECIMAL(7,2) NOT NULL COMMENT 'Tọa độ Y (tính từ trên, 0..429)',
    leaflet_lat DECIMAL(7,2) NOT NULL COMMENT '429 - pixel_y cho Leaflet CRS.Simple',
    leaflet_lng DECIMAL(7,2) NOT NULL COMMENT 'pixel_x cho Leaflet CRS.Simple',
    nearest_road_node VARCHAR(40) NOT NULL COMMENT 'Nút giao thông gần nhất trên đồ thị đường đi',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Danh mục loại rác chuẩn hóa (ánh xạ từ TACO 60 classes / 28 supercategories)
CREATE TABLE waste_types (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE COMMENT 'Mã loại rác dùng trao đổi JSON giữa PHP & Python YOLO',
    name_vi VARCHAR(120) NOT NULL COMMENT 'Tên tiếng Việt hiển thị cho người dùng',
    taco_supercategories TEXT NOT NULL COMMENT 'Các supercategory TACO tương ứng',
    taco_cat_ids VARCHAR(255) NOT NULL COMMENT 'Danh sách cat_id trong annotations.json',
    sample_examples VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Thùng rác đặt tại các khu vực
CREATE TABLE trash_bins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bin_code VARCHAR(40) NOT NULL UNIQUE COMMENT 'Mã định danh thùng rác, vd: BIN-QT-NHUA',
    location_id INT UNSIGNED NOT NULL,
    bin_name VARCHAR(140) NOT NULL COMMENT 'Tên thùng rác hiển thị trên hướng dẫn & popup Leaflet',
    bin_color ENUM('xanh_duong', 'xanh_la', 'vang', 'do', 'xam', 'nau', 'cam', 'trang') NOT NULL,
    compartment_type VARCHAR(80) NOT NULL COMMENT 'Nhóm thùng: Tái chế nhựa, Hữu cơ, Y tế/Thí nghiệm, Rác chung...',
    pixel_x DECIMAL(7,2) NOT NULL,
    pixel_y DECIMAL(7,2) NOT NULL,
    leaflet_lat DECIMAL(7,2) NOT NULL,
    leaflet_lng DECIMAL(7,2) NOT NULL,
    nearest_road_node VARCHAR(40) NOT NULL,
    capacity_liters SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    status ENUM('active', 'maintenance', 'full') NOT NULL DEFAULT 'active',
    notes VARCHAR(255) DEFAULT NULL,
    CONSTRAINT fk_bins_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Quy tắc phân loại theo địa điểm (tách riêng nhận dạng vật khỏi quy tắc thùng tại địa điểm)
CREATE TABLE classification_rules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    location_id INT UNSIGNED NOT NULL,
    waste_type_id INT UNSIGNED NOT NULL,
    trash_bin_id INT UNSIGNED NOT NULL,
    instruction_note VARCHAR(255) NOT NULL COMMENT 'Hướng dẫn xử lý cụ thể trước khi bỏ vào thùng',
    updated_by VARCHAR(80) DEFAULT 'admin',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_location_waste (location_id, waste_type_id),
    CONSTRAINT fk_rules_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE,
    CONSTRAINT fk_rules_waste FOREIGN KEY (waste_type_id) REFERENCES waste_types(id) ON DELETE CASCADE,
    CONSTRAINT fk_rules_bin FOREIGN KEY (trash_bin_id) REFERENCES trash_bins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Nhật ký nhận dạng và xác nhận của người dùng (tránh tạo bản ghi trùng khi retry)
CREATE TABLE recognition_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_uuid CHAR(36) NOT NULL UNIQUE COMMENT 'Idempotency key từ PHP tránh trùng khi thử lại Python API',
    location_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    image_source VARCHAR(120) DEFAULT 'user_upload' COMMENT 'Nguồn ảnh: taco_test, campus_capture, user_upload',
    predicted_waste_code VARCHAR(40) DEFAULT NULL,
    confidence DECIMAL(5,4) DEFAULT NULL,
    confirmed_waste_code VARCHAR(40) DEFAULT NULL COMMENT 'Loại vật sau khi người dùng xác nhận hoặc sửa tay',
    matched_bin_id INT UNSIGNED DEFAULT NULL,
    model_version VARCHAR(50) DEFAULT NULL,
    status ENUM('pending', 'recognized', 'manual_confirmed', 'python_error', 'no_rule_at_location') NOT NULL DEFAULT 'pending',
    error_message VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_logs_location FOREIGN KEY (location_id) REFERENCES locations(id),
    CONSTRAINT fk_logs_bin FOREIGN KEY (matched_bin_id) REFERENCES trash_bins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Phản hồi / báo lỗi hướng dẫn chưa đúng trên thẻ kết quả
CREATE TABLE feedback_reports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    recognition_log_id BIGINT UNSIGNED DEFAULT NULL,
    location_id INT UNSIGNED NOT NULL,
    waste_type_code VARCHAR(40) NOT NULL,
    suggested_bin_name VARCHAR(140) DEFAULT NULL,
    comment TEXT NOT NULL,
    status ENUM('open', 'reviewed', 'resolved') NOT NULL DEFAULT 'open',
    reviewer_note VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_feedback_log FOREIGN KEY (recognition_log_id) REFERENCES recognition_logs(id) ON DELETE SET NULL,
    CONSTRAINT fk_feedback_location FOREIGN KEY (location_id) REFERENCES locations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
