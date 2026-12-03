<?php
declare(strict_types=1);

require_once __DIR__ . '/DijkstraRouter.php';

/**
 * Queries campus graph & bins from MySQL and builds the routing response.
 */
final class WasteRoutingService
{
    private PDO $pdo;
    private DijkstraRouter $router;

    public function __construct(PDO $pdo, float $metersPerPixel = 0.8)
    {
        $this->pdo = $pdo;
        $this->router = new DijkstraRouter($metersPerPixel);
    }

    public function resolveRoute(int $locationId, string $wasteCode): array
    {
        $locStmt = $this->pdo->prepare('SELECT * FROM locations WHERE id = ? AND is_active = 1');
        $locStmt->execute([$locationId]);
        $startLocation = $locStmt->fetch();
        if (!$startLocation) {
            throw new RuntimeException('Khu vực đã chọn không tồn tại hoặc đang tạm khóa.');
        }

        $wtStmt = $this->pdo->prepare('SELECT * FROM waste_types WHERE code = ? AND is_active = 1');
        $wtStmt->execute([$wasteCode]);
        $wasteType = $wtStmt->fetch();
        if (!$wasteType) {
            throw new RuntimeException('Nhóm rác không hợp lệ: ' . $wasteCode);
        }
        $wasteTypeId = (int) $wasteType['id'];

        $nodesRows = $this->pdo->query('SELECT * FROM road_nodes')->fetchAll();
        $nodesByCode = [];
        foreach ($nodesRows as $row) {
            $nodesByCode[$row['code']] = $row;
        }
        $edges = $this->pdo->query('SELECT * FROM road_edges')->fetchAll();

        // Candidate active bins that accept this waste type (either primary_waste_type_id or via classification_rules)
        $binStmt = $this->pdo->prepare(
            'SELECT DISTINCT b.*, l.name AS location_name, l.code AS location_code
             FROM trash_bins b
             INNER JOIN locations l ON l.id = b.location_id
             LEFT JOIN classification_rules r ON r.trash_bin_id = b.id AND r.waste_type_id = :wt_rule
             WHERE l.is_active = 1
               AND b.status = "active"
               AND (b.primary_waste_type_id = :wt_primary OR r.id IS NOT NULL)'
        );
        $binStmt->execute([
            ':wt_rule' => $wasteTypeId,
            ':wt_primary' => $wasteTypeId,
        ]);
        $candidateBins = $binStmt->fetchAll();

        // Load location-specific instruction notes
        $rulesStmt = $this->pdo->prepare('SELECT * FROM classification_rules WHERE waste_type_id = ?');
        $rulesStmt->execute([$wasteTypeId]);
        $rulesByLocBin = [];
        foreach ($rulesStmt->fetchAll() as $rule) {
            $rulesByLocBin[$rule['location_id'] . ':' . $rule['trash_bin_id']] = $rule;
        }

        $route = $this->router->findNearestBinRoute(
            $nodesByCode,
            $edges,
            $startLocation,
            $candidateBins,
            $rulesByLocBin
        );

        return [
            'start_location' => $startLocation,
            'waste_type' => $wasteType,
            'route' => $route,
            'instruction' => $route['instruction_note'] ?? $wasteType['default_instruction'],
        ];
    }
}
