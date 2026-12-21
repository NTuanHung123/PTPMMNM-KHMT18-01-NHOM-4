<?php
declare(strict_types=1);

/**
 * POST /api/analyze.php
 * Nhận tệp ảnh tải lên từ người dùng (multipart/form-data: image, location_id?),
 * kiểm tra an toàn MIME, lưu lịch sử và gọi dịch vụ Python AI /analyze để trả về
 * đầy đủ Vùng cắt (Mask), Khung bao (Box), Diện tích (px²), Môi trường và Thống kê xử lý rác.
 */

require_once __DIR__ . '/_bootstrap.php';

use App\Validator;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonError(405, 'METHOD_NOT_ALLOWED', 'Chỉ hỗ trợ phương thức POST.');
}

$imgCheck = Validator::validateImageFile($_FILES['image'] ?? null, $config['upload']);
if (!$imgCheck['ok']) {
    $err = $imgCheck['error'];
    jsonError(400, $err['code'], $err['message'], $err['field']);
}

$locationId = isset($_POST['location_id']) && is_numeric($_POST['location_id'])
    ? max(1, (int) $_POST['location_id'])
    : 1;
$requestUuid = Validator::sanitizeRequestId($_POST['request_id'] ?? null);

$uploadDir = $config['upload']['dir'];
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
    jsonError(500, 'UPLOAD_DIR_ERROR', 'Không tạo được thư mục lưu ảnh.');
}

$origName = basename((string) ($_FILES['image']['name'] ?? 'upload.jpg'));
$filename = date('Ymd') . '_' . $requestUuid . '.' . $imgCheck['ext'];
$storedRel = 'uploads/' . $filename;
$storedAbs = $uploadDir . '/' . $filename;

if (!move_uploaded_file($imgCheck['tmp_name'], $storedAbs)) {
    jsonError(500, 'UPLOAD_SAVE_ERROR', 'Không lưu được ảnh tải lên.');
}

$cfile = new \CURLFile($storedAbs, $imgCheck['mime'], $origName);
$ch = curl_init($config['ai']['url'] . '/analyze');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => ['image' => $cfile],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_NOPROXY => '127.0.0.1,localhost',
]);

$rawBody = curl_exec($ch);
$errno = curl_errno($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($rawBody === false || $errno !== 0 || $httpCode >= 500 || $httpCode === 0) {
    jsonError(503, 'AI_UNAVAILABLE', 'Dịch vụ phân tích AI hiện không khả dụng.', null, ['request_id' => $requestUuid]);
}

$analysis = json_decode((string) $rawBody, true);
if (!is_array($analysis) || empty($analysis['ok'])) {
    jsonError(502, 'AI_INVALID_RESPONSE', 'Phản hồi từ dịch vụ phân tích AI không hợp lệ.');
}

// Lưu lịch sử nhận diện vào CSDL / JSON Repository
try {
    [$repo] = createRuleService($config);
    if ($repo->findRecognitionRequest($requestUuid) === null) {
        $repo->saveRecognitionRequest([
            'request_uuid' => $requestUuid,
            'location_id' => $locationId,
            'image_path' => $storedRel,
            'image_source' => 'upload',
            'ai_status' => 'ok',
            'ai_waste_group' => $analysis['dominant_waste_group'] ?? 'khong_ro',
            'ai_waste_label' => $analysis['dominant_waste_label'] ?? 'Không rõ',
            'ai_confidence' => 1.0,
        ]);
    }
} catch (\Throwable $ignore) {
}

jsonResponse(200, [
    'ok' => true,
    'data' => [
        'request_id' => $requestUuid,
        'image_url' => '/' . $storedRel,
        'analysis' => $analysis,
    ],
]);
