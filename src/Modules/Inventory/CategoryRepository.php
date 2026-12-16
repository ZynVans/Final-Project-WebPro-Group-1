<?php
declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Core\Database;
use PDOException;

final class CategoryRepository
{
    public static function all(): array
    {
        return Database::connection()->query(
            'SELECT c.id, c.name, COUNT(i.id) AS item_count
             FROM categories c LEFT JOIN items i ON i.category_id = c.id
             GROUP BY c.id, c.name ORDER BY c.name'
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT id, name FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function exists(int $id): bool
    {
        return self::find($id) !== null;
    }

    /** @return string|null pesan error, null jika sukses */
    public static function create(string $name): ?string
    {
        try {
            Database::connection()->prepare('INSERT INTO categories (name) VALUES (?)')->execute([$name]);
            return null;
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                return 'Nama kategori sudah dipakai.';
            }
            throw $e;
        }
    }

    public static function update(int $id, string $name): ?string
    {
        try {
            Database::connection()->prepare('UPDATE categories SET name = ? WHERE id = ?')->execute([$name, $id]);
            return null;
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                return 'Nama kategori sudah dipakai.';
            }
            throw $e;
        }
    }

    public static function delete(int $id): ?string
    {
        try {
            Database::connection()->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            return null;
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1451) {
                return 'Kategori tidak bisa dihapus karena masih dipakai oleh alat.';
            }
            throw $e;
        }
    }
}
