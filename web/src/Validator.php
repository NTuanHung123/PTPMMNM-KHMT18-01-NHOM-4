<?php
declare(strict_types=1);

namespace App;

class Validator
{
    /**
     * Kiểm tra location_id hợp lệ.
     *
     * @return array{ok:bool, value?:int, error?:array{code:string,message:string,field:string}}
     */
    public static function validateLocationId(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [
                'ok' => false,
                'error' => [
                    'code' => 'MISSING_LOCATION',
                    'message' => 'Vui lòng chọn địa điểm bỏ rác.',
                    'field' => 'location_id',
                ],
            ];
        }

        $id = filter_var($raw, FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0) {
            return [
                'ok' => false,
                'error' => [
                    'code' => 'INVALID_LOCATION',
                    'message' => 'Mã địa điểm không hợp lệ.',
                    'field' => 'location_id',
                ],
            ];
        }

        return ['ok' => true, 'value' => $id];
    }

    /**
     * Kiểm tra mã nhóm rác theo danh sách chuẩn.
     *
     * @param array<string,string> $allowedGroups
     * @return array{ok:bool, value?:string, error?:array{code:string,message:string,field:string}}
     */
    public static function validateWasteGroup(mixed $raw, array $allowedGroups): array
    {
        $code = is_string($raw) ? trim($raw) : '';
        if ($code === '' || !array_key_exists($code, $allowedGroups)) {
            return [
                'ok' => false,
                'error' => [
                    'code' => 'INVALID_WASTE_GROUP',
                    'message' => 'Mã nhóm rác không hợp lệ.',
                    'field' => 'waste_group',
                ],
            ];
        }

        return ['ok' => true, 'value' => $code];
    }

    /**
     * Kiểm tra file ảnh upload (lỗi upload, dung lượng, MIME thực tế).
     *
     * @param array<string,mixed>|null $file Phần tử từ $_FILES['image']
     * @param array{max_bytes:int, allowed_mime:array<string,string>} $uploadConfig
     * @return array{ok:bool, ext?:string, mime?:string, tmp_name?:string, error?:array{code:string,message:string,field:string}}
     */
    public static function validateImageFile(?array $file, array $uploadConfig): array
    {
        if ($file === null || !isset($file['error'])) {
            return [
                'ok' => false,
                'error' => [
                    'code' => 'MISSING_IMAGE',
                    'message' => 'Vui lòng chọn hoặc chụp ảnh vật cần nhận diện.',
                    'field' => 'image',
                ],
            ];
        }

        if ($file['error'] === UPLOAD_ERR_NO_FILE) {
            return [
                'ok' => false,
                'error' => [
                    'code' => 'MISSING_IMAGE',
                    'message' => 'Vui lòng chọn hoặc chụp ảnh vật cần nhận diện.',
                    'field' => 'image',
                ],
            ];
        }

        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            return [
                'ok' => false,
                'error' => [
                    'code' => 'FILE_TOO_LARGE',
                    'message' => 'Ảnh vượt quá dung lượng cho phép.',
                    'field' => 'image',
                ],
            ];
        }

        if ($file['error'] !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            return [
                'ok' => false,
                'error' => [
                    'code' => 'UPLOAD_FAILED',
                    'message' => 'Tải ảnh lên thất bại. Vui lòng thử lại.',
                    'field' => 'image',
                ],
            ];
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > $uploadConfig['max_bytes']) {
            return [
                'ok' => false,
                'error' => [
                    'code' => 'FILE_TOO_LARGE',
                    'message' => sprintf('Dung lượng ảnh tối đa là %d MB.', (int) ($uploadConfig['max_bytes'] / 1048576)),
                    'field' => 'image',
                ],
            ];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file((string) $file['tmp_name']);
        if (!is_string($mime) || !isset($uploadConfig['allowed_mime'][$mime])) {
            return [
                'ok' => false,
                'error' => [
                    'code' => 'INVALID_FILE_TYPE',
                    'message' => 'Định dạng tệp không được hỗ trợ. Chỉ chấp nhận JPG, PNG, WEBP.',
                    'field' => 'image',
                ],
            ];
        }

        return [
            'ok' => true,
            'ext' => $uploadConfig['allowed_mime'][$mime],
            'mime' => $mime,
            'tmp_name' => (string) $file['tmp_name'],
        ];
    }

    /**
     * Chuẩn hóa hoặc tạo mới request_uuid an toàn.
     */
    public static function sanitizeRequestId(?string $raw): string
    {
        if (is_string($raw) && preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $raw)) {
            return $raw;
        }
        return 'req_' . bin2hex(random_bytes(8));
    }
}
