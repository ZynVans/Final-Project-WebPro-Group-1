<?php
declare(strict_types=1);

namespace App\Modules\Loans;

use App\Core\{Database, Env};

/**
 * Mengambil hari libur nasional dari API eksternal (Nager.Date), menyimpannya di database
 * sebagai cache, dan tetap berfungsi (mode terbatas) saat API tidak bisa dihubungi.
 */
final class HolidayService
{
    private const FRESH_SECONDS = 30 * 86400;
    private const RETRY_AFTER   = 60;

    /** @return array{holidays: array<string,string>, degraded: bool} */
    public static function load(array $years): array
    {
        $all = [];
        $degraded = false;
        foreach (array_unique($years) as $year) {
            [$h, $deg] = self::forYear((int) $year);
            $all += $h;
            $degraded = $degraded || $deg;
        }
        return ['holidays' => $all, 'degraded' => $degraded];
    }

    /** @return array{0: array<string,string>, 1: bool} */
    private static function forYear(int $year): array
    {
        $db = Database::connection();
        $stmt = $db->prepare('SELECT synced_at FROM holiday_sync WHERE year = ?');
        $stmt->execute([$year]);
        $synced = $stmt->fetchColumn();

        if ($synced && strtotime((string) $synced) > time() - self::FRESH_SECONDS) {
            return [self::read($year), false];
        }

        // Jangan menembak API terus-menerus kalau baru saja gagal.
        $failKey = 'holiday_fail_' . $year;
        $recentlyFailed = isset($_SESSION[$failKey]) && $_SESSION[$failKey] > time() - self::RETRY_AFTER;

        if (!$recentlyFailed) {
            $fetched = self::fetch($year);
            if ($fetched !== null) {
                self::store($year, $fetched);
                unset($_SESSION[$failKey]);
                return [self::read($year), false];
            }
            $_SESSION[$failKey] = time();
        }

        // API gagal: pakai cache lama kalau ada, kalau tidak hanya akhir pekan yang dicek.
        return [$synced ? self::read($year) : [], true];
    }

    /** @return array<string,string>|null null = gagal / respons tidak valid */
    private static function fetch(int $year): ?array
    {
        // Host dikunci di konfigurasi (.env), tidak pernah berasal dari input pengguna (cegah SSRF).
        $base    = rtrim((string) Env::get('HOLIDAY_API_BASE', 'https://date.nager.at/api/v3'), '/');
        $country = preg_replace('/[^A-Z]/', '', strtoupper((string) Env::get('HOLIDAY_COUNTRY', 'ID')));
        $url     = "$base/publicholidays/$year/$country";

        $ctx = stream_context_create(['http' => [
            'method'          => 'GET',
            'timeout'         => 3,
            'ignore_errors'   => true,
            'follow_location' => 0,
            'header'          => "Accept: application/json\r\nUser-Agent: LabLoans-StudentProject/1.0\r\n",
        ]]);

        $body = @file_get_contents($url, false, $ctx);
        if ($body === false || strlen($body) > 500000) {
            return null;
        }

        $headers = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);
        $status = 0;
        if (isset($headers[0]) && preg_match('#\s(\d{3})\s#', $headers[0], $m)) {
            $status = (int) $m[1];
        }
        if ($status !== 200) {
            return null;
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            return null;
        }

        $out = [];
        foreach ($data as $row) {
            if (!is_array($row)) {
                continue;
            }
            $date = $row['date'] ?? null;
            $name = $row['localName'] ?? $row['name'] ?? null;
            if (
                !is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
                || (int) substr($date, 0, 4) !== $year || !is_string($name) || trim($name) === ''
            ) {
                continue;
            }
            $out[$date] = substr(trim($name), 0, 150);
        }
        // Indonesia selalu punya hari libur nasional; hasil kosong dianggap respons tidak valid.
        return $out === [] ? null : $out;
    }

    private static function store(int $year, array $holidays): void
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $db->prepare('DELETE FROM holidays WHERE holiday_date BETWEEN ? AND ?')
               ->execute(["$year-01-01", "$year-12-31"]);
            $ins = $db->prepare('INSERT INTO holidays (holiday_date, name) VALUES (?, ?)');
            foreach ($holidays as $date => $name) {
                $ins->execute([$date, $name]);
            }
            $db->prepare(
                'INSERT INTO holiday_sync (year, synced_at) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE synced_at = VALUES(synced_at)'
            )->execute([$year, date('Y-m-d H:i:s')]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** @return array<string,string> */
    private static function read(int $year): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT holiday_date, name FROM holidays WHERE holiday_date BETWEEN ? AND ? ORDER BY holiday_date'
        );
        $stmt->execute(["$year-01-01", "$year-12-31"]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[$r['holiday_date']] = $r['name'];
        }
        return $out;
    }
}
