<?php
declare(strict_types=1);

/**
 * Shortest-path router using Dijkstra on the campus road graph.
 */
final class DijkstraRouter
{
    private float $metersPerPixel;

    public function __construct(float $metersPerPixel = 0.8)
    {
        $this->metersPerPixel = $metersPerPixel;
    }

    /**
     * Find the nearest active bin matching $wasteTypeId from $startLocation.
     *
     * @param array<string, array> $nodesByCode   keyed by road_nodes.code
     * @param array<int, array>    $edges         rows from road_edges
     * @param array                $startLocation row from locations
     * @param array<int, array>    $candidateBins active bins matching waste_type
     * @param array<int, array>    $rulesByLocBin optional rules indexed by "locId:binId"
     */
    public function findNearestBinRoute(
        array $nodesByCode,
        array $edges,
        array $startLocation,
        array $candidateBins,
        array $rulesByLocBin = []
    ): ?array {
        if (empty($candidateBins)) {
            return null;
        }

        // 1. Check if there is an active matching bin right at the user's current location
        $startLocId = (int) $startLocation['id'];
        foreach ($candidateBins as $bin) {
            if ((int) $bin['location_id'] === $startLocId) {
                $dPx = hypot(
                    (float) $bin['pixel_x'] - (float) $startLocation['pixel_x'],
                    (float) $bin['pixel_y'] - (float) $startLocation['pixel_y']
                );
                $dMeters = max(2.0, round($dPx * $this->metersPerPixel, 1));
                $ruleKey = $startLocId . ':' . (int) $bin['id'];

                return [
                    'target_bin' => $bin,
                    'is_same_location' => true,
                    'total_distance_meters' => $dMeters,
                    'estimated_walk_seconds' => (int) max(3, round($dMeters / 1.2)),
                    'streets' => ['Ngay tại khu vực ' . $startLocation['name']],
                    'node_codes' => [],
                    'path_points' => [
                        [
                            'lat' => (float) $startLocation['leaflet_lat'],
                            'lng' => (float) $startLocation['leaflet_lng'],
                            'label' => $startLocation['name'],
                            'type' => 'start',
                        ],
                        [
                            'lat' => (float) $bin['leaflet_lat'],
                            'lng' => (float) $bin['leaflet_lng'],
                            'label' => $bin['bin_name'],
                            'type' => 'bin',
                        ],
                    ],
                    'instruction_note' => $rulesByLocBin[$ruleKey]['instruction_note'] ?? null,
                ];
            }
        }

        // 2. Build adjacency list skipping blocked nodes/edges
        $startNodeCode = (string) $startLocation['nearest_road_node'];
        if (!isset($nodesByCode[$startNodeCode]) || (int) $nodesByCode[$startNodeCode]['is_blocked'] === 1) {
            return null;
        }

        $adj = [];
        foreach ($edges as $edge) {
            if ((int) $edge['is_blocked'] === 1) {
                continue;
            }
            $u = (string) $edge['from_node_code'];
            $v = (string) $edge['to_node_code'];
            if (
                !isset($nodesByCode[$u], $nodesByCode[$v]) ||
                (int) $nodesByCode[$u]['is_blocked'] === 1 ||
                (int) $nodesByCode[$v]['is_blocked'] === 1
            ) {
                continue;
            }
            $w = (float) $edge['distance_meters'];
            $street = (string) ($edge['street_name'] ?: '');
            $adj[$u][] = ['to' => $v, 'weight' => $w, 'street' => $street];
            if ((int) $edge['is_bidirectional'] === 1) {
                $adj[$v][] = ['to' => $u, 'weight' => $w, 'street' => $street];
            }
        }

        // 3. Run single-source Dijkstra from $startNodeCode
        $dist = [$startNodeCode => 0.0];
        $prevNode = [];
        $prevStreet = [];
        $visited = [];

        $pq = new SplPriorityQueue();
        $pq->setExtractFlags(SplPriorityQueue::EXTR_BOTH);
        $pq->insert($startNodeCode, 0.0);

        while (!$pq->isEmpty()) {
            $item = $pq->extract();
            $u = (string) $item['data'];
            if (isset($visited[$u])) {
                continue;
            }
            $visited[$u] = true;

            foreach ($adj[$u] ?? [] as $edge) {
                $v = $edge['to'];
                $alt = $dist[$u] + $edge['weight'];
                if (!isset($dist[$v]) || $alt < $dist[$v]) {
                    $dist[$v] = $alt;
                    $prevNode[$v] = $u;
                    $prevStreet[$v] = $edge['street'];
                    // Negate priority because SplPriorityQueue is a max-heap
                    $pq->insert($v, -$alt);
                }
            }
        }

        // 4. Pick reachable candidate bin with minimal total walking distance
        $startAccessPx = hypot(
            (float) $nodesByCode[$startNodeCode]['pixel_x'] - (float) $startLocation['pixel_x'],
            (float) $nodesByCode[$startNodeCode]['pixel_y'] - (float) $startLocation['pixel_y']
        );
        $startAccessMeters = $startAccessPx * $this->metersPerPixel;

        $bestBin = null;
        $bestTotalMeters = INF;
        $bestEndNode = null;

        foreach ($candidateBins as $bin) {
            $endNodeCode = (string) $bin['nearest_road_node'];
            if (!isset($dist[$endNodeCode])) {
                continue;
            }
            $endAccessPx = hypot(
                (float) $bin['pixel_x'] - (float) $nodesByCode[$endNodeCode]['pixel_x'],
                (float) $bin['pixel_y'] - (float) $nodesByCode[$endNodeCode]['pixel_y']
            );
            $total = $startAccessMeters + $dist[$endNodeCode] + ($endAccessPx * $this->metersPerPixel);
            if ($total < $bestTotalMeters) {
                $bestTotalMeters = $total;
                $bestBin = $bin;
                $bestEndNode = $endNodeCode;
            }
        }

        if ($bestBin === null || $bestEndNode === null) {
            return null;
        }

        // 5. Reconstruct node path and street names
        $nodePath = [];
        $streetsRaw = [];
        $curr = $bestEndNode;
        while ($curr !== null) {
            $nodePath[] = $curr;
            if (isset($prevStreet[$curr]) && $prevStreet[$curr] !== '') {
                $streetsRaw[] = $prevStreet[$curr];
            }
            $curr = $prevNode[$curr] ?? null;
        }
        $nodePath = array_reverse($nodePath);
        $streetsRaw = array_reverse($streetsRaw);

        $streets = [];
        foreach ($streetsRaw as $st) {
            if (empty($streets) || end($streets) !== $st) {
                $streets[] = $st;
            }
        }

        $pathPoints = [
            [
                'lat' => (float) $startLocation['leaflet_lat'],
                'lng' => (float) $startLocation['leaflet_lng'],
                'label' => $startLocation['name'],
                'type' => 'start',
            ],
        ];
        foreach ($nodePath as $nc) {
            $n = $nodesByCode[$nc];
            $pathPoints[] = [
                'lat' => (float) $n['leaflet_lat'],
                'lng' => (float) $n['leaflet_lng'],
                'label' => $n['name'],
                'type' => 'node',
            ];
        }
        $pathPoints[] = [
            'lat' => (float) $bestBin['leaflet_lat'],
            'lng' => (float) $bestBin['leaflet_lng'],
            'label' => $bestBin['bin_name'],
            'type' => 'bin',
        ];

        $ruleKey = (int) $bestBin['location_id'] . ':' . (int) $bestBin['id'];

        return [
            'target_bin' => $bestBin,
            'is_same_location' => false,
            'total_distance_meters' => round($bestTotalMeters, 1),
            'estimated_walk_seconds' => (int) max(5, round($bestTotalMeters / 1.2)),
            'streets' => $streets ?: ['Lối đi nội bộ khuôn viên'],
            'node_codes' => $nodePath,
            'path_points' => $pathPoints,
            'instruction_note' => $rulesByLocBin[$ruleKey]['instruction_note'] ?? null,
        ];
    }
}
