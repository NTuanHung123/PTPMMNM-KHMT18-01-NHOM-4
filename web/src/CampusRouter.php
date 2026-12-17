<?php
declare(strict_types=1);

namespace App;

/**
 * Bộ định tuyến Dijkstra trên mạng đường khuôn viên Trường Đại học Đại Nam (1152 x 864 px).
 * Kết hợp dữ liệu số hóa từ map-routing/data/{roads,locations,bins}.json và trạng thái thùng rác
 * để tìm thùng rác phù hợp gần nhất từ tọa độ (x, y) bất kỳ, tự động né thùng ĐẦY hoặc BẢO TRÌ.
 */
class CampusRouter
{
    public const MAP_WIDTH = 1152;
    public const MAP_HEIGHT = 864;
    // Quy đổi ước lượng trên sơ đồ khuôn viên (~0.38 mét / pixel)
    private const METERS_PER_PIXEL = 0.38;

    private array $nodes = [];
    private array $edges = [];
    private array $bins = [];

    public function __construct(?RuleRepositoryInterface $repo = null)
    {
        $this->initRoadGraph();
        $this->initCampusBins($repo);
    }

    private function initRoadGraph(): void
    {
        // 11 nút chính từ map-routing/data/roads.json + các nút lối đi nội bộ nối các phân khu Z1..Z18
        $rawNodes = [
            'N01' => ['x' => 100.0, 'y' => 0.0,   'name' => 'Đầu bắc trục đường phía Tây'],
            'N02' => ['x' => 100.0, 'y' => 263.0, 'name' => 'Ngã ba Cổng chính'],
            'N03' => ['x' => 100.0, 'y' => 864.0, 'name' => 'Đầu nam trục đường phía Tây'],
            'N04' => ['x' => 198.0, 'y' => 80.0,  'name' => 'Ngã tư Tây Bắc (Đường Phượng Vĩ)'],
            'N05' => ['x' => 198.0, 'y' => 263.0, 'name' => 'Lối vào Cổng chính'],
            'N06' => ['x' => 198.0, 'y' => 427.0, 'name' => 'Góc Tây Nam Giảng đường (Đường Giảng Hướng 1)'],
            'N07' => ['x' => 515.0, 'y' => 80.0,  'name' => 'Ngã tư Đường Phượng Vĩ – Đường Bằng Lăng'],
            'N08' => ['x' => 515.0, 'y' => 427.0, 'name' => 'Ngã tư Đường Giảng Hướng 1 – Đường Bằng Lăng'],
            'N09' => ['x' => 515.0, 'y' => 679.0, 'name' => 'Ngã ba Đường Bằng Lăng – Đường Bồ Đề'],
            'N10' => ['x' => 821.0, 'y' => 80.0,  'name' => 'Ngã tư Đông Bắc (Đường Phượng Vĩ – Giảng Hướng 2)'],
            'N11' => ['x' => 821.0, 'y' => 679.0, 'name' => 'Ngã tư Đông Nam (Đường Giảng Hướng 2 – Bồ Đề)'],
            // Các nút phụ trên trục đường để rẽ vào Quảng trường, KTX, Khu thể thao, Nhà xe
            'N12' => ['x' => 515.0, 'y' => 263.0, 'name' => 'Lối rẽ Quảng trường – Đường Bằng Lăng'],
            'N13' => ['x' => 821.0, 'y' => 240.0, 'name' => 'Lối sang Nhà xe ngoài (Đường Giảng Hướng 2)'],
            'N14' => ['x' => 821.0, 'y' => 489.0, 'name' => 'Lối sang KTX 15 tầng (Đường Giảng Hướng 2)'],
            'N15' => ['x' => 670.0, 'y' => 679.0, 'name' => 'Lối sang Thao trường & Khu thể thao (Đường Bồ Đề)'],
            'N16' => ['x' => 515.0, 'y' => 760.0, 'name' => 'Lối vào Khu TH Điều dưỡng & Khu thể thao'],
        ];
        foreach ($rawNodes as $id => $n) {
            $this->nodes[$id] = ['id' => $id, 'x' => $n['x'], 'y' => $n['y'], 'name' => $n['name']];
        }

        $rawEdges = [
            ['N01', 'N02', 'Trục đường phía Tây'],
            ['N02', 'N03', 'Trục đường phía Tây'],
            ['N02', 'N05', 'Đường vào Cổng chính'],
            ['N04', 'N05', 'Đường nội bộ phía Tây'],
            ['N05', 'N06', 'Đường nội bộ phía Tây'],
            ['N04', 'N07', 'Đường Phượng Vĩ'],
            ['N07', 'N10', 'Đường Phượng Vĩ'],
            ['N07', 'N12', 'Đường Bằng Lăng'],
            ['N12', 'N08', 'Đường Bằng Lăng'],
            ['N08', 'N09', 'Đường Bằng Lăng'],
            ['N05', 'N12', 'Lối đi bộ qua Quảng trường trung tâm'],
            ['N06', 'N08', 'Đường Giảng Hướng 1'],
            ['N10', 'N13', 'Đường Giảng Hướng 2'],
            ['N13', 'N14', 'Đường Giảng Hướng 2'],
            ['N14', 'N11', 'Đường Giảng Hướng 2'],
            ['N09', 'N15', 'Đường Bồ Đề'],
            ['N15', 'N11', 'Đường Bồ Đề'],
            ['N09', 'N16', 'Lối đi Khu Điều dưỡng & Thể thao'],
        ];

        foreach ($rawEdges as $idx => [$u, $v, $roadName]) {
            $dist = $this->euclid($this->nodes[$u]['x'], $this->nodes[$u]['y'], $this->nodes[$v]['x'], $this->nodes[$v]['y']);
            $this->edges[] = [
                'id' => 'E' . ($idx + 1),
                'from' => $u,
                'to' => $v,
                'name' => $roadName,
                'length_px' => $dist,
            ];
        }
    }

    private function initCampusBins(?RuleRepositoryInterface $repo): void
    {
        // 18 cụm thùng rác B01..B18 khớp chính xác tọa độ pixel trên campus-map-base.webp (1152 x 864)
        $catalog = [
            ['id' => 'B01', 'area_id' => 'Z1',  'area_name' => 'Tòa Hiệu bộ',                 'x' => 275, 'y' => 224, 'waste_types' => ['tai_che', 'rac_con_lai'],                       'status' => 'active'],
            ['id' => 'B02', 'area_id' => 'Z2',  'area_name' => 'Tòa Giảng đường 1 (Tòa A)',    'x' => 519, 'y' => 154, 'waste_types' => ['tai_che', 'rac_con_lai'],                       'status' => 'active'],
            ['id' => 'B03', 'area_id' => 'Z3',  'area_name' => 'Quảng trường trung tâm',      'x' => 425, 'y' => 274, 'waste_types' => ['tai_che', 'huu_co', 'rac_con_lai'],             'status' => 'active'],
            ['id' => 'B04', 'area_id' => 'Z4',  'area_name' => 'Tòa Giảng đường 2',           'x' => 519, 'y' => 351, 'waste_types' => ['tai_che', 'rac_con_lai'],                       'status' => 'active'],
            ['id' => 'B05', 'area_id' => 'Z5',  'area_name' => 'Tòa Khởi nghiệp',             'x' => 275, 'y' => 349, 'waste_types' => ['tai_che', 'rac_con_lai'],                       'status' => 'active'],
            ['id' => 'B06', 'area_id' => 'Z6',  'area_name' => 'Cổng chính',                  'x' => 170, 'y' => 259, 'waste_types' => ['tai_che', 'rac_con_lai'],                       'status' => 'active'],
            ['id' => 'B07', 'area_id' => 'Z7',  'area_name' => 'Sân bóng chuyền',             'x' => 593, 'y' => 178, 'waste_types' => ['tai_che', 'rac_con_lai'],                       'status' => 'active'],
            ['id' => 'B08', 'area_id' => 'Z8',  'area_name' => 'KTX khối A',                  'x' => 593, 'y' => 297, 'waste_types' => ['tai_che', 'huu_co', 'nguy_hai', 'rac_con_lai'], 'status' => 'active'],
            // B09 (Căng tin): ngăn rac_con_lai mặc định 'full' khớp với dữ liệu mẫu 001_sample_data.sql (BIN_CT_OTHER = full)
            ['id' => 'B09', 'area_id' => 'Z9',  'area_name' => 'Căng tin Đại Nam',            'x' => 736, 'y' => 145, 'waste_types' => ['tai_che', 'huu_co', 'rac_con_lai'],             'status' => 'active', 'per_type_status' => ['rac_con_lai' => 'full']],
            ['id' => 'B10', 'area_id' => 'Z10', 'area_name' => 'KTX khối B & Tòa A13',        'x' => 715, 'y' => 384, 'waste_types' => ['tai_che', 'huu_co', 'nguy_hai', 'rac_con_lai'], 'status' => 'active'],
            ['id' => 'B11', 'area_id' => 'Z11', 'area_name' => 'Khu thực hành Dược 2',        'x' => 593, 'y' => 454, 'waste_types' => ['tai_che', 'nguy_hai', 'rac_con_lai'],           'status' => 'active'],
            ['id' => 'B12', 'area_id' => 'Z12', 'area_name' => 'Nhà xe sinh viên (trong)',    'x' => 593, 'y' => 509, 'waste_types' => ['tai_che', 'rac_con_lai'],                       'status' => 'active'],
            ['id' => 'B13', 'area_id' => 'Z13', 'area_name' => 'Trung tâm GDTC & Dược 1',     'x' => 726, 'y' => 524, 'waste_types' => ['tai_che', 'nguy_hai', 'rac_con_lai'],           'status' => 'active'],
            ['id' => 'B14', 'area_id' => 'Z14', 'area_name' => 'Thao trường',                 'x' => 668, 'y' => 603, 'waste_types' => ['tai_che', 'rac_con_lai'],                       'status' => 'active'],
            ['id' => 'B15', 'area_id' => 'Z15', 'area_name' => 'Khu thực hành Điều dưỡng',    'x' => 492, 'y' => 817, 'waste_types' => ['tai_che', 'nguy_hai', 'rac_con_lai'],           'status' => 'active'],
            // B16 (Khu thể thao): ngăn tai_che mặc định 'maintenance' khớp với 001_sample_data.sql (BIN_SB_GENERAL = maintenance)
            ['id' => 'B16', 'area_id' => 'Z16', 'area_name' => 'Khu thể thao (Sân bóng)',     'x' => 730, 'y' => 812, 'waste_types' => ['tai_che', 'huu_co', 'rac_con_lai'],             'status' => 'active', 'per_type_status' => ['tai_che' => 'maintenance']],
            ['id' => 'B17', 'area_id' => 'Z17', 'area_name' => 'KTX sinh viên 15 tầng',       'x' => 997, 'y' => 489, 'waste_types' => ['tai_che', 'huu_co', 'nguy_hai', 'rac_con_lai'], 'status' => 'active'],
            ['id' => 'B18', 'area_id' => 'Z18', 'area_name' => 'Nhà xe sinh viên (ngoài)',    'x' => 985, 'y' => 219, 'waste_types' => ['tai_che', 'rac_con_lai'],                       'status' => 'active'],
        ];

        // Đồng bộ trạng thái từ CSDL / Admin nếu quản trị viên cập nhật trạng thái thùng mẫu
        if ($repo !== null) {
            try {
                $dbBins = $repo->listBins();
                $codeStatus = [];
                foreach ($dbBins as $b) {
                    $codeStatus[$b['code']] = $b['status'];
                }
                if (isset($codeStatus['BIN_CT_OTHER'])) {
                    $catalog[8]['per_type_status']['rac_con_lai'] = $codeStatus['BIN_CT_OTHER'];
                }
                if (isset($codeStatus['BIN_CT_PLASTIC'])) {
                    $catalog[8]['per_type_status']['tai_che'] = $codeStatus['BIN_CT_PLASTIC'];
                }
                if (isset($codeStatus['BIN_CT_ORGANIC'])) {
                    $catalog[8]['per_type_status']['huu_co'] = $codeStatus['BIN_CT_ORGANIC'];
                }
                if (isset($codeStatus['BIN_SB_GENERAL'])) {
                    $catalog[15]['per_type_status']['tai_che'] = $codeStatus['BIN_SB_GENERAL'];
                }
                if (isset($codeStatus['BIN_A_RECYCLE'])) {
                    $catalog[1]['per_type_status']['tai_che'] = $codeStatus['BIN_A_RECYCLE'];
                }
                if (isset($codeStatus['BIN_A_OTHER'])) {
                    $catalog[1]['per_type_status']['rac_con_lai'] = $codeStatus['BIN_A_OTHER'];
                }
            } catch (\Throwable $ignore) {
            }
        }

        foreach ($catalog as $b) {
            $b['name'] = sprintf('Điểm thùng %s — %s', $b['id'], $b['area_name']);
            $this->bins[$b['id']] = $b;
        }
    }

    /**
     * Chuẩn hóa tọa độ đầu vào:
     * - Hỗ trợ tọa độ chuẩn hóa [0..1, 0..1] (tự nhân với 1152 x 864)
     * - Hỗ trợ tọa độ pixel [0..1152, 0..864]
     */
    public function normalizeCoordinates(float $rawX, float $rawY): array
    {
        if ($rawX >= 0.0 && $rawX <= 1.0 && $rawY >= 0.0 && $rawY <= 1.0 && ($rawX < 1.0 || $rawY < 1.0)) {
            $px = $rawX * self::MAP_WIDTH;
            $py = $rawY * self::MAP_HEIGHT;
        } else {
            $px = $rawX;
            $py = $rawY;
        }

        $px = max(0.0, min((float) self::MAP_WIDTH, $px));
        $py = max(0.0, min((float) self::MAP_HEIGHT, $py));

        return [
            'x' => round($px, 1),
            'y' => round($py, 1),
            'norm_x' => round($px / self::MAP_WIDTH, 4),
            'norm_y' => round($py / self::MAP_HEIGHT, 4),
        ];
    }

    private function euclid(float $x1, float $y1, float $x2, float $y2): float
    {
        return hypot($x2 - $x1, $y2 - $y1);
    }

    /**
     * Tìm hình chiếu vuông góc gần nhất của điểm (px, py) lên một đoạn đường trong đồ thị.
     */
    private function projectOntoGraph(float $px, float $py): array
    {
        $best = null;
        foreach ($this->edges as $edge) {
            $a = $this->nodes[$edge['from']];
            $b = $this->nodes[$edge['to']];
            $dx = $b['x'] - $a['x'];
            $dy = $b['y'] - $a['y'];
            $lenSq = $dx * $dx + $dy * $dy;
            $t = $lenSq > 0 ? (($px - $a['x']) * $dx + ($py - $a['y']) * $dy) / $lenSq : 0.0;
            $t = max(0.0, min(1.0, $t));
            $qx = $a['x'] + $t * $dx;
            $qy = $a['y'] + $t * $dy;
            $dist = $this->euclid($px, $py, $qx, $qy);

            if ($best === null || $dist < $best['dist']) {
                $best = [
                    'x' => $qx,
                    'y' => $qy,
                    'dist' => $dist,
                    'edge' => $edge,
                ];
            }
        }
        return $best;
    }

    private function getEffectiveBinStatus(array $bin, string $wasteGroup, array $overrides): string
    {
        if (isset($overrides[$bin['id']]) && in_array($overrides[$bin['id']], ['active', 'full', 'maintenance'], true)) {
            return $overrides[$bin['id']];
        }
        if (isset($bin['per_type_status'][$wasteGroup])) {
            return (string) $bin['per_type_status'][$wasteGroup];
        }
        return (string) ($bin['status'] ?? 'active');
    }

    private function getSortingInstruction(string $wasteGroup, string $binName): string
    {
        return match ($wasteGroup) {
            'tai_che' => "Đổ sạch nước/thức ăn thừa, làm gọn vật thể và bỏ vào ngăn Xanh Dương (Rác tái chế) tại {$binName}.",
            'huu_co' => "Tách bỏ túi nilon/vỏ nhựa bên ngoài và bỏ phần hữu cơ vào ngăn Xanh Lá (Rác hữu cơ) tại {$binName}.",
            'nguy_hai' => "Gói gọn an toàn (đặc biệt với mảnh vỡ/pin/bình xịt) và bỏ vào ngăn Đỏ (Rác nguy hại & y tế) tại {$binName}.",
            default => "Bỏ gọn vào ngăn Xám (Rác còn lại) tại {$binName}.",
        };
    }

    /**
     * Chạy thuật toán Dijkstra tìm đường ngắn nhất từ tọa độ (rawX, rawY) tới thùng rác khả dụng gần nhất.
     */
    public function findNearestBinRoute(
        float $rawX,
        float $rawY,
        string $wasteGroup,
        ?string $wasteLabel = null,
        array $statusOverrides = []
    ): array {
        $userPos = $this->normalizeCoordinates($rawX, $rawY);
        $ux = $userPos['x'];
        $uy = $userPos['y'];

        // Tìm phân khu gần vị trí người dùng nhất để hiển thị ngữ cảnh thân thiện
        $nearestArea = null;
        $nearestAreaDist = INF;
        foreach ($this->bins as $b) {
            $d = $this->euclid($ux, $uy, (float) $b['x'], (float) $b['y']);
            if ($d < $nearestAreaDist) {
                $nearestAreaDist = $d;
                $nearestArea = $b['area_name'] . ' (' . $b['area_id'] . ')';
            }
        }
        $userPos['nearest_area'] = $nearestArea;

        $targetGroup = ($wasteGroup === 'khong_ro') ? 'rac_con_lai' : $wasteGroup;

        // Xây dựng danh sách kề cho Dijkstra
        $nodes = $this->nodes;
        $adj = [];
        foreach ($this->edges as $e) {
            $adj[$e['from']][] = ['to' => $e['to'], 'w' => $e['length_px'], 'road' => $e['name']];
            $adj[$e['to']][] = ['to' => $e['from'], 'w' => $e['length_px'], 'road' => $e['name']];
        }

        // Gắn nút xuất phát USER -> P_START trên trục đường gần nhất
        $pStart = $this->projectOntoGraph($ux, $uy);
        $nodes['USER'] = ['id' => 'USER', 'x' => $ux, 'y' => $uy, 'name' => 'Vị trí của bạn'];
        $nodes['P_START'] = ['id' => 'P_START', 'x' => $pStart['x'], 'y' => $pStart['y'], 'name' => $pStart['edge']['name']];

        $adj['USER'][] = ['to' => 'P_START', 'w' => $pStart['dist'], 'road' => 'Lối tiếp cận ' . $pStart['edge']['name']];
        $eStart = $pStart['edge'];
        $dStartA = $this->euclid($pStart['x'], $pStart['y'], $nodes[$eStart['from']]['x'], $nodes[$eStart['from']]['y']);
        $dStartB = $this->euclid($pStart['x'], $pStart['y'], $nodes[$eStart['to']]['x'], $nodes[$eStart['to']]['y']);
        $adj['P_START'][] = ['to' => $eStart['from'], 'w' => $dStartA, 'road' => $eStart['name']];
        $adj['P_START'][] = ['to' => $eStart['to'], 'w' => $dStartB, 'road' => $eStart['name']];

        // Gắn cả 18 thùng rác vào đồ thị
        $binProjections = [];
        foreach ($this->bins as $binId => $b) {
            $bx = (float) $b['x'];
            $by = (float) $b['y'];
            $proj = $this->projectOntoGraph($bx, $by);
            $binProjections[$binId] = $proj;

            $pNode = 'P_' . $binId;
            $bNode = 'BIN_' . $binId;
            $nodes[$pNode] = ['id' => $pNode, 'x' => $proj['x'], 'y' => $proj['y'], 'name' => $proj['edge']['name']];
            $nodes[$bNode] = ['id' => $bNode, 'x' => $bx, 'y' => $by, 'name' => $b['name']];

            $eb = $proj['edge'];
            $da = $this->euclid($proj['x'], $proj['y'], $nodes[$eb['from']]['x'], $nodes[$eb['from']]['y']);
            $db = $this->euclid($proj['x'], $proj['y'], $nodes[$eb['to']]['x'], $nodes[$eb['to']]['y']);

            $adj[$eb['from']][] = ['to' => $pNode, 'w' => $da, 'road' => $eb['name']];
            $adj[$eb['to']][] = ['to' => $pNode, 'w' => $db, 'road' => $eb['name']];
            // Nếu người dùng và thùng nằm trên cùng 1 đoạn đường -> cho phép đi thẳng dọc đoạn đó
            if ($eb['id'] === $eStart['id']) {
                $sameEdgeDist = $this->euclid($pStart['x'], $pStart['y'], $proj['x'], $proj['y']);
                $adj['P_START'][] = ['to' => $pNode, 'w' => $sameEdgeDist, 'road' => $eb['name']];
            }
            $adj[$pNode][] = ['to' => $bNode, 'w' => $proj['dist'], 'road' => 'Lối vào ' . $b['area_name']];

            // Nếu người dùng đang đứng ngay trong cùng khuôn viên tòa nhà/sân đó (<= 90 px) -> đi thẳng tới thùng tại chỗ
            $directDist = $this->euclid($ux, $uy, $bx, $by);
            if ($directDist <= 90.0) {
                $adj['USER'][] = ['to' => $bNode, 'w' => $directDist, 'road' => 'Lối đi tại chỗ trong ' . $b['area_name']];
            }
        }

        // Thuật toán Dijkstra từ 'USER'
        $dist = [];
        $prev = [];
        $prevRoad = [];
        $visited = [];
        foreach ($nodes as $nid => $_) {
            $dist[$nid] = INF;
        }
        $dist['USER'] = 0.0;

        $pq = new \SplPriorityQueue();
        $pq->setExtractFlags(\SplPriorityQueue::EXTR_BOTH);
        $pq->insert('USER', 0.0);

        while (!$pq->isEmpty()) {
            $top = $pq->extract();
            $u = $top['data'];
            if (isset($visited[$u])) {
                continue;
            }
            $visited[$u] = true;

            foreach ($adj[$u] ?? [] as $edge) {
                $v = $edge['to'];
                $nd = $dist[$u] + $edge['w'];
                if ($nd < ($dist[$v] ?? INF)) {
                    $dist[$v] = $nd;
                    $prev[$v] = $u;
                    $prevRoad[$v] = $edge['road'];
                    $pq->insert($v, -$nd);
                }
            }
        }

        // Đánh giá toàn bộ 18 thùng theo khoảng cách đường đi thực tế
        $evaluatedBins = [];
        foreach ($this->bins as $binId => $b) {
            $bNode = 'BIN_' . $binId;
            $dPx = $dist[$bNode] ?? INF;
            $hasType = in_array($targetGroup, $b['waste_types'], true);
            $effStatus = $this->getEffectiveBinStatus($b, $targetGroup, $statusOverrides);
            $isEligible = $hasType && ($effStatus === 'active');

            $evaluatedBins[] = [
                'id' => $binId,
                'name' => $b['name'],
                'area_id' => $b['area_id'],
                'area_name' => $b['area_name'],
                'x' => $b['x'],
                'y' => $b['y'],
                'waste_types' => $b['waste_types'],
                'has_target_type' => $hasType,
                'effective_status' => $effStatus,
                'is_eligible' => $isEligible,
                'distance_px' => round($dPx, 1),
                'distance_m' => (int) max(5, round($dPx * self::METERS_PER_PIXEL)),
            ];
        }

        usort($evaluatedBins, fn($a, $b) => $a['distance_px'] <=> $b['distance_px']);

        $chosen = null;
        $alternatives = [];
        $skippedNearby = [];

        foreach ($evaluatedBins as $eb) {
            if ($eb['is_eligible']) {
                if ($chosen === null) {
                    $chosen = $eb;
                } elseif (count($alternatives) < 2) {
                    $alternatives[] = $eb;
                }
            } elseif ($chosen === null) {
                // Thùng này gần người dùng hơn thùng được chọn nhưng bị loại -> giải thích rõ lý do!
                if (!$eb['has_target_type']) {
                    $reason = 'không có ngăn chứa loại rác này';
                    $reasonCode = 'missing_type';
                } elseif ($eb['effective_status'] === 'full') {
                    $reason = 'đang ĐẦY';
                    $reasonCode = 'full';
                } else {
                    $reason = 'đang BẢO TRÌ';
                    $reasonCode = 'maintenance';
                }
                $skippedNearby[] = [
                    'id' => $eb['id'],
                    'area_name' => $eb['area_name'],
                    'distance_m' => $eb['distance_m'],
                    'reason_code' => $reasonCode,
                    'reason' => sprintf('%s (%s — cách ~%dm) %s', $eb['id'], $eb['area_name'], $eb['distance_m'], $reason),
                ];
            }
        }

        if ($chosen === null) {
            return [
                'ok' => true,
                'found' => false,
                'user_pos' => $userPos,
                'waste_group' => $targetGroup,
                'waste_label' => $wasteLabel,
                'message' => 'Hiện không có thùng rác nào khả dụng cho nhóm rác này trên sơ đồ.',
                'skipped_nearby' => $skippedNearby,
                'all_bins' => $evaluatedBins,
            ];
        }

        // Truy vết đường đi & sinh hướng dẫn từng chặng
        $targetNode = 'BIN_' . $chosen['id'];
        $nodeSeq = [];
        $roadSeq = [];
        $cur = $targetNode;
        while ($cur !== null) {
            $nodeSeq[] = $cur;
            if (isset($prevRoad[$cur])) {
                $roadSeq[] = $prevRoad[$cur];
            }
            $cur = $prev[$cur] ?? null;
        }
        $nodeSeq = array_reverse($nodeSeq);
        $roadSeq = array_reverse($roadSeq);

        $pathPoints = [];
        foreach ($nodeSeq as $nid) {
            $pt = [round((float) $nodes[$nid]['x'], 1), round((float) $nodes[$nid]['y'], 1)];
            if (empty($pathPoints) || $pathPoints[count($pathPoints) - 1] !== $pt) {
                $pathPoints[] = $pt;
            }
        }

        $distinctRoads = [];
        foreach ($roadSeq as $rName) {
            if (empty($distinctRoads) || end($distinctRoads) !== $rName) {
                $distinctRoads[] = $rName;
            }
        }

        $steps = [];
        $steps[] = sprintf('Xuất phát từ tọa độ (X=%s, Y=%s) gần %s.', $ux, $uy, $nearestArea);
        foreach ($distinctRoads as $rName) {
            if (str_starts_with($rName, 'Lối vào ')) {
                $steps[] = sprintf('Rẽ vào %s để tới %s.', substr($rName, strlen('Lối vào ')), $chosen['name']);
            } elseif (str_starts_with($rName, 'Lối tiếp cận ')) {
                $steps[] = sprintf('Đi ra %s.', substr($rName, strlen('Lối tiếp cận ')));
            } else {
                $steps[] = sprintf('Đi dọc theo %s.', $rName);
            }
        }

        $walkMinutes = max(1, (int) ceil($chosen['distance_m'] / 75.0));
        $chosen['instruction'] = $this->getSortingInstruction($targetGroup, $chosen['name']);
        $chosen['walk_minutes'] = $walkMinutes;

        return [
            'ok' => true,
            'found' => true,
            'user_pos' => $userPos,
            'waste_group' => $targetGroup,
            'waste_label' => $wasteLabel,
            'target_bin' => $chosen,
            'alternatives' => $alternatives,
            'skipped_nearby' => $skippedNearby,
            'path_points' => $pathPoints,
            'steps' => $steps,
            'all_bins' => $evaluatedBins,
        ];
    }
}
