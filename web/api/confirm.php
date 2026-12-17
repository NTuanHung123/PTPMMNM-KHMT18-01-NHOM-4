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

$wasteLabel = isset($input['waste_label']) && is_string($input['waste_label'])
    ? trim($input['waste_label'])
    : null;
$requestUuid = isset($input['request_id']) && is_string($input['request_id'])
    ? trim($input['request_id'])
    : null;

[, $service] = createRuleService($config);
$result = $service->resolveRule($locCheck['value'], $wgCheck['value'], $wasteLabel, $requestUuid);

if (!$result['ok']) {
    $err = $result['error'];
    jsonError($result['http_status'], $err['code'], $err['message'], $err['field'] ?? null);
}

jsonResponse(200, ['ok' => true, 'data' => $result['data']]);
