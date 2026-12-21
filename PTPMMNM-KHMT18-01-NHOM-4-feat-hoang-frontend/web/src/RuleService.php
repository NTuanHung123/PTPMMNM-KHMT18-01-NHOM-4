<?php
declare(strict_types=1);

namespace App;

class RuleService
{
    private RuleRepositoryInterface $repo;
    private array $config;

    public function __construct(RuleRepositoryInterface $repo, array $config)
    {
        $this->repo = $repo;
        $this->config = $config;
    }

    /**
     * Xử lý nhận diện ảnh: đảm bảo idempotency khi retry với cùng request_id,
     * giữ nguyên dữ liệu đã lưu và không tạo bản ghi trùng.
     */
    public function handleRecognition(
        string $requestUuid,
        int $locationId,
        string $imageRelativePath,
        string $imageAbsolutePath,
        string $mimeType,
        string $imageSource,
        AiClient $aiClient
    ): array {
        $location = $this->repo->findLocationById($locationId);
        if ($location === null) {
            return [
                'ok' => false,
                'http_status' => 404,
                'error' => [
                    'code' => 'LOCATION_NOT_FOUND',
                    'message' => 'Địa điểm đã chọn không tồn tại.',
                    'field' => 'location_id',
                ],
            ];
        }

        $existing = $this->repo->findRecognitionRequest($requestUuid);
        if ($existing === null) {
            $this->repo->saveRecognitionRequest([
                'request_uuid' => $requestUuid,
                'location_id' => $locationId,
                'image_path' => $imageRelativePath,
                'image_source' => $imageSource,
                'ai_status' => 'pending',
            ]);
            $storedImagePath = $imageRelativePath;
        } else {
            // Retry với cùng request_id: giữ dữ liệu ảnh đã lưu, không tạo bản ghi trùng
            $storedImagePath = (string) $existing['image_path'];
        }

        $aiResult = $aiClient->predict($imageAbsolutePath, $mimeType);

        if (!$aiResult['ok']) {
            $this->repo->updateRecognitionResult($requestUuid, [
                'ai_status' => $aiResult['status'],
                'ai_waste_group' => null,
                'ai_waste_label' => null,
                'ai_confidence' => null,
            ]);

            $httpStatus = ($aiResult['status'] === 'timeout') ? 504 : 503;
            return [
                'ok' => false,
                'http_status' => $httpStatus,
                'error' => [
                    'code' => $aiResult['error_code'],
                    'message' => $aiResult['message'],
                    'request_id' => $requestUuid,
                ],
            ];
        }

        $wasteGroup = (string) $aiResult['waste_group'];
        if (!array_key_exists($wasteGroup, $this->config['waste_groups'])) {
            $wasteGroup = 'khong_ro';
        }

        $this->repo->updateRecognitionResult($requestUuid, [
            'ai_status' => $aiResult['status'],
            'ai_waste_group' => $wasteGroup,
            'ai_waste_label' => $aiResult['waste_label'],
            'ai_confidence' => $aiResult['confidence'],
        ]);

        return [
            'ok' => true,
            'http_status' => 200,
            'data' => [
                'request_id' => $requestUuid,
                'location' => [
                    'id' => (int) $location['id'],
                    'code' => $location['code'],
                    'name' => $location['name'],
                ],
                'image_path' => $storedImagePath,
                'image_source' => $imageSource,
                'ai' => [
                    'status' => $aiResult['status'],
                    'waste_group' => $wasteGroup,
                    'waste_group_name' => $this->config['waste_groups'][$wasteGroup] ?? $wasteGroup,
                    'waste_label' => $aiResult['waste_label'],
                    'confidence' => $aiResult['confidence'],
                    'needs_confirmation' => (bool) $aiResult['needs_confirmation'],
                ],
            ],
        ];
    }

    /**
     * Tra quy tắc phân loại tại chỗ theo (location_id, waste_group).
     */
    public function resolveRule(
        int $locationId,
        string $wasteGroupCode,
        ?string $wasteLabel = null,
        ?string $requestUuid = null
    ): array {
        $location = $this->repo->findLocationById($locationId);
        if ($location === null) {
            return [
                'ok' => false,
                'http_status' => 404,
                'error' => [
                    'code' => 'LOCATION_NOT_FOUND',
                    'message' => 'Địa điểm đã chọn không tồn tại.',
                    'field' => 'location_id',
                ],
            ];
        }

        if (!array_key_exists($wasteGroupCode, $this->config['waste_groups'])) {
            return [
                'ok' => false,
                'http_status' => 400,
                'error' => [
                    'code' => 'INVALID_WASTE_GROUP',
                    'message' => 'Mã nhóm rác không hợp lệ.',
                    'field' => 'waste_group',
                ],
            ];
        }

        if ($requestUuid !== null && $requestUuid !== '') {
            $existing = $this->repo->findRecognitionRequest($requestUuid);
            if ($existing !== null) {
                $this->repo->updateConfirmedSelection($requestUuid, $locationId, $wasteGroupCode, $wasteLabel);
            }
        }

        $groupName = $this->config['waste_groups'][$wasteGroupCode];

        if ($wasteGroupCode === 'khong_ro') {
            return [
                'ok' => true,
                'http_status' => 200,
                'data' => [
                    'location' => [
                        'id' => (int) $location['id'],
                        'code' => $location['code'],
                        'name' => $location['name'],
                    ],
                    'waste_group' => ['code' => $wasteGroupCode, 'name' => $groupName],
                    'waste_label' => $wasteLabel ?? $groupName,
                    'has_rule' => false,
                    'bin' => null,
                    'instruction' => null,
                    'notes' => null,
                    'message' => 'Chưa rõ loại vật. Vui lòng chọn lại nhóm rác phù hợp hoặc liên hệ người phụ trách tại điểm thu gom.',
                    'routing' => null,
                ],
            ];
        }

        $rule = $this->repo->findRule($locationId, $wasteGroupCode);
        if ($rule === null) {
            return [
                'ok' => true,
                'http_status' => 200,
                'data' => [
                    'location' => [
                        'id' => (int) $location['id'],
                        'code' => $location['code'],
                        'name' => $location['name'],
                    ],
                    'waste_group' => ['code' => $wasteGroupCode, 'name' => $groupName],
                    'waste_label' => $wasteLabel ?? $groupName,
                    'has_rule' => false,
                    'bin' => null,
                    'instruction' => null,
                    'notes' => null,
                    'message' => sprintf('Loại "%s" hiện chưa có hướng dẫn phân loại tại "%s".', $groupName, $location['name']),
                    'routing' => null,
                ],
            ];
        }

        $binStatus = (string) $rule['bin_status'];
        $statusLabel = $this->config['bin_statuses'][$binStatus] ?? $binStatus;
        $warningMessage = null;
        if ($binStatus === 'full') {
            $warningMessage = sprintf('Lưu ý: %s tại %s hiện đang ĐẦY. Vui lòng tìm thùng thay thế gần nhất.', $rule['bin_name'], $location['name']);
        } elseif ($binStatus === 'maintenance') {
            $warningMessage = sprintf('Lưu ý: %s tại %s hiện đang BẢO TRÌ. Vui lòng tìm thùng thay thế gần nhất.', $rule['bin_name'], $location['name']);
        }

        return [
            'ok' => true,
            'http_status' => 200,
            'data' => [
                'location' => [
                    'id' => (int) $location['id'],
                    'code' => $location['code'],
                    'name' => $location['name'],
                ],
                'waste_group' => ['code' => $wasteGroupCode, 'name' => $groupName],
                'waste_label' => $wasteLabel ?? $groupName,
                'has_rule' => true,
                'bin' => [
                    'id' => (int) $rule['bin_id'],
                    'code' => $rule['bin_code'],
                    'name' => $rule['bin_name'],
                    'status' => $binStatus,
                    'status_label' => $statusLabel,
                ],
                'instruction' => $rule['instruction'],
                'notes' => $rule['notes'],
                'message' => $warningMessage,
                'routing' => null,
            ],
        ];
    }

    /**
     * Liệt kê các nhóm rác chưa có quy tắc tại một địa điểm (hỗ trợ cảnh báo trên trang Admin).
     */
    public function getMissingWasteGroupsForLocation(int $locationId): array
    {
        $rules = $this->repo->listRules($locationId);
        $configured = array_column($rules, 'waste_group_code');
        $missing = [];
        foreach ($this->config['waste_groups'] as $code => $name) {
            if ($code === 'khong_ro') {
                continue;
            }
            if (!in_array($code, $configured, true)) {
                $missing[] = ['code' => $code, 'name' => $name];
            }
        }
        return $missing;
    }
}
