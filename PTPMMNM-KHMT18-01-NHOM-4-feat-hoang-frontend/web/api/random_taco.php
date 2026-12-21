<?php
declare(strict_types=1);

/**
 * Phục vụ ảnh toàn cảnh từ bộ dữ liệu TACO (thư mục TACO/data/batch_N)
 * hoặc fallback sang ảnh mẫu trong web/samples/ nếu chưa tải đủ ảnh gốc TACO.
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
    CURLOPT_TIMEOUT => 15,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_NOPROXY => '127.0.0.1,localhost',
]);
$rawBody = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($rawBody !== false && $httpCode < 400) {
    $decoded = json_decode((string) $rawBody, true);
    if (is_array($decoded) && !empty($decoded['ok'])) {
        $relFile = (string) $decoded['file_name'];
        jsonResponse(200, [
            'ok' => true,
            'data' => [
                'taco_id' => (int) $decoded['taco_id'],
                'filename' => 'taco_' . (int) $decoded['taco_id'] . '.jpg',
                'file_name' => $relFile,
                'total_pool' => (int) $decoded['total_pool'],
                'image_url' => '/api/random_taco.php?raw_file=' . rawurlencode($relFile),
                'analysis' => $decoded['analysis'],
            ],
        ]);
    }
}

// Fallback sang web/samples/*.jpg khi bộ ảnh TACO/data/batch_* chưa được tải về máy
$samples = glob(__DIR__ . '/../samples/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
if (empty($samples)) {
    jsonError(503, 'AI_SCENE_UNAVAILABLE', 'Không tìm thấy ảnh TACO hoặc ảnh mẫu trên máy chủ.');
}
$pickedPath = $samples[array_rand($samples)];
$pickedName = basename($pickedPath);
$mime = mime_content_type($pickedPath) ?: 'image/jpeg';

$cfile = new \CURLFile($pickedPath, $mime, $pickedName);
$chAna = curl_init($aiBase . '/analyze');
curl_setopt_array($chAna, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => ['image' => $cfile],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_NOPROXY => '127.0.0.1,localhost',
]);
$anaRaw = curl_exec($chAna);
$anaCode = (int) curl_getinfo($chAna, CURLINFO_HTTP_CODE);
curl_close($chAna);

$analysis = is_string($anaRaw) ? json_decode($anaRaw, true) : null;
if ($anaCode >= 400 || !is_array($analysis) || empty($analysis['ok'])) {
    jsonError(503, 'AI_SCENE_UNAVAILABLE', 'Dịch vụ AI chưa sẵn sàng để phân tích ảnh mẫu.');
}

jsonResponse(200, [
    'ok' => true,
    'data' => [
        'taco_id' => 0,
        'filename' => $pickedName,
        'file_name' => $pickedName,
        'total_pool' => count($samples),
        'image_url' => '/samples/' . rawurlencode($pickedName),
        'analysis' => $analysis,
    ],
]);
