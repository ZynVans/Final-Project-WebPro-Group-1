<?php
declare(strict_types=1);

namespace App\Core;

final class ApiRateLimiter
{
    public const REQUESTS_PER_MINUTE = 120;

    /** Returns seconds to wait when the per-user limit is exceeded; otherwise null. */
    public static function consume(int $userId): ?int
    {
        $db = Database::connection();
        $db->prepare(
            'INSERT INTO api_rate_limits (user_id, window_started_at, request_count)
             VALUES (?, NOW(), 1)
             ON DUPLICATE KEY UPDATE
               request_count = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 1 MINUTE), 1, request_count + 1),
               window_started_at = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL 1 MINUTE), NOW(), window_started_at)'
        )->execute([$userId]);

        $stmt = $db->prepare(
            'SELECT request_count,
                    GREATEST(1, 60 - TIMESTAMPDIFF(SECOND, window_started_at, NOW())) AS retry_after
             FROM api_rate_limits WHERE user_id = ?'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if (!$row || (int) $row['request_count'] <= self::REQUESTS_PER_MINUTE) {
            return null;
        }

        return (int) $row['retry_after'];
    }
}
