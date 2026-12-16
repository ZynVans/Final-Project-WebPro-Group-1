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

    /** Mahasiswa hanya melihat miliknya; staff/admin melihat semua. */
    public static function listFor(array $user): array
    {
        $sql = 'SELECT l.id, l.status, l.borrow_date, l.due_date, u.name AS user_name,
                       (SELECT COALESCE(SUM(qty), 0) FROM loan_items WHERE loan_id = l.id) AS total_qty
                FROM loans l JOIN users u ON u.id = l.user_id';
        $db = Database::connection();
        if (in_array($user['role'], ['staff', 'admin'], true)) {
            return $db->query("$sql ORDER BY l.id DESC LIMIT 100")->fetchAll();
        }
        $stmt = $db->prepare("$sql WHERE l.user_id = ? ORDER BY l.id DESC LIMIT 100");
        $stmt->execute([$user['id']]);
        return $stmt->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.id, l.user_id, l.status, l.borrow_date, l.due_date, u.name AS user_name
             FROM loans l JOIN users u ON u.id = l.user_id WHERE l.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function itemsOf(int $loanId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT i.name, li.qty FROM loan_items li JOIN items i ON i.id = li.item_id WHERE li.loan_id = ? ORDER BY i.name'
        );
        $stmt->execute([$loanId]);
        return $stmt->fetchAll();
    }
}
