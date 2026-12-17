<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

use App\Validator;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonError(405, 'METHOD_NOT_ALLOWED', 'Chỉ hỗ trợ phương thức POST.');
}

$input = readJsonOrPostInput();

$locCheck = Validator::validateLocationId($input['location_id'] ?? null);
if (!$locCheck['ok']) {
    $err = $locCheck['error'];
    jsonError(400, $err['code'], $err['message'], $err['field']);
}

$wgCheck = Validator::validateWasteGroup($input['waste_group'] ?? null, $config['waste_groups']);
if (!$wgCheck['ok']) {
    $err = $wgCheck['error'];
    jsonError(400, $err['code'], $err['message'], $err['field']);
}

$message = isset($input['message']) && is_string($input['message']) ? trim($input['message']) : '';
if ($message === '') {
    jsonError(400, 'MISSING_MESSAGE', 'Vui lòng nhập nội dung góp ý.', 'message');
}

$requestUuid = isset($input['request_uuid']) && is_string($input['request_uuid'])
    ? trim($input['request_uuid'])
    : (isset($input['request_id']) && is_string($input['request_id']) ? trim($input['request_id']) : null);

[$repo] = createRuleService($config);
$location = $repo->findLocationById($locCheck['value']);
if ($location === null) {
    jsonError(404, 'LOCATION_NOT_FOUND', 'Địa điểm không tồn tại.', 'location_id');
}

$feedbackId = $repo->createFeedback($requestUuid, $locCheck['value'], $wgCheck['value'], $message);

jsonResponse(201, [
    'ok' => true,
    'data' => [
        'feedback_id' => $feedbackId,
        'message' => 'Đã ghi nhận góp ý của bạn. Cảm ơn bạn!',
    ],
]);
