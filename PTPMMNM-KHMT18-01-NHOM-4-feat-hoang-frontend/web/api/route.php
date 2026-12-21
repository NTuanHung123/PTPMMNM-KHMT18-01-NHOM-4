<?php
declare(strict_types=1);

/**
 * API Định tuyến thùng rác gần nhất trên sơ đồ trường (Dijkstra):
 * GET/POST /api/route.php
 * Tham số:
 * - x (float, bắt buộc): Tọa độ X trên bản đồ 1152x864 (hoặc 0..1)
 * - y (float, bắt buộc): Tọa độ Y trên bản đồ 1152x864 (hoặc 0..1)
 * - waste_group (string, bắt buộc): tai_che | huu_co | nguy_hai | rac_con_lai | khong_ro
 * - waste_label (string, tùy chọn)
 * - status_overrides (object JSON, tùy chọn): { "B02": "full", ... } để mô phỏng trực tiếp thùng đầy/bảo trì
 */

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../src/CampusRouter.php';

use App\CampusRouter;
use App\Validator;

$input = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? readJsonOrPostInput() : $_GET;

if (!isset($input['x']) || !is_numeric($input['x']) || !isset($input['y']) || !is_numeric($input['y'])) {
    jsonError(400, 'INVALID_COORDINATES', 'Vui lòng nhập tọa độ X và Y hợp lệ.', 'coordinates');
}

$rawWg = (string) ($input['waste_group'] ?? 'tai_che');
$wgCheck = Validator::validateWasteGroup($rawWg, $config['waste_groups']);
if (!$wgCheck['ok']) {
    $err = $wgCheck['error'];
    jsonError(400, $err['code'], $err['message'], $err['field']);
}

$wasteLabel = isset($input['waste_label']) && is_string($input['waste_label'])
    ? trim($input['waste_label'])
    : null;

$overrides = [];
if (isset($input['status_overrides'])) {
    if (is_array($input['status_overrides'])) {
        $overrides = $input['status_overrides'];
    } elseif (is_string($input['status_overrides'])) {
        $decoded = json_decode($input['status_overrides'], true);
        if (is_array($decoded)) {
            $overrides = $decoded;
        }
    }
}

[$repo] = createRuleService($config);
$router = new CampusRouter($repo);
$routeData = $router->findNearestBinRoute(
    (float) $input['x'],
    (float) $input['y'],
    $wgCheck['value'],
    $wasteLabel,
    $overrides
);

jsonResponse(200, [
    'ok' => true,
    'data' => $routeData,
]);
