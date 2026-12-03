<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

try {
    $pdo = get_pdo();
    $cfg = app_config();

    $locations = $pdo->query('SELECT * FROM locations WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    $wasteTypes = $pdo->query('SELECT * FROM waste_types WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    $bins = $pdo->query(
        'SELECT b.*, l.name AS location_name, wt.code AS waste_code, wt.name_vi AS waste_name_vi
         FROM trash_bins b
         INNER JOIN locations l ON l.id = b.location_id
         INNER JOIN waste_types wt ON wt.id = b.primary_waste_type_id
         ORDER BY b.id ASC'
    )->fetchAll();
    $nodes = $pdo->query('SELECT * FROM road_nodes ORDER BY id ASC')->fetchAll();
    $edges = $pdo->query('SELECT * FROM road_edges ORDER BY id ASC')->fetchAll();

    json_response([
        'map' => [
            'image_url' => 'assets/img/so_do_truong_dai_nam.jpg',
            'width' => $cfg['map_width'],
            'height' => $cfg['map_height'],
        ],
        'locations' => $locations,
        'waste_types' => $wasteTypes,
        'trash_bins' => $bins,
        'road_nodes' => $nodes,
        'road_edges' => $edges,
    ]);
} catch (Throwable $e) {
    json_response(['error' => 'Không thể tải dữ liệu bản đồ: ' . $e->getMessage()], 500);
}
