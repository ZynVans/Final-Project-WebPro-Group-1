<?php
declare(strict_types=1);

namespace App\Modules\Loans;

use App\Core\Database;
use App\Core\Env;

/** Sends transactional loan notices through the Resend Email API. Failures are logged and never undo loan changes. */
final class EmailNotifier
{
    private static function send(string $to, string $subject, string $html): bool
    {
        $key = trim((string) Env::get('RESEND_API_KEY', ''));
        $from = trim((string) Env::get('MAIL_FROM', ''));
        if ($key === '' || $from === '') {
            error_log('Email notifications skipped: RESEND_API_KEY or MAIL_FROM is not configured.');
            return false;
        }
        if (!function_exists('curl_init')) {
            error_log('Email notifications failed: PHP cURL extension is required.');
            return false;
        }
        $body = json_encode(['from' => $from, 'to' => [$to], 'subject' => $subject, 'html' => $html], JSON_UNESCAPED_UNICODE);
        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response === false || $status < 200 || $status >= 300) {
            error_log('Resend email request failed (HTTP ' . $status . '): ' . $error . ' ' . (is_string($response) ? $response : ''));
            return false;
        }
        return true;
    }

    private static function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function details(array $loan): string
    {
        return '<ul><li>ID peminjaman: #' . (int) $loan['id'] . '</li>'
            . '<li>Mahasiswa: ' . self::h((string) $loan['name']) . '</li>'
            . '<li>Tanggal ambil: ' . self::h((string) $loan['borrow_date']) . '</li>'
            . '<li>Jatuh tempo: ' . self::h((string) $loan['due_date']) . '</li></ul>';
    }

    public static function newRequest(int $loanId): void
    {
        $q = Database::connection()->prepare('SELECT l.id, l.borrow_date, l.due_date, u.name FROM loans l JOIN users u ON u.id=l.user_id WHERE l.id=?');
        $q->execute([$loanId]);
        $loan = $q->fetch();
        if (!$loan) return;
        // Determine recipients from current DB roles so promotions/demotions apply immediately.
        $recipients = Database::connection()->query(
            "SELECT email FROM users WHERE role IN ('staff', 'admin_lab')"
        )->fetchAll();
        foreach ($recipients as $recipient) {
            $email = trim((string) $recipient['email']);
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                self::send($email, 'Pengajuan peminjaman lab baru #' . $loanId,
                    '<h2>Pengajuan peminjaman baru</h2><p>Ada pengajuan baru yang menunggu persetujuan staff.</p>' . self::details($loan));
            }
        }
    }

    public static function studentStatus(int $loanId, string $status): void
    {
        $q = Database::connection()->prepare('SELECT l.id, l.borrow_date, l.due_date, u.name, u.email FROM loans l JOIN users u ON u.id=l.user_id WHERE l.id=?');
        $q->execute([$loanId]);
        $loan = $q->fetch();
        if (!$loan || !filter_var($loan['email'], FILTER_VALIDATE_EMAIL)) return;
        $content = [
            'approved' => ['Peminjaman Anda disetujui', 'Pengajuan peminjaman Anda telah <strong>disetujui</strong>.'],
            'rejected' => ['Peminjaman Anda ditolak', 'Mohon maaf, pengajuan peminjaman Anda <strong>ditolak</strong>.'],
        ][$status] ?? null;
        if ($content === null) return;
        self::send((string) $loan['email'], $content[0] . ' #' . $loanId,
            '<h2>' . $content[1] . '</h2>' . self::details($loan));
    }

    /** Sends once per loan when a borrowed item is due today or overdue. */
    public static function remindDue(string $today): int
    {
        $db = Database::connection();
        $q = $db->prepare("SELECT l.id, l.borrow_date, l.due_date, u.name, u.email FROM loans l JOIN users u ON u.id=l.user_id WHERE l.status='borrowed' AND l.due_date <= ? AND l.due_reminder_sent_at IS NULL");
        $q->execute([$today]);
        $sent = 0;
        foreach ($q->fetchAll() as $loan) {
            if (!filter_var($loan['email'], FILTER_VALIDATE_EMAIL)) continue;
            // Claim before sending, preventing duplicate cron runs from mailing twice.
            $claim = $db->prepare('UPDATE loans SET due_reminder_sent_at=NOW() WHERE id=? AND due_reminder_sent_at IS NULL');
            $claim->execute([$loan['id']]);
            if ($claim->rowCount() && self::send((string) $loan['email'], 'Pengingat jatuh tempo peminjaman #' . $loan['id'],
                '<h2>Pengingat jatuh tempo</h2><p>Mohon segera mengembalikan alat ke laboratorium.</p>' . self::details($loan))) $sent++;
        }
        return $sent;
    }
}
