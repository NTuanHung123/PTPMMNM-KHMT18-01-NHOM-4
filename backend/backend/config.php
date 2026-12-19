<?php
// Cấu hình backend. Đổi địa chỉ dịch vụ AI bằng biến môi trường AI_URL nếu cần.
return [
    'ai_url'    => getenv('AI_URL') ?: 'http://127.0.0.1:8000',
    'max_bytes' => 10 * 1024 * 1024,
    'timeout'   => 60,
];
