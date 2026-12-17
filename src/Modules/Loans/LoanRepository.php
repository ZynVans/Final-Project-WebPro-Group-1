<?php
declare(strict_types=1);

namespace App\Modules\Loans;

use App\Core\Database;

final class LoanRepository
{
    public static function availableItems(): array
    {
        return Database::connection()->query(
            'SELECT i.id, i.name, i.available_stock, c.name AS category_name
             FROM items i JOIN categories c ON c.id = i.category_id
             WHERE i.available_stock > 0 ORDER BY c.name, i.name LIMIT 200'
        )->fetchAll();
    }

    public static function hasOverdue(int $userId, string $today): bool
    {
        $stmt = Database::connection()->prepare(
            "SELECT 1 FROM loans WHERE user_id = ? AND status = 'borrowed' AND due_date < ? LIMIT 1"
        );
        $stmt->execute([$userId, $today]);
        return (bool) $stmt->fetchColumn();
    }

    /** @param array<int,int> $items item_id => qty */
    public static function create(int $userId, string $borrow, string $due, array $items): array
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $ids = array_keys($items);
            $ph  = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $db->prepare("SELECT id, name, available_stock FROM items WHERE id IN ($ph) FOR UPDATE");
            $stmt->execute($ids);
            $found = [];
            foreach ($stmt->fetchAll() as $r) {
                $found[(int) $r['id']] = $r;
            }
            foreach ($items as $id => $qty) {
                if (!isset($found[$id])) {
                    $db->rollBack();
                    return ['error' => 'Ada alat yang tidak ditemukan.'];
                }
                if ($qty > (int) $found[$id]['available_stock']) {
                    $db->rollBack();
                    return ['error' => 'Stok ' . $found[$id]['name'] . ' tidak cukup (tersedia ' . $found[$id]['available_stock'] . ').'];
                }
            }
            $db->prepare("INSERT INTO loans (user_id, status, borrow_date, due_date) VALUES (?, 'pending', ?, ?)")
               ->execute([$userId, $borrow, $due]);
            $loanId = (int) $db->lastInsertId();
            $ins = $db->prepare('INSERT INTO loan_items (loan_id, item_id, qty) VALUES (?, ?, ?)');
            foreach ($items as $id => $qty) {
                $ins->execute([$loanId, $id, $qty]);
            }
            $db->commit();
            return ['id' => $loanId];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** @param array<int,int> $items item_id => qty */
    public static function updatePending(int $loanId, int $userId, string $borrow, string $due, array $items): array
    {
        if (!$items || count($items) > 10) {
            return ['error' => 'Peminjaman harus memiliki 1 sampai 10 jenis barang.'];
        }

        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT user_id, status FROM loans WHERE id = ? FOR UPDATE');
            $stmt->execute([$loanId]);
            $loan = $stmt->fetch();
            if (!$loan || (int) $loan['user_id'] !== $userId) {
                $db->rollBack();
                return ['error' => 'Peminjaman tidak ditemukan atau bukan milikmu.'];
            }
            if ($loan['status'] !== 'pending') {
                $db->rollBack();
                return ['error' => 'Hanya peminjaman pending yang dapat diubah.'];
            }

            $ids = array_keys($items);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $db->prepare("SELECT id, name, available_stock FROM items WHERE id IN ($placeholders) FOR UPDATE");
            $stmt->execute($ids);
            $found = [];
            foreach ($stmt->fetchAll() as $row) $found[(int) $row['id']] = $row;
            foreach ($items as $itemId => $qty) {
                if (!isset($found[$itemId])) {
                    $db->rollBack();
                    return ['error' => 'Ada alat yang tidak ditemukan.'];
                }
                if ($qty < 1 || $qty > (int) $found[$itemId]['available_stock']) {
                    $db->rollBack();
                    return ['error' => 'Jumlah ' . $found[$itemId]['name'] . ' melebihi stok tersedia.'];
                }
            }

            $db->prepare('UPDATE loans SET borrow_date = ?, due_date = ? WHERE id = ?')
               ->execute([$borrow, $due, $loanId]);
            $db->prepare('DELETE FROM loan_items WHERE loan_id = ?')->execute([$loanId]);
            $insert = $db->prepare('INSERT INTO loan_items (loan_id, item_id, qty) VALUES (?, ?, ?)');
            foreach ($items as $itemId => $qty) $insert->execute([$loanId, $itemId, $qty]);
            $db->commit();
            return ['id' => $loanId];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Mahasiswa hanya melihat miliknya; admin_lab/staff melihat semua. */
    public static function listFor(array $user, ?string $status = null): array
    {
        $sql = 'SELECT l.id, l.status, l.borrow_date, l.due_date, u.name AS user_name,
                       (SELECT COALESCE(SUM(qty), 0) FROM loan_items WHERE loan_id = l.id) AS total_qty
                FROM loans l JOIN users u ON u.id = l.user_id';
        $db = Database::connection();
        $where = [];
        $params = [];
        if (!in_array($user['role'], ['admin_lab', 'staff'], true)) {
            $where[] = 'l.user_id = ?';
            $params[] = $user['id'];
        }
        if ($status !== null) {
            $where[] = 'l.status = ?';
            $params[] = $status;
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $stmt = $db->prepare("$sql $w ORDER BY l.id DESC LIMIT 100");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.id, l.user_id, l.status, l.borrow_date, l.due_date, l.returned_at,
                    u.name AS user_name, a.name AS approver_name, r.name AS returner_name
             FROM loans l
             JOIN users u ON u.id = l.user_id
             LEFT JOIN users a ON a.id = l.approved_by
             LEFT JOIN users r ON r.id = l.returned_by
             WHERE l.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function itemsOf(int $loanId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT i.id AS item_id, i.name, li.qty, li.returned_qty, li.checked_at,
                    li.checked_by, u.name AS checked_by_name, i.available_stock
             FROM loan_items li
             JOIN items i ON i.id = li.item_id
             LEFT JOIN users u ON u.id = li.checked_by
             WHERE li.loan_id = ? ORDER BY i.name'
        );
        $stmt->execute([$loanId]);
        return $stmt->fetchAll();
    }

    public static function checklistHash(int $loanId): string
    {
        $stmt = Database::connection()->prepare(
            'SELECT item_id, qty, returned_qty, checked_by, checked_at
             FROM loan_items WHERE loan_id = ? ORDER BY item_id'
        );
        $stmt->execute([$loanId]);
        return self::checklistHashRows($stmt->fetchAll());
    }

    private static function checklistHashRows(array $rows): string
    {
        $data = array_map(static fn (array $row): array => [
            (int) $row['item_id'],
            (int) $row['qty'],
            (int) $row['returned_qty'],
            (int) $row['checked_by'],
            (string) $row['checked_at'],
        ], $rows);
        return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return string|null pesan error, null jika checklist berhasil disimpan */
    public static function saveReturnChecklist(int $loanId, int $staffId, array $quantities): ?string
    {
        $db = Database::connection();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare('SELECT status FROM loans WHERE id = ? FOR UPDATE');
            $stmt->execute([$loanId]);
            $status = $stmt->fetchColumn();
            if ($status !== 'borrowed') {
                $db->rollBack();
                return 'Checklist hanya dapat diisi untuk peminjaman yang sedang dipinjam.';
            }

            $stmt = $db->prepare(
                'SELECT item_id, qty FROM loan_items WHERE loan_id = ? ORDER BY item_id FOR UPDATE'
            );
            $stmt->execute([$loanId]);
            $rows = $stmt->fetchAll();
            if (!$rows) {
                $db->rollBack();
                return 'Barang peminjaman tidak ditemukan.';
            }

            $validated = [];
            foreach ($rows as $row) {
                $itemId = (int) $row['item_id'];
                $raw = $quantities[$itemId] ?? null;
                if ((!is_string($raw) && !is_int($raw)) || !ctype_digit((string) $raw)) {
                    $db->rollBack();
                    return 'Semua jumlah barang kembali wajib diisi dengan angka.';
                }

                $returnedQty = (int) $raw;
                if ($returnedQty > (int) $row['qty']) {
                    $db->rollBack();
                    return 'Jumlah barang kembali tidak boleh melebihi jumlah yang dipinjam.';
                }
                $validated[$itemId] = $returnedQty;
            }

            $update = $db->prepare(
                'UPDATE loan_items
                 SET returned_qty = ?, checked_by = ?, checked_at = NOW()
                 WHERE loan_id = ? AND item_id = ?'
            );
            foreach ($validated as $itemId => $returnedQty) {
                $update->execute([$returnedQty, $staffId, $loanId, $itemId]);
            }

            // Perubahan checklist membatalkan konfirmasi yang belum diselesaikan.
            $db->prepare(
                'UPDATE return_confirmations SET invalidated_at = NOW()
                 WHERE loan_id = ? AND admin_confirmed_at IS NULL AND invalidated_at IS NULL'
            )->execute([$loanId]);

            $db->commit();
            return null;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** @return string|null pesan error, null jika checklist berhasil dihapus/reset */
    public static function resetReturnChecklist(int $loanId): ?string
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT status FROM loans WHERE id = ? FOR UPDATE');
            $stmt->execute([$loanId]);
            if ($stmt->fetchColumn() !== 'borrowed') {
                $db->rollBack();
                return 'Checklist hanya dapat dihapus untuk peminjaman berstatus borrowed.';
            }

            $stmt = $db->prepare('SELECT COUNT(*) FROM loan_items WHERE loan_id = ?');
            $stmt->execute([$loanId]);
            if ((int) $stmt->fetchColumn() === 0) {
                $db->rollBack();
                return 'Barang peminjaman tidak ditemukan.';
            }

            $db->prepare(
                'UPDATE loan_items SET returned_qty = 0, checked_by = NULL, checked_at = NULL WHERE loan_id = ?'
            )->execute([$loanId]);
            $db->prepare(
                'UPDATE return_confirmations SET invalidated_at = NOW()
                 WHERE loan_id = ? AND admin_confirmed_at IS NULL AND invalidated_at IS NULL'
            )->execute([$loanId]);
            $db->commit();
            return null;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Mengubah status peminjaman dalam satu transaksi dengan row lock.
     * Stok dipesan saat "approve" dan dikembalikan saat "return" atau "cancel" dari status disetujui.
     *
     * @return string|null pesan error, null jika sukses
     */
    public static function changeStatus(int $loanId, string $action, array $actor): ?string
    {
        $isStaff = in_array($actor['role'], ['admin_lab', 'staff'], true);
        $rules = [
            'approve' => [['pending'], 'approved'],
            'reject'  => [['pending'], 'rejected'],
            'borrow'  => [['approved'], 'borrowed'],
            'return'  => [['borrowed'], 'returned'],
            'cancel'  => [$isStaff ? ['pending', 'approved'] : ['pending'], 'cancelled'],
        ];
        if (!isset($rules[$action])) {
            return 'Aksi tidak dikenal.';
        }
        [$from, $to] = $rules[$action];

        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT id, user_id, status FROM loans WHERE id = ? FOR UPDATE');
            $stmt->execute([$loanId]);
            $loan = $stmt->fetch();
            if (!$loan) {
                $db->rollBack();
                return 'Peminjaman tidak ditemukan.';
            }
            if (!$isStaff && (int) $loan['user_id'] !== (int) $actor['id']) {
                $db->rollBack();
                return 'Kamu tidak berhak mengubah peminjaman ini.';
            }
            if (!in_array($loan['status'], $from, true)) {
                $db->rollBack();
                return 'Aksi tidak bisa dilakukan: status peminjaman sekarang "' . $loan['status'] . '".';
            }

            $wasApproved = $loan['status'] === 'approved';
            $rows = null;
            if ($action === 'approve' || $action === 'return' || ($action === 'cancel' && $wasApproved)) {
                // Kunci baris alat (urut id supaya tidak saling deadlock).
                $q = $db->prepare(
                    'SELECT li.item_id, li.qty, li.returned_qty, li.checked_by, li.checked_at, i.name, i.available_stock
                     FROM loan_items li JOIN items i ON i.id = li.item_id
                     WHERE li.loan_id = ? ORDER BY li.item_id FOR UPDATE'
                );
                $q->execute([$loanId]);
                $rows = $q->fetchAll();
            }

            $returnConfirmation = null;
            if ($action === 'return') {
                if (!$rows) {
                    $db->rollBack();
                    return 'Barang peminjaman tidak ditemukan.';
                }
                foreach ($rows as $r) {
                    if ($r['checked_at'] === null || (int) $r['returned_qty'] !== (int) $r['qty']) {
                        $db->rollBack();
                        return 'Checklist belum lengkap atau jumlah barang kembali belum sesuai.';
                    }
                }

                $stmt = $db->prepare(
                    'SELECT id, student_confirmed_at, admin_confirmed_at, checklist_hash
                     FROM return_confirmations
                     WHERE loan_id = ? AND invalidated_at IS NULL
                     ORDER BY id DESC LIMIT 1 FOR UPDATE'
                );
                $stmt->execute([$loanId]);
                $returnConfirmation = $stmt->fetch();
                if (!$returnConfirmation || $returnConfirmation['student_confirmed_at'] === null) {
                    $db->rollBack();
                    return 'Pengembalian belum dikonfirmasi oleh mahasiswa pemilik peminjaman.';
                }
                if ($returnConfirmation['admin_confirmed_at'] !== null) {
                    $db->rollBack();
                    return 'Konfirmasi pengembalian ini sudah digunakan.';
                }
                if (!hash_equals($returnConfirmation['checklist_hash'], self::checklistHashRows($rows))) {
                    $db->rollBack();
                    return 'Checklist berubah setelah konfirmasi mahasiswa. Minta konfirmasi ulang.';
                }
            }

            if ($action === 'approve') {
                foreach ($rows as $r) {
                    if ((int) $r['qty'] > (int) $r['available_stock']) {
                        $db->rollBack();
                        return 'Stok ' . $r['name'] . ' tidak cukup (diminta ' . $r['qty'] . ', tersedia ' . $r['available_stock'] . ').';
                    }
                }
                $upd = $db->prepare('UPDATE items SET available_stock = available_stock - ? WHERE id = ?');
                foreach ($rows as $r) {
                    $upd->execute([$r['qty'], $r['item_id']]);
                }
            } elseif ($rows !== null) {
                $upd = $db->prepare('UPDATE items SET available_stock = LEAST(total_stock, available_stock + ?) WHERE id = ?');
                foreach ($rows as $r) {
                    $upd->execute([$r['qty'], $r['item_id']]);
                }
            }

            if ($isStaff && in_array($action, ['approve', 'reject'], true)) {
                $db->prepare('UPDATE loans SET status = ?, approved_by = ? WHERE id = ?')->execute([$to, $actor['id'], $loanId]);
            } elseif ($action === 'return') {
                $db->prepare(
                    'UPDATE loans SET status = ?, returned_by = ?, returned_at = NOW() WHERE id = ?'
                )->execute([$to, $actor['id'], $loanId]);
                $db->prepare(
                    'UPDATE return_confirmations SET admin_confirmed_at = NOW(), admin_id = ? WHERE id = ?'
                )->execute([$actor['id'], (int) $returnConfirmation['id']]);
            } else {
                $db->prepare('UPDATE loans SET status = ? WHERE id = ?')->execute([$to, $loanId]);
            }
            $db->commit();
            return null;
        } catch (\PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if (in_array($e->errorInfo[1] ?? 0, [1205, 1213], true)) {
                return 'Terjadi benturan proses di server. Coba lagi.';
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
