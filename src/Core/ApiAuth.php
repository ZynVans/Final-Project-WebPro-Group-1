<?php
declare(strict_types=1);

namespace App\Core;

final class ApiAuth
{
    public static function user(): array
    {
        $header = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        if ($header === '' && function_exists('getallheaders')) {
            $headers = getallheaders() ?: [];
            foreach ($headers as $name => $value) {
                if (strcasecmp((string) $name, 'Authorization') === 0) {
                    $header = trim((string) $value);
                    break;
                }
            }
        }

        if (!preg_match('/^Bearer (ll_[a-f0-9]{64})$/', $header, $matches)) {
            ApiResponse::error('unauthorized', 'Bearer API token diperlukan.', 401);
        }

        $tokenHash = hash('sha256', $matches[1]);
        $stmt = Database::connection()->prepare(
            'SELECT t.id AS token_id, t.user_id, u.name, u.email, u.role
             FROM api_tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.revoked_at IS NULL AND t.expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([$tokenHash]);
        $user = $stmt->fetch();
        if (!$user) {
            ApiResponse::error('unauthorized', 'API token tidak valid, kedaluwarsa, atau telah dicabut.', 401);
        }

        $retryAfter = ApiRateLimiter::consume((int) $user['user_id']);
        if ($retryAfter !== null) {
            header('Retry-After: ' . $retryAfter);
            ApiResponse::error('rate_limited', 'Batas request API tercapai. Coba lagi sebentar.', 429, [
                'retry_after_seconds' => $retryAfter,
                'limit_per_minute' => ApiRateLimiter::REQUESTS_PER_MINUTE,
            ]);
        }

        Database::connection()->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?')
            ->execute([(int) $user['token_id']]);

        unset($user['token_id']);
        $user['user_id'] = (int) $user['user_id'];
        $user['id'] = $user['user_id']; // Existing repositories consume the session-style id key.
        return $user;
    }

    public static function requireRole(array $user, string ...$roles): void
    {
        if (!in_array($user['role'] ?? null, $roles, true)) {
            ApiResponse::error('forbidden', 'Role tidak memiliki akses untuk operasi ini.', 403);
        }
    }

    public static function requireOwnerOrStaff(array $user, array $resource, string $ownerKey = 'user_id'): void
    {
        $isStaff = in_array($user['role'] ?? null, ['staff', 'admin_lab'], true);
        if (!$isStaff && (int) ($resource[$ownerKey] ?? 0) !== (int) ($user['user_id'] ?? 0)) {
            ApiResponse::error('forbidden', 'Resource hanya dapat diakses pemiliknya.', 403);
        }
    }
}
