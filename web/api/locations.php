<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonError(405, 'METHOD_NOT_ALLOWED', 'Chỉ hỗ trợ phương thức GET.');
}

[$repo] = createRuleService($config);

$locations = $repo->getAllLocations();
$wasteGroups = [];
foreach ($config['waste_groups'] as $code => $name) {
    $wasteGroups[] = ['code' => $code, 'name' => $name];
}

jsonResponse(200, [
    'ok' => true,
    'data' => [
        'locations' => $locations,
        'waste_groups' => $wasteGroups,
    ],
]);
