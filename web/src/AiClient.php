<?php
declare(strict_types=1);

namespace App;

class AiClient
{
    private string $baseUrl;
    private int $timeoutSeconds;
    private float $confidenceThreshold;
    private bool $mockMode;

    public function __construct(array $aiConfig)
    {
        $this->baseUrl = $aiConfig['url'];
        $this->timeoutSeconds = (int) ($aiConfig['timeout_seconds'] ?? 8);
        $this->confidenceThreshold = (float) ($aiConfig['confidence_threshold'] ?? 0.60);
        $this->mockMode = (bool) ($aiConfig['mock_mode'] ?? false);
    }

    /**
     * Gửi ảnh tới dịch vụ Python AI để nhận diện.
     *
     * @return array{
     *   ok:bool,
     *   status:string,
     *   waste_group?:string,
     *   waste_label?:string,
     *   confidence?:float,
     *   needs_confirmation?:bool,
     *   error_code?:string,
     *   message?:string
     * }
     */
    public function predict(string $imageFilePath, string $mimeType): array
    {
        if ($this->mockMode) {
            return [
                'ok' => true,
                'status' => 'ok',
                'waste_group' => 'tai_che',
                'waste_label' => 'Chai nhựa (Mock AI)',
                'confidence' => 0.92,
                'needs_confirmation' => false,
            ];
        }

        $endpoint = $this->baseUrl . '/predict';
        $ch = curl_init($endpoint);
        if ($ch === false) {
            return [
                'ok' => false,
                'status' => 'error',
                'error_code' => 'AI_UNAVAILABLE',
                'message' => 'Không khởi tạo được kết nối tới dịch vụ nhận diện AI.',
            ];
        }

        $cfile = new \CURLFile($imageFilePath, $mimeType, basename($imageFilePath));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['image' => $cfile],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => min(3, $this->timeoutSeconds),
            CURLOPT_NOPROXY => '127.0.0.1,localhost',
        ]);

        $rawBody = curl_exec($ch);
        $errno = curl_errno($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno === CURLE_OPERATION_TIMEDOUT || $errno === CURLE_OPERATION_TIMEOUTED) {
            return [
                'ok' => false,
                'status' => 'timeout',
                'error_code' => 'AI_TIMEOUT',
                'message' => 'Dịch vụ nhận diện AI phản hồi quá chậm. Bạn có thể thử lại hoặc chọn loại rác thủ công.',
            ];
        }

        if ($rawBody === false || $errno !== 0 || $httpCode >= 500 || $httpCode === 0) {
            return [
                'ok' => false,
                'status' => 'error',
                'error_code' => 'AI_UNAVAILABLE',
                'message' => 'Dịch vụ nhận diện AI hiện không khả dụng. Bạn có thể thử lại hoặc chọn loại rác thủ công.',
            ];
        }

        $decoded = json_decode((string) $rawBody, true);
        if (!is_array($decoded) || empty($decoded['waste_group'])) {
            return [
                'ok' => false,
                'status' => 'error',
                'error_code' => 'AI_INVALID_RESPONSE',
                'message' => 'Phản hồi từ dịch vụ AI không hợp lệ. Vui lòng chọn loại rác thủ công.',
            ];
        }

        $confidence = isset($decoded['confidence']) ? (float) $decoded['confidence'] : 0.0;
        $needsConfirm = (bool) ($decoded['needs_confirmation'] ?? ($confidence < $this->confidenceThreshold));
        $status = $needsConfirm ? 'uncertain' : 'ok';

        return [
            'ok' => true,
            'status' => $status,
            'waste_group' => (string) $decoded['waste_group'],
            'waste_label' => (string) ($decoded['waste_label'] ?? $decoded['waste_group']),
            'confidence' => $confidence,
            'needs_confirmation' => $needsConfirm,
        ];
    }
}
