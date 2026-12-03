<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/src/WasteRoutingService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Phương thức không hợp lệ.'], 405);
}

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$locationId = isset($input['location_id']) ? (int) $input['location_id'] : 0;
$wasteCode = trim((string) ($input['waste_code'] ?? ''));
$logId = isset($input['log_id']) ? (int) $input['log_id'] : 0;

if ($locationId <= 0 || $wasteCode === '') {
    json_response(['error' => 'Thiếu location_id hoặc waste_code.'], 400);
}

try {
    $pdo = get_pdo();
    $cfg = app_config();
    $routingService = new WasteRoutingService($pdo, (float) $cfg['meters_per_pixel']);
    $resolved = $routingService->resolveRoute($locationId, $wasteCode);
    $route = $resolved['route'];

    if ($logId > 0) {
        $upd = $pdo->prepare(
            'UPDATE recognition_logs
             SET confirmed_waste_code = ?, matched_bin_id = ?, route_distance_meters = ?, status = ?
             WHERE id = ?'
        );
        $upd->execute([
            $wasteCode,
            $route ? (int) $route['target_bin']['id'] : null,
            $route ? (float) $route['total_distance_meters'] : null,
            $route ? 'manual_confirmed' : 'no_bin_available',
            $logId,
        ]);
    }

    json_response([
        'log_id' => $logId,
        'waste_type' => $resolved['waste_type'],
        'start_location' => $resolved['start_location'],
        'instruction' => $resolved['instruction'],
        'route' => $route,
        'status' => $route ? 'manual_confirmed' : 'no_bin_available',
    ]);
} catch (Throwable $e) {
    json_response(['error' => $e->getMessage()], 400);
}
