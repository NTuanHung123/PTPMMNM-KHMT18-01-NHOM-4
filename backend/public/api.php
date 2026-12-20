<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
spl_autoload_register(fn(string $c) => require __DIR__ . '/../src/' . $c . '.php');
$config = require __DIR__ . '/../config.php';

function fail(int $code, string $msg): never
{
    http_response_code($code >= 400 && $code <= 599 ? $code : 502);
    echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'Chỉ nhận POST');
}
$finder = new BinFinder(__DIR__ . '/../data/bins.json');
$zoneId = (string) ($_POST['zone'] ?? '');
if ($finder->zone($zoneId) === null) {
    fail(400, 'Khu vực không hợp lệ');
}
$threshold = max(0.05, min(0.95, (float) ($_POST['threshold'] ?? 0.4)));
$confidence = ($_POST['confidence'] ?? '') !== '' ? max(0.1, min(0.95, (float) $_POST['confidence'])) : null;
$f = $_FILES['image'] ?? null;
if ($f === null || $f['error'] !== UPLOAD_ERR_OK) {
    fail(400, 'Chưa chọn ảnh hoặc tải lên bị lỗi');
}
if ($f['size'] > $config['max_bytes']) {
    fail(413, 'Ảnh lớn hơn 10 MB');
}
$mime = (string) mime_content_type($f['tmp_name']);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    fail(415, 'Chỉ nhận JPEG, PNG, WEBP');
}

try {
    $ai = (new AiClient($config['ai_url'], $config['timeout']))->detect($f['tmp_name'], $mime, $threshold, $confidence);
} catch (RuntimeException $e) {
    fail($e->getCode(), $e->getMessage());
}

$objects = [];
foreach ($ai['objects'] ?? [] as $o) {
    $type = $finder->binTypeFor((string) $o['group']);
    $o['bin'] = $type !== null ? $finder->nearest($zoneId, $type) : null;
    $objects[] = $o;
}
// Thùng gần nhất mỗi loại, dùng khi AI không xác định và người dùng chọn tay
$options = [];
foreach (array_keys(BinFinder::BIN_VI) as $type) {
    $options[$type] = $finder->nearest($zoneId, $type);
}

echo json_encode([
    'zone'     => $finder->zone($zoneId),
    'image'    => $ai['image'] ?? null,
    'objects'  => $objects,
    'options'  => $options,
    'versions' => ['classifier' => $ai['classifier_version'] ?? null, 'detector' => $ai['detector_version'] ?? null],
], JSON_UNESCAPED_UNICODE);
