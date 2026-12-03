<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Phương thức không hợp lệ.'], 405);
}

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    json_response(['error' => 'Dữ liệu JSON không hợp lệ.'], 400);
}

$logId = isset($input['recognition_log_id']) && (int) $input['recognition_log_id'] > 0
    ? (int) $input['recognition_log_id']
    : null;
$locationId = (int) ($input['location_id'] ?? 0);
$wasteCode = trim((string) ($input['waste_type_code'] ?? ''));
$suggestedBin = trim((string) ($input['suggested_bin_name'] ?? ''));
$comment = trim((string) ($input['comment'] ?? ''));

if ($locationId <= 0 || $wasteCode === '' || $comment === '') {
    json_response(['error' => 'Vui lòng nhập đầy đủ nội dung phản hồi.'], 400);
}

try {
    $pdo = get_pdo();
    $stmt = $pdo->prepare(
        'INSERT INTO feedback_reports (recognition_log_id, location_id, waste_type_code, suggested_bin_name, comment)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $logId,
        $locationId,
        mb_substr($wasteCode, 0, 40),
        $suggestedBin !== '' ? mb_substr($suggestedBin, 0, 140) : null,
        $comment,
    ]);

    json_response(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);
} catch (Throwable $e) {
    json_response(['error' => 'Không thể gửi phản hồi: ' . $e->getMessage()], 500);
}
