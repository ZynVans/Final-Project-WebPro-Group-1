<?php
declare(strict_types=1);

namespace App\Modules\Loans;

use App\Core\Env;

/** QR image helper used only for the two-party return confirmation flow. */
final class QrService
{
    public static function createImage(string $payload, string $cacheKey): ?string
    {
        if (!preg_match('/^[a-z0-9-]{1,120}$/', $cacheKey)) {
            return null;
        }
        $png = self::fetch($payload);
        if ($png === null) {
            return null;
        }
        $dir = self::directory();
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        $path = $dir . '/' . $cacheKey . '.png';
        return file_put_contents($path, $png, LOCK_EX) === false ? null : $path;
    }

    public static function cachedImagePath(string $cacheKey): ?string
    {
        if (!preg_match('/^[a-z0-9-]{1,120}$/', $cacheKey)) {
            return null;
        }
        $path = self::directory() . '/' . $cacheKey . '.png';
        return is_file($path) ? $path : null;
    }

    private static function fetch(string $payload): ?string
    {
        $base = rtrim((string) Env::get('QR_API_BASE', 'https://api.qrserver.com/v1/create-qr-code/'), '/');
        $url = $base . '/?size=320x320&margin=10&data=' . rawurlencode($payload);
        $ctx = stream_context_create(['http' => [
            'method' => 'GET', 'timeout' => 5, 'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "Accept: image/png\r\nUser-Agent: LabLoans-StudentProject/1.0\r\n",
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false || strlen($body) < 100 || strlen($body) > 1000000) {
            return null;
        }
        $headers = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);
        $status = 0;
        if (isset($headers[0]) && preg_match('#\s(\d{3})\s#', $headers[0], $m)) {
            $status = (int) $m[1];
        }
        return $status === 200 && str_starts_with($body, "\x89PNG\r\n\x1a\n") ? $body : null;
    }

    private static function directory(): string
    {
        return dirname(__DIR__, 3) . '/storage/qr';
    }
}
