<?php
/** Gọi dịch vụ AI Python (POST /detect). */
class AiClient
{
    private string $baseUrl;
    private int $timeout;

    public function __construct(string $baseUrl, int $timeout = 60)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;
    }

    /** @throws RuntimeException mã lỗi là mã HTTP trả về cho người dùng */
    public function detect(string $path, string $mime, float $threshold = 0.4, ?float $confidence = null): array
    {
        $ch = curl_init($this->baseUrl . '/detect?threshold=' . $threshold . ($confidence !== null ? '&confidence=' . $confidence : ''));
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => ['file' => new CURLFile($path, $mime, 'upload')],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $this->timeout,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            throw new RuntimeException("Không kết nối được dịch vụ AI: $err", 502);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $data = json_decode($body, true);
        if ($status >= 400 || !is_array($data)) {
            $msg = is_array($data) && isset($data['detail']) ? (string) $data['detail'] : 'Dịch vụ AI trả lỗi';
            throw new RuntimeException($msg, $status >= 400 ? $status : 502);
        }
        return $data;
    }
}
