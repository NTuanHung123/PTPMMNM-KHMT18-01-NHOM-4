<?php
declare(strict_types=1);

/**
 * Phục vụ ảnh toàn cảnh từ bộ dữ liệu TACO (thư mục TACO/data/batch_N):
 * - GET /api/random_taco.php                 -> Chọn ngẫu nhiên 1 ảnh toàn cảnh TACO & trả kèm kết quả phân tích Mask/Box
 * - GET /api/random_taco.php?taco_id=1208    -> Lấy đúng Ảnh #1208 & kết quả phân tích Mask/Box
 * - GET /api/random_taco.php?raw_file=batch_7/000043.JPG -> Stream file ảnh gốc để hiển thị trên trình duyệt
 */

$tacoDataDir = realpath(__DIR__ . '/../../TACO/data');

if (isset($_GET['raw_file'])) {
    $rel = str_replace('\\', '/', trim((string) $_GET['raw_file']));
    if (!preg_match('#^batch_[0-9]+/[a-zA-Z0-9_.-]+\.(jpg|jpeg|png|webp)$#i', $rel)) {
        http_response_code(400);
        exit('Invalid TACO image path');
    }
    $full = ($tacoDataDir !== false) ? realpath($tacoDataDir . DIRECTORY_SEPARATOR . $rel) : false;
    if ($full === false || !str_starts_with($full, (string) $tacoDataDir) || !is_file($full)) {
        http_response_code(404);
        exit('Image not found');
    }
    $mime = mime_content_type($full) ?: 'image/jpeg';
    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=3600');
    readfile($full);
    exit;
}

require_once __DIR__ . '/_bootstrap.php';

$aiBase = $config['ai']['url'];
$query = '';
if (isset($_GET['taco_id']) && is_numeric($_GET['taco_id'])) {
    $query = '?taco_id=' . (int) $_GET['taco_id'];
}

$ch = curl_init($aiBase . '/taco_scene' . $query);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_NOPROXY => '127.0.0.1,localhost',
]);
$rawBody = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($rawBody === false || $httpCode >= 400) {
    jsonError(503, 'AI_SCENE_UNAVAILABLE', 'Không lấy được ảnh TACO từ dịch vụ AI.');
}

$decoded = json_decode((string) $rawBody, true);
if (!is_array($decoded) || empty($decoded['ok'])) {
    jsonError(502, 'AI_INVALID_SCENE', 'Phản hồi dữ liệu cảnh TACO không hợp lệ.');
}

$relFile = (string) $decoded['file_name'];
$imageUrl = '/api/random_taco.php?raw_file=' . rawurlencode($relFile);

jsonResponse(200, [
    'ok' => true,
    'data' => [
        'taco_id' => (int) $decoded['taco_id'],
        'filename' => 'taco_' . (int) $decoded['taco_id'] . '.jpg',
        'file_name' => $relFile,
        'total_pool' => (int) $decoded['total_pool'],
        'image_url' => $imageUrl,
        'analysis' => $decoded['analysis'],
    ],
]);
