<?php
declare(strict_types=1);

namespace App\Modules\Loans;

use App\Core\{Database, Env};

final class QrService
{
    private const RETRY_AFTER = 60;

    public static function manualCode(int $loanId): string
    {
        return sprintf('LL-%05d', $loanId);
    }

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

    /** @return string|null pesan error, null jika QR sudah tersedia */
    public static function ensureForLoan(int $loanId): ?string
    {
        $db = Database::connection();
        $stmt = $db->prepare('SELECT status, qr_token_hash FROM loans WHERE id = ?');
        $stmt->execute([$loanId]);
        $loan = $stmt->fetch();

        if (!$loan || !in_array($loan['status'], ['approved', 'borrowed'], true)) {
            return 'QR hanya tersedia untuk peminjaman yang sudah disetujui atau sedang dipinjam.';
        }

        if ($loan['qr_token_hash'] && self::imagePathForLoan($loanId) !== null) {
            return null;
        }

        $failKey = 'qr_fail_' . $loanId;
        if (isset($_SESSION[$failKey]) && $_SESSION[$failKey] > time() - self::RETRY_AFTER) {
            return 'QR API sedang tidak dapat dihubungi. Kode manual tetap dapat digunakan.';
        }

        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $payload = 'LABLOAN:' . $loanId . ':' . $token;
        $path = self::createImage($payload, 'loan-' . $loanId . '-' . $hash);

        if ($path === null) {
            $_SESSION[$failKey] = time();
            return 'QR API sedang tidak dapat dihubungi atau gambar tidak dapat disimpan. Kode manual tetap dapat digunakan.';
        }

        try {
            $db->prepare(
                'UPDATE loans SET qr_token_hash = ?, qr_created_at = NOW() WHERE id = ?'
            )->execute([$hash, $loanId]);
        } catch (\Throwable $e) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $e;
        }

        unset($_SESSION[$failKey]);
        return null;
    }

    public static function imagePathForLoan(int $loanId): ?string
    {
        $stmt = Database::connection()->prepare(
            'SELECT qr_token_hash FROM loans WHERE id = ?'
        );
        $stmt->execute([$loanId]);
        $hash = $stmt->fetchColumn();

        if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/', $hash)) {
            return null;
        }

        $path = self::path($loanId, $hash);
        return is_file($path) ? $path : null;
    }

    /** @return array{loan: array|null, error: string|null} */
    public static function resolve(string $input): array
    {
        $input = trim($input);
        if ($input === '' || strlen($input) > 200) {
            return ['loan' => null, 'error' => 'Masukkan hasil scan atau kode peminjaman.'];
        }

        if (preg_match('/^LABLOAN:(\d{1,10}):([a-f0-9]{64})$/', $input, $m)) {
            $loan = LoanRepository::find((int) $m[1]);
            if (!$loan) {
                return ['loan' => null, 'error' => 'Peminjaman tidak ditemukan.'];
            }

            $stmt = Database::connection()->prepare(
                'SELECT qr_token_hash FROM loans WHERE id = ?'
            );
            $stmt->execute([(int) $m[1]]);
            $storedHash = $stmt->fetchColumn();

            if (!is_string($storedHash) || !hash_equals($storedHash, hash('sha256', $m[2]))) {
                return ['loan' => null, 'error' => 'QR tidak valid atau sudah diganti.'];
            }
            if (!in_array($loan['status'], ['approved', 'borrowed'], true)) {
                return ['loan' => null, 'error' => 'QR tidak aktif untuk status peminjaman ini.'];
            }

            return ['loan' => $loan, 'error' => null];
        }

        if (preg_match('/^(?:LL-)?(\d{1,10})$/i', $input, $m)) {
            $loan = LoanRepository::find((int) $m[1]);
            return $loan
                ? ['loan' => $loan, 'error' => null]
                : ['loan' => null, 'error' => 'Peminjaman tidak ditemukan.'];
        }

        return ['loan' => null, 'error' => 'Format QR atau kode peminjaman tidak dikenali.'];
    }

    private static function fetch(string $payload): ?string
    {
        $base = rtrim((string) Env::get(
            'QR_API_BASE',
            'https://api.qrserver.com/v1/create-qr-code/'
        ), '/');
        $url = $base . '/?size=320x320&margin=10&data=' . rawurlencode($payload);

        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'timeout' => 5,
            'ignore_errors' => true,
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

        if ($status !== 200 || !str_starts_with($body, "\x89PNG\r\n\x1a\n")) {
            return null;
        }

        return $body;
    }

    private static function directory(): string
    {
        return dirname(__DIR__, 3) . '/storage/qr';
    }

    private static function path(int $loanId, string $hash): string
    {
        return self::directory() . '/loan-' . $loanId . '-' . $hash . '.png';
    }
}
