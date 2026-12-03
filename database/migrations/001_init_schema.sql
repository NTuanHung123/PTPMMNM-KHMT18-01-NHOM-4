-- ============================================================================
-- FIT4111 - Phát triển phần mềm mã nguồn mở
-- Đề tài: Nhận diện rác và chỉ đường đến thùng rác phù hợp trong khuôn viên trường
-- Cơ sở dữ liệu MySQL 8.0+ / MariaDB 10.6+ (mô hình 4 nhóm rác)
-- Bản đồ chuẩn: SƠ ĐỒ.jpg (715 x 429 px), Leaflet L.CRS.Simple
-- Quy đổi Leaflet: leaflet_lat = 429 - pixel_y, leaflet_lng = pixel_x
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS feedback_reports;
DROP TABLE IF EXISTS recognition_logs;
DROP TABLE IF EXISTS classification_rules;
DROP TABLE IF EXISTS trash_bins;
DROP TABLE IF EXISTS road_edges;
DROP TABLE IF EXISTS road_nodes;
DROP TABLE IF EXISTS waste_types;
DROP TABLE IF EXISTS locations;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Các nút giao thông trên đồ thị đường đi (đo trực tiếp trên SƠ ĐỒ.jpg 715x429)
CREATE TABLE road_nodes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE COMMENT 'Mã nút giao thông, vd: R_CONG_CHINH',
    name VARCHAR(120) NOT NULL COMMENT 'Tên nút / ngã rẽ',
    node_type ENUM('gate', 'intersection', 'building_access') NOT NULL DEFAULT 'intersection',
    pixel_x DECIMAL(7,2) NOT NULL COMMENT 'Tọa độ X (0..715)',
    pixel_y DECIMAL(7,2) NOT NULL COMMENT 'Tọa độ Y (0..429)',
    leaflet_lat DECIMAL(7,2) NOT NULL COMMENT '429 - pixel_y',
    leaflet_lng DECIMAL(7,2) NOT NULL COMMENT 'pixel_x',
    is_blocked TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 nếu lối đi qua nút bị chặn tạm thời',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Các cạnh nối trên đồ thị đường đi (trọng số khoảng cách pixel & mét)
CREATE TABLE road_edges (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    from_node_code VARCHAR(40) NOT NULL,
    to_node_code VARCHAR(40) NOT NULL,
    street_name VARCHAR(120) DEFAULT NULL COMMENT 'Tên tuyến đường trên sơ đồ',
    distance_px DECIMAL(8,2) NOT NULL COMMENT 'Khoảng cách Euclid trên ảnh (px)',
    distance_meters DECIMAL(8,2) NOT NULL COMMENT 'Khoảng cách ước lượng thực tế (m)',
    is_bidirectional TINYINT(1) NOT NULL DEFAULT 1,
    is_blocked TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 nếu đoạn đường đang sửa/bị chặn',
    UNIQUE KEY uq_edge_pair (from_node_code, to_node_code),
    CONSTRAINT fk_edge_from FOREIGN KEY (from_node_code) REFERENCES road_nodes(code) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_edge_to FOREIGN KEY (to_node_code) REFERENCES road_nodes(code) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Khu vực / Địa điểm trong Trường Đại học Đại Nam (19 khu vực)
CREATE TABLE locations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE COMMENT 'Mã khu vực, vd: CANTEEN, QUANG_TRUONG',
    name VARCHAR(120) NOT NULL COMMENT 'Tên hiển thị trên web và bản đồ',
    zone_group ENUM('hoc_tap', 'hanh_chinh', 'sinh_hoat', 'ky_tuc_xa', 'thuc_hanh', 'the_thao', 'giao_thong') NOT NULL,
    policy_profile VARCHAR(60) NOT NULL COMMENT 'Nhóm quy ước phân loại của khu vực',
    description VARCHAR(255) DEFAULT NULL,
    pixel_x DECIMAL(7,2) NOT NULL COMMENT 'Tọa độ X (0..715)',
    pixel_y DECIMAL(7,2) NOT NULL COMMENT 'Tọa độ Y (0..429)',
    leaflet_lat DECIMAL(7,2) NOT NULL COMMENT '429 - pixel_y',
    leaflet_lng DECIMAL(7,2) NOT NULL COMMENT 'pixel_x',
    nearest_road_node VARCHAR(40) NOT NULL COMMENT 'Nút giao thông nối vào đồ thị đường đi',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_location_road_node FOREIGN KEY (nearest_road_node) REFERENCES road_nodes(code) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Danh mục 4 nhóm rác chuẩn hóa (ánh xạ đủ 60 lớp TACO)
CREATE TABLE waste_types (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE COMMENT 'Mã nhóm rác dùng cho AI & API: tai_che, huu_co, nguy_hai, rac_con_lai',
    name_vi VARCHAR(120) NOT NULL COMMENT 'Tên tiếng Việt hiển thị',
    parent_group ENUM('huu_co', 'vo_co') NOT NULL COMMENT 'Phân cấp gốc Hữu cơ / Vô cơ',
    badge_color VARCHAR(20) NOT NULL DEFAULT '#6c757d',
    taco_supercategories TEXT NOT NULL COMMENT 'Các supercategory TACO tương ứng',
    taco_cat_ids VARCHAR(255) NOT NULL COMMENT 'Danh sách cat_id TACO (0..59) thuộc nhóm',
    sample_examples VARCHAR(255) DEFAULT NULL,
    default_instruction VARCHAR(255) NOT NULL COMMENT 'Hướng dẫn phân loại mặc định',
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Thùng rác đặt tại các khu vực
CREATE TABLE trash_bins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bin_code VARCHAR(40) NOT NULL UNIQUE COMMENT 'Mã định danh thùng rác',
    location_id INT UNSIGNED NOT NULL,
    bin_name VARCHAR(140) NOT NULL COMMENT 'Tên thùng rác hiển thị',
    bin_color ENUM('xanh_duong', 'xanh_la', 'vang', 'do', 'xam', 'nau', 'cam', 'trang') NOT NULL,
    compartment_type VARCHAR(80) NOT NULL COMMENT 'Nhóm thùng: Tái chế, Hữu cơ, Nguy hại/Y tế, Rác còn lại',
    primary_waste_type_id INT UNSIGNED NOT NULL COMMENT 'Nhóm rác chính thùng này tiếp nhận',
    pixel_x DECIMAL(7,2) NOT NULL,
    pixel_y DECIMAL(7,2) NOT NULL,
    leaflet_lat DECIMAL(7,2) NOT NULL,
    leaflet_lng DECIMAL(7,2) NOT NULL,
    nearest_road_node VARCHAR(40) NOT NULL,
    capacity_liters SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    status ENUM('active', 'maintenance', 'full') NOT NULL DEFAULT 'active',
    notes VARCHAR(255) DEFAULT NULL,
    CONSTRAINT fk_bins_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE,
    CONSTRAINT fk_bins_waste_type FOREIGN KEY (primary_waste_type_id) REFERENCES waste_types(id),
    CONSTRAINT fk_bins_road_node FOREIGN KEY (nearest_road_node) REFERENCES road_nodes(code) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Quy tắc phân loại theo địa điểm (khu vực x nhóm rác -> thùng tại chỗ)
CREATE TABLE classification_rules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    location_id INT UNSIGNED NOT NULL,
    waste_type_id INT UNSIGNED NOT NULL,
    trash_bin_id INT UNSIGNED NOT NULL,
    instruction_note VARCHAR(255) NOT NULL COMMENT 'Hướng dẫn xử lý cụ thể tại khu vực',
    updated_by VARCHAR(80) DEFAULT 'admin',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_location_waste (location_id, waste_type_id),
    CONSTRAINT fk_rules_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE,
    CONSTRAINT fk_rules_waste FOREIGN KEY (waste_type_id) REFERENCES waste_types(id) ON DELETE CASCADE,
    CONSTRAINT fk_rules_bin FOREIGN KEY (trash_bin_id) REFERENCES trash_bins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Nhật ký nhận dạng và xác nhận của người dùng
CREATE TABLE recognition_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_uuid CHAR(36) NOT NULL UNIQUE,
    location_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    image_source VARCHAR(120) DEFAULT 'user_upload',
    predicted_waste_code VARCHAR(40) DEFAULT NULL,
    confidence DECIMAL(5,4) DEFAULT NULL,
    uncertain_flag TINYINT(1) NOT NULL DEFAULT 0,
    confirmed_waste_code VARCHAR(40) DEFAULT NULL,
    matched_bin_id INT UNSIGNED DEFAULT NULL,
    route_distance_meters DECIMAL(8,2) DEFAULT NULL,
    model_version VARCHAR(50) DEFAULT NULL,
    status ENUM('pending', 'recognized', 'uncertain', 'manual_confirmed', 'python_error', 'no_bin_available') NOT NULL DEFAULT 'pending',
    error_message VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_logs_location FOREIGN KEY (location_id) REFERENCES locations(id),
    CONSTRAINT fk_logs_bin FOREIGN KEY (matched_bin_id) REFERENCES trash_bins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Phản hồi / báo lỗi hướng dẫn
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
