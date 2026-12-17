<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

use App\AiClient;
use App\Validator;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonError(405, 'METHOD_NOT_ALLOWED', 'Chỉ hỗ trợ phương thức POST.');
}

$locCheck = Validator::validateLocationId($_POST['location_id'] ?? null);
if (!$locCheck['ok']) {
    $err = $locCheck['error'];
    jsonError(400, $err['code'], $err['message'], $err['field']);
}

$imgCheck = Validator::validateImageFile($_FILES['image'] ?? null, $config['upload']);
if (!$imgCheck['ok']) {
    $err = $imgCheck['error'];
    jsonError(400, $err['code'], $err['message'], $err['field']);
}

$requestUuid = Validator::sanitizeRequestId($_POST['request_id'] ?? null);
$imageSource = is_string($_POST['image_source'] ?? null) ? trim($_POST['image_source']) : 'upload';
if (!in_array($imageSource, ['upload', 'camera', 'taco_sample'], true)) {
    $imageSource = 'upload';
}

[$repo, $service] = createRuleService($config);

$existing = $repo->findRecognitionRequest($requestUuid);
if ($existing !== null) {
    $storedRel = (string) $existing['image_path'];
    $storedAbs = realpath(__DIR__ . '/../' . $storedRel) ?: (__DIR__ . '/../' . $storedRel);
} else {
    $uploadDir = $config['upload']['dir'];
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        jsonError(500, 'UPLOAD_DIR_ERROR', 'Không tạo được thư mục lưu ảnh.');
    }

    $filename = date('Ymd') . '_' . $requestUuid . '.' . $imgCheck['ext'];
    $storedRel = 'uploads/' . $filename;
    $storedAbs = $uploadDir . '/' . $filename;

    if (!move_uploaded_file($imgCheck['tmp_name'], $storedAbs)) {
        jsonError(500, 'UPLOAD_SAVE_ERROR', 'Không lưu được ảnh tải lên.');
    }
}

$aiClient = new AiClient($config['ai']);
$result = $service->handleRecognition(
    $requestUuid,
    $locCheck['value'],
    $storedRel,
    $storedAbs,
    $imgCheck['mime'],
    $imageSource,
    $aiClient
);

if (!$result['ok']) {
    $err = $result['error'];
    jsonError(
        $result['http_status'],
        $err['code'],
        $err['message'],
        $err['field'] ?? null,
        isset($err['request_id']) ? ['request_id' => $err['request_id']] : []
    );
}

jsonResponse(200, ['ok' => true, 'data' => $result['data']]);
