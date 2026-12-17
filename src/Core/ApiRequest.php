<?php
declare(strict_types=1);

namespace App\Core;

final class ApiRequest
{
    private const MAX_BODY_BYTES = 1_048_576;

    public static function json(): array
    {
        $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        if ($contentType !== 'application/json') {
            ApiResponse::error('unsupported_media_type', 'Kirim body dengan Content-Type: application/json.', 415);
        }

        $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > self::MAX_BODY_BYTES) {
            ApiResponse::error('payload_too_large', 'Ukuran request melebihi batas 1 MB.', 413);
        }

        $raw = file_get_contents('php://input');
        if ($raw === false || strlen($raw) > self::MAX_BODY_BYTES) {
            ApiResponse::error('payload_too_large', 'Ukuran request melebihi batas 1 MB.', 413);
        }

        $object = json_decode($raw, false, 32);
        if (!is_object($object)) {
            ApiResponse::error('invalid_json', 'Body harus berupa objek JSON yang valid.', 400);
        }

        $data = json_decode($raw, true, 32);
        return is_array($data) ? $data : [];
    }

    public static function requiredString(array $data, string $key, int $maxLength): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value)) {
            ApiResponse::error('validation_error', "Field $key wajib berupa teks.", 422);
        }
        $value = trim($value);
        if ($value === '' || strlen($value) > $maxLength) {
            ApiResponse::error('validation_error', "Field $key wajib diisi dan maksimal $maxLength karakter.", 422);
        }
        return $value;
    }

    public static function positiveInt(array $data, string $key, int $max = 2147483647): int
    {
        $value = filter_var($data[$key] ?? null, FILTER_VALIDATE_INT);
        if ($value === false || $value < 1 || $value > $max) {
            ApiResponse::error('validation_error', "Field $key harus berupa bilangan bulat positif.", 422);
        }
        return $value;
    }

    public static function pathId(string $raw): int
    {
        if (!ctype_digit($raw) || strlen($raw) > 10 || (int) $raw < 1) {
            ApiResponse::error('invalid_id', 'ID tidak valid.', 400);
        }
        return (int) $raw;
    }
}
