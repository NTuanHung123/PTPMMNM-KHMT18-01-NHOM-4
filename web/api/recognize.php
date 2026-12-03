<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/src/WasteRoutingService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Phương thức không hợp lệ.'], 405);
}

$cfg = app_config();
$locationId = filter_input(INPUT_POST, 'location_id', FILTER_VALIDATE_INT);
if (!$locationId || $locationId <= 0) {
    json_response(['error' => 'Vui lòng chọn khu vực bạn đang đứng.'], 400);
}

if (!isset($_FILES['image']) || !is_array($_FILES['image'])) {
    json_response(['error' => 'Vui lòng chụp hoặc tải lên ảnh rác.'], 400);
}

$file = $_FILES['image'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    json_response(['error' => 'Lỗi tải ảnh lên máy chủ (mã ' . $file['error'] . ').'], 400);
}
if ($file['size'] <= 0 || $file['size'] > $cfg['max_upload_bytes']) {
    json_response(['error' => 'Dung lượng ảnh phải từ 1 byte đến 10 MB.'], 413);
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file['tmp_name']);
$allowedMimes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];
if (!isset($allowedMimes[$mime])) {
    json_response(['error' => 'Chỉ chấp nhận ảnh định dạng JPG, PNG hoặc WEBP.'], 400);
}

if (!is_dir($cfg['upload_dir']) && !mkdir($cfg['upload_dir'], 0755, true)) {
    json_response(['error' => 'Không thể tạo thư mục lưu ảnh upload.'], 500);
}

$safeFilename = bin2hex(random_bytes(16)) . '.' . $allowedMimes[$mime];
$destPath = $cfg['upload_dir'] . '/' . $safeFilename;
$relativePath = 'uploads/' . $safeFilename;

if (!move_uploaded_file($file['tmp_name'], $destPath)) {
    json_response(['error' => 'Không thể lưu ảnh đã tải lên.'], 500);
}

$pdo = get_pdo();
$requestUuid = uuidv4();

try {
    // Call Python AI Service via cURL
    $ch = curl_init($cfg['ai_url'] . '/predict');
    $cfile = new CURLFile($destPath, $mime, $safeFilename);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['file' => $cfile],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $aiRaw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($aiRaw === false || $httpCode >= 400) {
        $errMsg = $curlErr !== '' ? $curlErr : ('HTTP ' . $httpCode . ' - ' . $aiRaw);
        $logStmt = $pdo->prepare(
            'INSERT INTO recognition_logs (request_uuid, location_id, image_path, status, error_message)
             VALUES (?, ?, ?, "python_error", ?)'
        );
        $logStmt->execute([$requestUuid, $locationId, $relativePath, mb_substr($errMsg, 0, 250)]);
        json_response([
            'error' => 'Dịch vụ AI tạm thời không phản hồi. Bạn vẫn có thể chọn thủ công nhóm rác bên dưới.',
            'log_id' => (int) $pdo->lastInsertId(),
            'image_path' => $relativePath,
        ], 502);
    }

    $aiData = json_decode($aiRaw, true);
    if (!is_array($aiData) || empty($aiData['waste_code'])) {
        throw new RuntimeException('Phản hồi JSON từ dịch vụ AI không hợp lệ.');
    }

    $wasteCode = (string) $aiData['waste_code'];
    $confidence = isset($aiData['confidence']) ? (float) $aiData['confidence'] : 0.0;
    $uncertain = !empty($aiData['uncertain']);
    $modelVersion = (string) ($aiData['model_version'] ?? 'unknown');

    $routingService = new WasteRoutingService($pdo, (float) $cfg['meters_per_pixel']);
    $resolved = $routingService->resolveRoute($locationId, $wasteCode);
    $route = $resolved['route'];

    $matchedBinId = $route ? (int) $route['target_bin']['id'] : null;
    $routeDistance = $route ? (float) $route['total_distance_meters'] : null;

    if ($route === null) {
        $status = 'no_bin_available';
    } elseif ($uncertain) {
        $status = 'uncertain';
    } else {
        $status = 'recognized';
    }

    $logStmt = $pdo->prepare(
        'INSERT INTO recognition_logs
         (request_uuid, location_id, image_path, predicted_waste_code, confidence, uncertain_flag,
          matched_bin_id, route_distance_meters, model_version, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $logStmt->execute([
        $requestUuid,
        $locationId,
        $relativePath,
        $wasteCode,
        $confidence,
        $uncertain ? 1 : 0,
        $matchedBinId,
        $routeDistance,
        $modelVersion,
        $status,
    ]);
    $logId = (int) $pdo->lastInsertId();

    json_response([
        'log_id' => $logId,
        'request_uuid' => $requestUuid,
        'image_path' => $relativePath,
        'ai' => $aiData,
        'waste_type' => $resolved['waste_type'],
        'start_location' => $resolved['start_location'],
        'instruction' => $resolved['instruction'],
        'route' => $route,
        'status' => $status,
    ]);
} catch (Throwable $e) {
    json_response(['error' => $e->getMessage()], 500);
}
