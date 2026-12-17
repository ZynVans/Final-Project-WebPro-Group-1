<?php
declare(strict_types=1);

namespace App\Modules\Loans;

use App\Core\{Database, Env};

final class ReturnConfirmationService
{
    /** @return array{id: int|null, token: string|null, error: string|null} */
    public static function create(int $loanId, int $adminId): array
    {
        $db = Database::connection();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare('SELECT user_id, status FROM loans WHERE id = ? FOR UPDATE');
            $stmt->execute([$loanId]);
            $loan = $stmt->fetch();
            if (!$loan || $loan['status'] !== 'borrowed') {
                $db->rollBack();
                return self::error('Konfirmasi hanya dapat dibuat untuk peminjaman yang sedang dipinjam.');
            }

            $items = LoanRepository::itemsOf($loanId);
            if (!self::itemsReady($items)) {
                $db->rollBack();
                return self::error('Checklist harus lengkap dan seluruh jumlah harus sesuai sebelum meminta konfirmasi.');
            }

            $stmt = $db->prepare(
                'SELECT id, student_confirmed_at FROM return_confirmations
                 WHERE loan_id = ? AND invalidated_at IS NULL AND admin_confirmed_at IS NULL
                 ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([$loanId]);
            $active = $stmt->fetch();
            if ($active && $active['student_confirmed_at'] !== null) {
                $db->rollBack();
                return self::error('Mahasiswa sudah mengonfirmasi. Lanjutkan ke penyelesaian pengembalian.');
            }

            // QR lama tidak dapat dipakai lagi setelah QR baru dibuat.
            $db->prepare(
                'UPDATE return_confirmations SET invalidated_at = NOW()
                 WHERE loan_id = ? AND admin_confirmed_at IS NULL AND invalidated_at IS NULL'
            )->execute([$loanId]);

            $token = bin2hex(random_bytes(32));
            $stmt = $db->prepare(
                'INSERT INTO return_confirmations
                    (loan_id, student_id, token_hash, checklist_hash, expires_at, created_by)
                 VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE), ?)'
            );
            $stmt->execute([
                $loanId,
                (int) $loan['user_id'],
                hash('sha256', $token),
                LoanRepository::checklistHash($loanId),
                $adminId,
            ]);

            $id = (int) $db->lastInsertId();
            $db->commit();
            return ['id' => $id, 'token' => $token, 'error' => null];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function invalidateActive(int $loanId): bool
    {
        $stmt = Database::connection()->prepare(
            'UPDATE return_confirmations SET invalidated_at = NOW()
             WHERE loan_id = ? AND admin_confirmed_at IS NULL AND invalidated_at IS NULL'
        );
        $stmt->execute([$loanId]);
        return $stmt->rowCount() > 0;
    }

    public static function latestForLoan(int $loanId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.*, student.name AS student_name, admin.name AS admin_name
             FROM return_confirmations c
             JOIN users student ON student.id = c.student_id
             LEFT JOIN users admin ON admin.id = c.admin_id
             WHERE c.loan_id = ? AND c.invalidated_at IS NULL
             ORDER BY c.id DESC LIMIT 1'
        );
        $stmt->execute([$loanId]);
        return $stmt->fetch() ?: null;
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.*, l.status AS loan_status
             FROM return_confirmations c JOIN loans l ON l.id = c.loan_id
             WHERE c.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function confirmationUrl(string $token): string
    {
        $base = rtrim((string) Env::get('APP_URL', 'http://localhost:8000'), '/');
        return $base . '/returns/confirm?token=' . rawurlencode($token);
    }

    public static function imagePath(array $confirmation): ?string
    {
        return QrService::cachedImagePath(
            'return-' . (int) $confirmation['id'] . '-' . $confirmation['token_hash']
        );
    }

    /** @return array{confirmation: array|null, loan: array|null, items: array, error: string|null} */
    public static function preview(string $token, int $studentId): array
    {
        $confirmation = self::findByToken($token);
        $error = self::validateForStudent($confirmation, $studentId, true);
        if ($error !== null) {
            return ['confirmation' => null, 'loan' => null, 'items' => [], 'error' => $error];
        }

        $loanId = (int) $confirmation['loan_id'];
        return [
            'confirmation' => $confirmation,
            'loan' => LoanRepository::find($loanId),
            'items' => LoanRepository::itemsOf($loanId),
            'error' => null,
        ];
    }

    /** @return array{loan_id: int|null, error: string|null} */
    public static function confirmByStudent(string $token, int $studentId): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return ['loan_id' => null, 'error' => 'Token konfirmasi tidak valid.'];
        }

        $db = Database::connection();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare(
                'SELECT c.*, l.status AS loan_status
                 FROM return_confirmations c JOIN loans l ON l.id = c.loan_id
                 WHERE c.token_hash = ? FOR UPDATE'
            );
            $stmt->execute([hash('sha256', $token)]);
            $confirmation = $stmt->fetch() ?: null;

            $error = self::validateForStudent($confirmation, $studentId, false);
            if ($error !== null) {
                $db->rollBack();
                return ['loan_id' => null, 'error' => $error];
            }

            $db->prepare(
                'UPDATE return_confirmations SET student_confirmed_at = NOW() WHERE id = ?'
            )->execute([(int) $confirmation['id']]);
            $db->commit();

            return ['loan_id' => (int) $confirmation['loan_id'], 'error' => null];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private static function findByToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $stmt = Database::connection()->prepare(
            'SELECT c.*, l.status AS loan_status
             FROM return_confirmations c JOIN loans l ON l.id = c.loan_id
             WHERE c.token_hash = ?'
        );
        $stmt->execute([hash('sha256', $token)]);
        return $stmt->fetch() ?: null;
    }

    private static function validateForStudent(?array $confirmation, int $studentId, bool $preview): ?string
    {
        if (!$confirmation || $confirmation['invalidated_at'] !== null) {
            return 'Sesi konfirmasi tidak valid atau sudah diganti.';
        }
        if ((int) $confirmation['student_id'] !== $studentId) {
            return 'Konfirmasi ini hanya dapat dibuka oleh mahasiswa pemilik peminjaman.';
        }
        if ($confirmation['admin_confirmed_at'] !== null) {
            return 'Pengembalian sudah diselesaikan.';
        }
        if ($confirmation['loan_status'] !== 'borrowed') {
            return 'Status peminjaman tidak lagi memungkinkan konfirmasi.';
        }
        if ($confirmation['student_confirmed_at'] !== null) {
            return $preview ? null : 'Kamu sudah mengonfirmasi sesi ini.';
        }
        if (strtotime((string) $confirmation['expires_at']) <= time()) {
            return 'Sesi konfirmasi sudah kedaluwarsa. Minta Admin Lab membuat QR baru.';
        }
        if (!hash_equals($confirmation['checklist_hash'], LoanRepository::checklistHash((int) $confirmation['loan_id']))) {
            return 'Checklist berubah. Minta Admin Lab membuat sesi konfirmasi baru.';
        }
        return null;
    }

    private static function itemsReady(array $items): bool
    {
        if (!$items) {
            return false;
        }
        foreach ($items as $item) {
            if ($item['checked_at'] === null || (int) $item['returned_qty'] !== (int) $item['qty']) {
                return false;
            }
        }
        return true;
    }

    /** @return array{id: null, token: null, error: string} */
    private static function error(string $message): array
    {
        return ['id' => null, 'token' => null, 'error' => $message];
    }
}
