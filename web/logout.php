<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Auth.php';

use App\Auth;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: /');
    exit;
}
if (!Auth::validToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Yêu cầu đã hết hạn. Hãy tải lại trang rồi thử đăng xuất lại.');
}
Auth::logout();
header('Location: /');
exit;
