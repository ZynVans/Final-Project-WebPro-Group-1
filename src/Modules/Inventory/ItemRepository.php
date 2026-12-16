<?php
declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Core\Database;
use PDO;
use PDOException;

final class ItemRepository
{
    public static function paginate(string $q, ?int $categoryId, int $page, int $perPage): array
    {
        $db = Database::connection();
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = 'i.name LIKE :q';
            $params[':q'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        if ($categoryId !== null) {
            $where[] = 'i.category_id = :c';
            $params[':c'] = $categoryId;
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $count = $db->prepare("SELECT COUNT(*) FROM items i $w");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min(max(1, $page), $pages);

        $stmt = $db->prepare(
            "SELECT i.id, i.name, i.total_stock, i.available_stock, c.name AS category_name
             FROM items i JOIN categories c ON c.id = i.category_id
             $w ORDER BY i.name LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, category_id, name, total_stock, available_stock FROM items WHERE id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function create(int $categoryId, string $name, int $totalStock): void
    {
        Database::connection()->prepare(
            'INSERT INTO items (category_id, name, total_stock, available_stock) VALUES (?, ?, ?, ?)'
        )->execute([$categoryId, $name, $totalStock, $totalStock]);
    }

    /**
     * Stok tersedia menyesuaikan selisih total stok, dalam transaksi dengan row lock.
     * @return string|null pesan error, null jika sukses
     */
    public static function update(int $id, int $categoryId, string $name, int $newTotal): ?string
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT total_stock, available_stock FROM items WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                $db->rollBack();
                return 'Alat tidak ditemukan.';
            }
            $borrowed = (int) $row['total_stock'] - (int) $row['available_stock'];
            $newAvailable = (int) $row['available_stock'] + ($newTotal - (int) $row['total_stock']);
            if ($newAvailable < 0) {
                $db->rollBack();
                return "Total stok tidak boleh lebih kecil dari jumlah yang sedang dipinjam ($borrowed).";
            }
            $db->prepare(
                'UPDATE items SET category_id = ?, name = ?, total_stock = ?, available_stock = ? WHERE id = ?'
            )->execute([$categoryId, $name, $newTotal, $newAvailable, $id]);
            $db->commit();
            return null;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function delete(int $id): ?string
    {
        try {
            Database::connection()->prepare('DELETE FROM items WHERE id = ?')->execute([$id]);
            return null;
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1451) {
                return 'Alat tidak bisa dihapus karena sudah punya riwayat peminjaman.';
            }
            throw $e;
        }
    }
}
