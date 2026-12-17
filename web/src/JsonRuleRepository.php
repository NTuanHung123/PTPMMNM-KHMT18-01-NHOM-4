<?php
declare(strict_types=1);

namespace App;

/**
 * Kho lưu trữ JSON cục bộ (tương thích 100% với RuleRepositoryInterface & dữ liệu mẫu 001_sample_data.sql).
 * Tự động được dùng làm fallback khi máy chưa cài hoặc chưa bật dịch vụ MySQL.
 */
class JsonRuleRepository implements RuleRepositoryInterface
{
    private string $filePath;
    private array $state;

    public function __construct(string $filePath)
    {
        $this->filePath = $filePath;
        $this->loadOrSeed();
    }

    private function loadOrSeed(): void
    {
        if (is_file($this->filePath)) {
            $raw = file_get_contents($this->filePath);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded) && isset($decoded['locations'], $decoded['bins'], $decoded['sorting_rules'])) {
                $this->state = $decoded;
                return;
            }
        }

        $now = date('Y-m-d H:i:s');
        $this->state = [
            'waste_groups' => [
                ['code' => 'tai_che', 'name' => 'Rác tái chế', 'description' => 'Chai nhựa, lon kim loại, giấy sạch, thủy tinh', 'sort_order' => 1],
                ['code' => 'huu_co', 'name' => 'Rác hữu cơ', 'description' => 'Thức ăn thừa, vỏ trái cây, bã trà/cà phê', 'sort_order' => 2],
                ['code' => 'nguy_hai', 'name' => 'Rác nguy hại', 'description' => 'Pin, bình xịt, bóng đèn, rác điện tử nhỏ', 'sort_order' => 3],
                ['code' => 'rac_con_lai', 'name' => 'Rác còn lại', 'description' => 'Túi nilon bẩn, hộp xốp, giấy ăn đã dùng', 'sort_order' => 4],
                ['code' => 'khong_ro', 'name' => 'Không rõ', 'description' => 'Người dùng hoặc AI chưa xác định chắc chắn loại vật', 'sort_order' => 5],
            ],
            'locations' => [
                ['id' => 1, 'code' => 'TOA_A', 'name' => 'Tòa nhà A - Sảnh chính', 'description' => 'Khu vực sảnh tầng 1 giảng đường A', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['id' => 2, 'code' => 'CAN_TIN', 'name' => 'Căng tin Đại Nam', 'description' => 'Khu vực ăn uống sinh viên', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['id' => 3, 'code' => 'SAN_BONG', 'name' => 'Khu vực Sân thể thao', 'description' => 'Khu vực ngoài trời gần sân bóng', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ],
            'bins' => [
                ['id' => 1, 'code' => 'BIN_A_RECYCLE', 'name' => 'Thùng Xanh Dương - Tái chế (Sảnh A)', 'location_id' => 1, 'status' => 'active', 'note' => 'Đặt cạnh cầu thang bộ tầng 1', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 2, 'code' => 'BIN_A_ORGANIC', 'name' => 'Thùng Xanh Lá - Hữu cơ (Sảnh A)', 'location_id' => 1, 'status' => 'active', 'note' => 'Đặt cạnh khu nước uống', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 3, 'code' => 'BIN_A_OTHER', 'name' => 'Thùng Xám - Rác còn lại (Sảnh A)', 'location_id' => 1, 'status' => 'active', 'note' => 'Đặt cạnh cửa ra vào', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 4, 'code' => 'BIN_CT_PLASTIC', 'name' => 'Thùng Vàng - Thu gom Nhựa & Lon (Căng tin)', 'location_id' => 2, 'status' => 'active', 'note' => 'Khu vực phân loại riêng cho chai nhựa và lon nước', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 5, 'code' => 'BIN_CT_ORGANIC', 'name' => 'Thùng Xanh Lá - Thức ăn thừa (Căng tin)', 'location_id' => 2, 'status' => 'active', 'note' => 'Đặt cạnh quầy thu khay', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 6, 'code' => 'BIN_CT_OTHER', 'name' => 'Thùng Xám - Rác còn lại (Căng tin)', 'location_id' => 2, 'status' => 'full', 'note' => 'Thùng đang đầy, chờ thu gom', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 7, 'code' => 'BIN_SB_GENERAL', 'name' => 'Thùng Đôi Ngoài Trời - Tái chế (Sân bóng)', 'location_id' => 3, 'status' => 'maintenance', 'note' => 'Đang bảo trì nắp thùng', 'created_at' => $now, 'updated_at' => $now],
            ],
            'sorting_rules' => [
                ['id' => 1, 'location_id' => 1, 'waste_group_code' => 'tai_che', 'bin_id' => 1, 'instruction' => 'Đổ hết nước thừa, tháo nắp và bỏ chai nhựa/lon/giấy sạch vào Thùng Xanh Dương - Tái chế (Sảnh A).', 'notes' => 'Quy ước chuẩn tại giảng đường A', 'updated_at' => $now],
                ['id' => 2, 'location_id' => 1, 'waste_group_code' => 'huu_co', 'bin_id' => 2, 'instruction' => 'Bỏ vỏ trái cây, thực phẩm thừa vào Thùng Xanh Lá - Hữu cơ (Sảnh A).', 'notes' => 'Không bỏ kèm túi nilon', 'updated_at' => $now],
                ['id' => 3, 'location_id' => 1, 'waste_group_code' => 'rac_con_lai', 'bin_id' => 3, 'instruction' => 'Bỏ túi nilon bẩn, hộp xốp và giấy ăn đã dùng vào Thùng Xám - Rác còn lại (Sảnh A).', 'notes' => null, 'updated_at' => $now],
                ['id' => 4, 'location_id' => 2, 'waste_group_code' => 'tai_che', 'bin_id' => 4, 'instruction' => 'Rửa sơ hoặc đổ hết nước ngọt, bỏ chai nhựa và lon vào Thùng Vàng - Thu gom Nhựa & Lon (Căng tin).', 'notes' => 'Căng tin tách riêng thùng vàng cho nhựa & lon', 'updated_at' => $now],
                ['id' => 5, 'location_id' => 2, 'waste_group_code' => 'huu_co', 'bin_id' => 5, 'instruction' => 'Gạt bỏ thức ăn thừa vào Thùng Xanh Lá - Thức ăn thừa (Căng tin) trước khi trả khay.', 'notes' => null, 'updated_at' => $now],
                ['id' => 6, 'location_id' => 2, 'waste_group_code' => 'rac_con_lai', 'bin_id' => 6, 'instruction' => 'Bỏ giấy ăn, ống hút, túi bẩn vào Thùng Xám (Căng tin).', 'notes' => 'Thùng này hiện đang đầy trong dữ liệu mẫu để test cảnh báo', 'updated_at' => $now],
                ['id' => 7, 'location_id' => 3, 'waste_group_code' => 'tai_che', 'bin_id' => 7, 'instruction' => 'Bỏ chai nước thể thao vào Thùng Đôi Ngoài Trời - Tái chế (Sân bóng).', 'notes' => 'Thùng mẫu đang ở trạng thái maintenance', 'updated_at' => $now],
            ],
            'recognition_requests' => [],
            'feedbacks' => [
                ['id' => 1, 'request_uuid' => 'req_sample_001', 'location_id' => 2, 'waste_group_code' => 'rac_con_lai', 'message' => 'Thùng Xám ở căng tin đã đầy từ trưa nay.', 'status' => 'new', 'created_at' => $now],
            ],
        ];

        $this->persist();
    }

    private function persist(): void
    {
        $dir = dirname($this->filePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        file_put_contents(
            $this->filePath,
            json_encode($this->state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }

    private function nextId(string $collection): int
    {
        $max = 0;
        foreach ($this->state[$collection] as $row) {
            if ((int) ($row['id'] ?? 0) > $max) {
                $max = (int) $row['id'];
            }
        }
        return $max + 1;
    }

    public function getAllLocations(): array
    {
        $out = [];
        foreach ($this->state['locations'] as $loc) {
            if ((int) ($loc['is_active'] ?? 1) === 1) {
                $out[] = [
                    'id' => (int) $loc['id'],
                    'code' => $loc['code'],
                    'name' => $loc['name'],
                    'description' => $loc['description'],
                    'is_active' => 1,
                ];
            }
        }
        usort($out, fn($a, $b) => $a['id'] <=> $b['id']);
        return $out;
    }

    public function findLocationById(int $locationId): ?array
    {
        foreach ($this->state['locations'] as $loc) {
            if ((int) $loc['id'] === $locationId) {
                return $loc;
            }
        }
        return null;
    }

    public function getAllWasteGroups(): array
    {
        $groups = $this->state['waste_groups'];
        usort($groups, fn($a, $b) => ((int) $a['sort_order']) <=> ((int) $b['sort_order']));
        return $groups;
    }

    private function findBinById(int $binId): ?array
    {
        foreach ($this->state['bins'] as $bin) {
            if ((int) $bin['id'] === $binId) {
                return $bin;
            }
        }
        return null;
    }

    public function findRule(int $locationId, string $wasteGroupCode): ?array
    {
        foreach ($this->state['sorting_rules'] as $r) {
            if ((int) $r['location_id'] === $locationId && $r['waste_group_code'] === $wasteGroupCode) {
                $bin = $this->findBinById((int) $r['bin_id']);
                if ($bin === null) {
                    return null;
                }
                return [
                    'rule_id' => (int) $r['id'],
                    'location_id' => (int) $r['location_id'],
                    'waste_group_code' => $r['waste_group_code'],
                    'instruction' => $r['instruction'],
                    'notes' => $r['notes'],
                    'updated_at' => $r['updated_at'],
                    'bin_id' => (int) $bin['id'],
                    'bin_code' => $bin['code'],
                    'bin_name' => $bin['name'],
                    'bin_status' => $bin['status'],
                    'bin_note' => $bin['note'],
                ];
            }
        }
        return null;
    }

    public function findRecognitionRequest(string $requestUuid): ?array
    {
        foreach ($this->state['recognition_requests'] as $req) {
            if ($req['request_uuid'] === $requestUuid) {
                return $req;
            }
        }
        return null;
    }

    public function saveRecognitionRequest(array $data): void
    {
        $now = date('Y-m-d H:i:s');
        $this->state['recognition_requests'][] = [
            'id' => $this->nextId('recognition_requests'),
            'request_uuid' => $data['request_uuid'],
            'location_id' => (int) $data['location_id'],
            'image_path' => $data['image_path'],
            'image_source' => $data['image_source'],
            'ai_status' => $data['ai_status'] ?? 'pending',
            'ai_waste_group' => $data['ai_waste_group'] ?? null,
            'ai_waste_label' => $data['ai_waste_label'] ?? null,
            'ai_confidence' => $data['ai_confidence'] ?? null,
            'confirmed_waste_group' => null,
            'confirmed_waste_label' => null,
            'confirmed_location_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $this->persist();
    }

    public function updateRecognitionResult(string $requestUuid, array $data): void
    {
        foreach ($this->state['recognition_requests'] as &$req) {
            if ($req['request_uuid'] === $requestUuid) {
                $req['ai_status'] = $data['ai_status'];
                $req['ai_waste_group'] = $data['ai_waste_group'] ?? null;
                $req['ai_waste_label'] = $data['ai_waste_label'] ?? null;
                $req['ai_confidence'] = $data['ai_confidence'] ?? null;
                $req['updated_at'] = date('Y-m-d H:i:s');
                break;
            }
        }
        unset($req);
        $this->persist();
    }

    public function updateConfirmedSelection(string $requestUuid, int $locationId, string $wasteGroupCode, ?string $wasteLabel): void
    {
        foreach ($this->state['recognition_requests'] as &$req) {
            if ($req['request_uuid'] === $requestUuid) {
                $req['confirmed_location_id'] = $locationId;
                $req['confirmed_waste_group'] = $wasteGroupCode;
                $req['confirmed_waste_label'] = $wasteLabel;
                $req['updated_at'] = date('Y-m-d H:i:s');
                break;
            }
        }
        unset($req);
        $this->persist();
    }

    public function createFeedback(?string $requestUuid, int $locationId, string $wasteGroupCode, string $message): int
    {
        $id = $this->nextId('feedbacks');
        $this->state['feedbacks'][] = [
            'id' => $id,
            'request_uuid' => $requestUuid,
            'location_id' => $locationId,
            'waste_group_code' => $wasteGroupCode,
            'message' => $message,
            'status' => 'new',
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $this->persist();
        return $id;
    }

    public function listFeedbacks(): array
    {
        $wgMap = array_column($this->state['waste_groups'], 'name', 'code');
        $out = [];
        foreach ($this->state['feedbacks'] as $fb) {
            $loc = $this->findLocationById((int) $fb['location_id']);
            if ($loc === null) {
                continue;
            }
            $out[] = [
                'id' => (int) $fb['id'],
                'request_uuid' => $fb['request_uuid'],
                'location_id' => (int) $fb['location_id'],
                'location_name' => $loc['name'],
                'waste_group_code' => $fb['waste_group_code'],
                'waste_group_name' => $wgMap[$fb['waste_group_code']] ?? $fb['waste_group_code'],
                'message' => $fb['message'],
                'status' => $fb['status'],
                'created_at' => $fb['created_at'],
            ];
        }
        usort($out, fn($a, $b) => $b['id'] <=> $a['id']);
        return $out;
    }

    public function updateFeedbackStatus(int $feedbackId, string $status): void
    {
        foreach ($this->state['feedbacks'] as &$fb) {
            if ((int) $fb['id'] === $feedbackId) {
                $fb['status'] = $status;
                break;
            }
        }
        unset($fb);
        $this->persist();
    }

    public function upsertLocation(string $code, string $name, ?string $description): int
    {
        $now = date('Y-m-d H:i:s');
        foreach ($this->state['locations'] as &$loc) {
            if ($loc['code'] === $code) {
                $loc['name'] = $name;
                $loc['description'] = $description;
                $loc['is_active'] = 1;
                $loc['updated_at'] = $now;
                $id = (int) $loc['id'];
                unset($loc);
                $this->persist();
                return $id;
            }
        }
        unset($loc);

        $id = $this->nextId('locations');
        $this->state['locations'][] = [
            'id' => $id,
            'code' => $code,
            'name' => $name,
            'description' => $description,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $this->persist();
        return $id;
    }

    public function listBins(?int $locationId = null): array
    {
        $out = [];
        foreach ($this->state['bins'] as $bin) {
            if ($locationId !== null && (int) $bin['location_id'] !== $locationId) {
                continue;
            }
            $loc = $this->findLocationById((int) $bin['location_id']);
            if ($loc === null) {
                continue;
            }
            $row = $bin;
            $row['location_name'] = $loc['name'];
            $out[] = $row;
        }
        usort($out, fn($a, $b) => ($a['location_id'] <=> $b['location_id']) ?: ($a['id'] <=> $b['id']));
        return $out;
    }

    public function upsertBin(string $code, string $name, int $locationId, string $status, ?string $note): int
    {
        $now = date('Y-m-d H:i:s');
        foreach ($this->state['bins'] as &$bin) {
            if ($bin['code'] === $code) {
                $bin['name'] = $name;
                $bin['location_id'] = $locationId;
                $bin['status'] = $status;
                $bin['note'] = $note;
                $bin['updated_at'] = $now;
                $id = (int) $bin['id'];
                unset($bin);
                $this->persist();
                return $id;
            }
        }
        unset($bin);

        $id = $this->nextId('bins');
        $this->state['bins'][] = [
            'id' => $id,
            'code' => $code,
            'name' => $name,
            'location_id' => $locationId,
            'status' => $status,
            'note' => $note,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $this->persist();
        return $id;
    }

    public function listRules(?int $locationId = null): array
    {
        $wgMap = [];
        foreach ($this->state['waste_groups'] as $wg) {
            $wgMap[$wg['code']] = $wg;
        }
        $out = [];
        foreach ($this->state['sorting_rules'] as $r) {
            if ($locationId !== null && (int) $r['location_id'] !== $locationId) {
                continue;
            }
            $loc = $this->findLocationById((int) $r['location_id']);
            $bin = $this->findBinById((int) $r['bin_id']);
            $wg = $wgMap[$r['waste_group_code']] ?? null;
            if ($loc === null || $bin === null || $wg === null) {
                continue;
            }
            $out[] = [
                'id' => (int) $r['id'],
                'location_id' => (int) $r['location_id'],
                'location_name' => $loc['name'],
                'waste_group_code' => $r['waste_group_code'],
                'waste_group_name' => $wg['name'],
                'sort_order' => (int) $wg['sort_order'],
                'bin_id' => (int) $bin['id'],
                'bin_code' => $bin['code'],
                'bin_name' => $bin['name'],
                'bin_status' => $bin['status'],
                'instruction' => $r['instruction'],
                'notes' => $r['notes'],
                'updated_at' => $r['updated_at'],
            ];
        }
        usort($out, fn($a, $b) => ($a['location_id'] <=> $b['location_id']) ?: ($a['sort_order'] <=> $b['sort_order']));
        return $out;
    }

    public function upsertRule(int $locationId, string $wasteGroupCode, int $binId, string $instruction, ?string $notes): void
    {
        $now = date('Y-m-d H:i:s');
        foreach ($this->state['sorting_rules'] as &$r) {
            if ((int) $r['location_id'] === $locationId && $r['waste_group_code'] === $wasteGroupCode) {
                $r['bin_id'] = $binId;
                $r['instruction'] = $instruction;
                $r['notes'] = $notes;
                $r['updated_at'] = $now;
                unset($r);
                $this->persist();
                return;
            }
        }
        unset($r);

        $this->state['sorting_rules'][] = [
            'id' => $this->nextId('sorting_rules'),
            'location_id' => $locationId,
            'waste_group_code' => $wasteGroupCode,
            'bin_id' => $binId,
            'instruction' => $instruction,
            'notes' => $notes,
            'updated_at' => $now,
        ];
        $this->persist();
    }

    public function deleteRule(int $ruleId): void
    {
        $this->state['sorting_rules'] = array_values(array_filter(
            $this->state['sorting_rules'],
            fn($r) => (int) $r['id'] !== $ruleId
        ));
        $this->persist();
    }
}
