<?php
declare(strict_types=1);

namespace App\Core;

final class ApiResponse
{
    public static function success(mixed $data, int $status = 200): never
    {
        self::send(['ok' => true, 'data' => $data], $status);
    }

    public static function message(string $message, int $status = 200, array $data = []): never
    {
        self::send(['ok' => true, 'message' => $message, 'data' => $data], $status);
    }

    public static function error(string $code, string $message, int $status, array $details = []): never
    {
        $payload = ['ok' => false, 'error' => ['code' => $code, 'message' => $message]];
        if ($details !== []) {
            $payload['error']['details'] = $details;
        }
        self::send($payload, $status);
    }

    private static function send(array $payload, int $status): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
