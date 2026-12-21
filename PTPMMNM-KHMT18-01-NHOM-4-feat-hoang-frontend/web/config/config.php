<?php
declare(strict_types=1);

return [
    'db' => [
        'driver' => getenv('DB_DRIVER') ?: 'auto', // 'auto' ưu tiên MySQL, tự fallback sang JSON cục bộ khi MySQL chưa bật
        'strict' => (getenv('DB_STRICT') ?: '0') === '1',
        'json_fallback_path' => __DIR__ . '/../storage/local_db.json',
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'campus_waste_db',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '',
        'charset' => 'utf8mb4',
    ],
    'ai' => [
        'url' => rtrim(getenv('AI_SERVICE_URL') ?: 'http://127.0.0.1:8001', '/'),
        'timeout_seconds' => (int) (getenv('AI_TIMEOUT_SECONDS') ?: 30),
        'confidence_threshold' => (float) (getenv('AI_CONFIDENCE_THRESHOLD') ?: 0.60),
        // Bật AI_MOCK_MODE=1 nếu muốn test luồng PHP độc lập khi chưa chạy dịch vụ Python
        'mock_mode' => (getenv('AI_MOCK_MODE') ?: '0') === '1',
    ],
    'upload' => [
        'dir' => __DIR__ . '/../uploads',
        'max_bytes' => 5 * 1024 * 1024, // 5 MB
        'allowed_mime' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ],
    ],
    'admin' => [
        'password' => getenv('ADMIN_PASSWORD') ?: 'admin123',
    ],
    'waste_groups' => [
        'tai_che' => 'Rác tái chế',
        'huu_co' => 'Rác hữu cơ',
        'nguy_hai' => 'Rác nguy hại',
        'rac_con_lai' => 'Rác còn lại',
        'khong_ro' => 'Không rõ',
    ],
    'bin_statuses' => [
        'active' => 'Đang hoạt động',
        'full' => 'Thùng đã đầy',
        'maintenance' => 'Đang bảo trì',
    ],
];
