-- Schema CSDL cho hệ thống nhận dạng rác và hướng dẫn phân loại (ĐH Đại Nam)
-- Engine: MySQL 8.0+ (UTF8MB4)

CREATE TABLE IF NOT EXISTS locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS waste_groups (
    code VARCHAR(50) PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    location_id INT NOT NULL,
    status ENUM('active', 'full', 'maintenance') NOT NULL DEFAULT 'active',
    note VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_bins_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sorting_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    location_id INT NOT NULL,
    waste_group_code VARCHAR(50) NOT NULL,
    bin_id INT NOT NULL,
    instruction TEXT NOT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_location_waste_group (location_id, waste_group_code),
    CONSTRAINT fk_rules_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE,
    CONSTRAINT fk_rules_waste_group FOREIGN KEY (waste_group_code) REFERENCES waste_groups(code) ON DELETE CASCADE,
    CONSTRAINT fk_rules_bin FOREIGN KEY (bin_id) REFERENCES bins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recognition_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_uuid VARCHAR(64) NOT NULL UNIQUE,
    location_id INT NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    image_source VARCHAR(50) NOT NULL DEFAULT 'upload',
    ai_status ENUM('pending', 'ok', 'uncertain', 'timeout', 'error') NOT NULL DEFAULT 'pending',
    ai_waste_group VARCHAR(50) DEFAULT NULL,
    ai_waste_label VARCHAR(120) DEFAULT NULL,
    ai_confidence DECIMAL(5,4) DEFAULT NULL,
    confirmed_waste_group VARCHAR(50) DEFAULT NULL,
    confirmed_waste_label VARCHAR(120) DEFAULT NULL,
    confirmed_location_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_req_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS feedbacks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_uuid VARCHAR(64) DEFAULT NULL,
    location_id INT NOT NULL,
    waste_group_code VARCHAR(50) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('new', 'reviewed', 'resolved') NOT NULL DEFAULT 'new',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_fb_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
