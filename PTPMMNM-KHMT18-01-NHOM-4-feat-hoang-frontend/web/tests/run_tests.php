<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Validator.php';
require_once __DIR__ . '/../src/AiClient.php';
require_once __DIR__ . '/../src/RuleRepositoryInterface.php';
require_once __DIR__ . '/../src/RuleService.php';

use App\AiClient;
use App\RuleRepositoryInterface;
use App\RuleService;
use App\Validator;

$config = require __DIR__ . '/../config/config.php';

class InMemoryRuleRepository implements RuleRepositoryInterface
{
    public array $locations = [
        1 => ['id' => 1, 'code' => 'TOA_A', 'name' => 'Tòa nhà A - Sảnh chính', 'description' => 'Sảnh A', 'is_active' => 1],
        2 => ['id' => 2, 'code' => 'CAN_TIN', 'name' => 'Căng tin Đại Nam', 'description' => 'Căng tin', 'is_active' => 1],
        3 => ['id' => 3, 'code' => 'SAN_BONG', 'name' => 'Khu vực Sân thể thao', 'description' => 'Sân bóng', 'is_active' => 1],
    ];
    public array $bins = [
        1 => ['id' => 1, 'code' => 'BIN_A_RECYCLE', 'name' => 'Thùng Xanh Dương - Tái chế (Sảnh A)', 'location_id' => 1, 'status' => 'active', 'note' => null],
        4 => ['id' => 4, 'code' => 'BIN_CT_PLASTIC', 'name' => 'Thùng Vàng - Thu gom Nhựa & Lon (Căng tin)', 'location_id' => 2, 'status' => 'active', 'note' => null],
        6 => ['id' => 6, 'code' => 'BIN_CT_OTHER', 'name' => 'Thùng Xám - Rác còn lại (Căng tin)', 'location_id' => 2, 'status' => 'full', 'note' => null],
        7 => ['id' => 7, 'code' => 'BIN_SB_GENERAL', 'name' => 'Thùng Đôi Ngoài Trời - Tái chế (Sân bóng)', 'location_id' => 3, 'status' => 'maintenance', 'note' => null],
    ];
    public array $rules = [
        ['id' => 1, 'location_id' => 1, 'waste_group_code' => 'tai_che', 'bin_id' => 1, 'instruction' => 'Bỏ chai nhựa vào Thùng Xanh Dương Sảnh A.', 'notes' => 'Quy ước A'],
        ['id' => 2, 'location_id' => 2, 'waste_group_code' => 'tai_che', 'bin_id' => 4, 'instruction' => 'Bỏ chai nhựa vào Thùng Vàng Căng tin.', 'notes' => 'Quy ước Căng tin'],
        ['id' => 3, 'location_id' => 2, 'waste_group_code' => 'rac_con_lai', 'bin_id' => 6, 'instruction' => 'Bỏ giấy bẩn vào Thùng Xám Căng tin.', 'notes' => null],
        ['id' => 4, 'location_id' => 3, 'waste_group_code' => 'tai_che', 'bin_id' => 7, 'instruction' => 'Bỏ chai nước vào Thùng Đôi Sân bóng.', 'notes' => null],
    ];
    public array $requests = [];
    public array $feedbacks = [];

    public function getAllLocations(): array { return array_values($this->locations); }
    public function findLocationById(int $locationId): ?array { return $this->locations[$locationId] ?? null; }
    public function getAllWasteGroups(): array { return []; }

    public function findRule(int $locationId, string $wasteGroupCode): ?array
    {
        foreach ($this->rules as $r) {
            if ($r['location_id'] === $locationId && $r['waste_group_code'] === $wasteGroupCode) {
                $b = $this->bins[$r['bin_id']];
                return [
                    'rule_id' => $r['id'],
                    'location_id' => $r['location_id'],
                    'waste_group_code' => $r['waste_group_code'],
                    'instruction' => $r['instruction'],
                    'notes' => $r['notes'],
                    'updated_at' => '2026-12-18 00:00:00',
                    'bin_id' => $b['id'],
                    'bin_code' => $b['code'],
                    'bin_name' => $b['name'],
                    'bin_status' => $b['status'],
                    'bin_note' => $b['note'],
                ];
            }
        }
        return null;
    }

    public function findRecognitionRequest(string $requestUuid): ?array { return $this->requests[$requestUuid] ?? null; }
    public function saveRecognitionRequest(array $data): void { $this->requests[$data['request_uuid']] = $data; }
    public function updateRecognitionResult(string $requestUuid, array $data): void
    {
        $this->requests[$requestUuid] = array_merge($this->requests[$requestUuid], $data);
    }
    public function updateConfirmedSelection(string $requestUuid, int $locationId, string $wasteGroupCode, ?string $wasteLabel): void
    {
        $this->requests[$requestUuid]['confirmed_location_id'] = $locationId;
        $this->requests[$requestUuid]['confirmed_waste_group'] = $wasteGroupCode;
        $this->requests[$requestUuid]['confirmed_waste_label'] = $wasteLabel;
    }
    public function createFeedback(?string $requestUuid, int $locationId, string $wasteGroupCode, string $message): int
    {
        $id = count($this->feedbacks) + 1;
        $this->feedbacks[$id] = compact('id', 'requestUuid', 'locationId', 'wasteGroupCode', 'message');
        return $id;
    }
    public function listFeedbacks(): array { return array_values($this->feedbacks); }
    public function updateFeedbackStatus(int $feedbackId, string $status): void {}
    public function upsertLocation(string $code, string $name, ?string $description): int { return 1; }
    public function listBins(?int $locationId = null): array { return array_values($this->bins); }
    public function upsertBin(string $code, string $name, int $locationId, string $status, ?string $note): int { return 1; }
    public function listRules(?int $locationId = null): array
    {
        return array_values(array_filter($this->rules, fn($r) => $locationId === null || $r['location_id'] === $locationId));
    }
    public function upsertRule(int $locationId, string $wasteGroupCode, int $binId, string $instruction, ?string $notes): void {}
    public function deleteRule(int $ruleId): void {}
}

class StubAiClient extends AiClient
{
    public array $nextResponse;
    public function __construct(array $aiConfig, array $nextResponse)
    {
        parent::__construct($aiConfig);
        $this->nextResponse = $nextResponse;
    }
    public function predict(string $imageFilePath, string $mimeType): array
    {
        return $this->nextResponse;
    }
}

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] $label\n";
    } else {
        $failed++;
        echo "[FAIL] $label\n";
    }
}

// 1. Validator tests
$locMissing = Validator::validateLocationId('');
assertTrue(!$locMissing['ok'] && $locMissing['error']['field'] === 'location_id', 'Validator bắt lỗi thiếu location_id');

$wgInvalid = Validator::validateWasteGroup('nhua_abc', $config['waste_groups']);
assertTrue(!$wgInvalid['ok'] && $wgInvalid['error']['code'] === 'INVALID_WASTE_GROUP', 'Validator bắt lỗi sai mã nhóm rác');

$tmpTxt = tempnam(sys_get_temp_dir(), 'fake_img_');
file_put_contents($tmpTxt, 'not an image');
$fakeImg = Validator::validateImageFile([
    'error' => UPLOAD_ERR_OK,
    'size' => 12,
    'tmp_name' => $tmpTxt,
    'name' => 'fake.jpg',
], $config['upload']);
unlink($tmpTxt);
assertTrue(!$fakeImg['ok'] && $fakeImg['error']['code'] === 'INVALID_FILE_TYPE', 'Validator chặn tệp giả mạo ảnh theo MIME thực tế');

// 2. Ca demo bảo vệ: cùng 1 chai nhựa ở 2 địa điểm ra 2 thùng khác nhau
$repo = new InMemoryRuleRepository();
$service = new RuleService($repo, $config);

$resA = $service->resolveRule(1, 'tai_che', 'Chai nhựa');
$resB = $service->resolveRule(2, 'tai_che', 'Chai nhựa');
assertTrue(
    $resA['ok'] && $resB['ok']
    && $resA['data']['bin']['code'] === 'BIN_A_RECYCLE'
    && $resB['data']['bin']['code'] === 'BIN_CT_PLASTIC',
    'Ca demo: cùng chai nhựa tại Tòa A và Căng tin trả về 2 thùng khác nhau'
);

// 3. Ca chưa có quy tắc
$resMissingRule = $service->resolveRule(1, 'nguy_hai', 'Pin cũ');
assertTrue($resMissingRule['ok'] && $resMissingRule['data']['has_rule'] === false, 'Báo rõ khi loại vật chưa có hướng dẫn tại địa điểm');

// 4. Ca thùng full / maintenance
$resFull = $service->resolveRule(2, 'rac_con_lai', 'Giấy ăn bẩn');
assertTrue($resFull['data']['bin']['status'] === 'full' && !empty($resFull['data']['message']), 'Cảnh báo khi thùng đang ở trạng thái full');

$resMaint = $service->resolveRule(3, 'tai_che', 'Chai nước');
assertTrue($resMaint['data']['bin']['status'] === 'maintenance' && !empty($resMaint['data']['message']), 'Cảnh báo khi thùng đang bảo trì');

// 5. Ca AI timeout & Retry không tạo bản ghi trùng
$timeoutAi = new StubAiClient($config['ai'], [
    'ok' => false,
    'status' => 'timeout',
    'error_code' => 'AI_TIMEOUT',
    'message' => 'Timeout',
]);
$rec1 = $service->handleRecognition('req_retry_001', 1, 'uploads/a.jpg', '/tmp/a.jpg', 'image/jpeg', 'upload', $timeoutAi);
assertTrue(!$rec1['ok'] && $rec1['http_status'] === 504 && $rec1['error']['request_id'] === 'req_retry_001', 'AI timeout trả HTTP 504 và giữ request_id');

$okAi = new StubAiClient($config['ai'], [
    'ok' => true,
    'status' => 'ok',
    'waste_group' => 'tai_che',
    'waste_label' => 'Chai nhựa',
    'confidence' => 0.95,
    'needs_confirmation' => false,
]);
$rec2 = $service->handleRecognition('req_retry_001', 1, 'uploads/b.jpg', '/tmp/b.jpg', 'image/jpeg', 'upload', $okAi);
assertTrue(
    $rec2['ok']
    && count($repo->requests) === 1
    && $rec2['data']['image_path'] === 'uploads/a.jpg',
    'Retry với cùng request_id không tạo bản ghi trùng và giữ nguyên ảnh đã lưu'
);

// 6. Kiểm tra cảnh báo thiếu quy tắc cho Admin
$missingA = $service->getMissingWasteGroupsForLocation(1);
assertTrue(count($missingA) === 3, 'Admin liệt kê đúng các nhóm rác chưa có quy tắc tại Tòa A');

echo "\nTổng kết: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
