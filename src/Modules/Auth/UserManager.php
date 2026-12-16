<?php
declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Database;

final class UserManager
{
    public static function all(): array
    {
        return Database::connection()->query(
            'SELECT id, name, email, role FROM users ORDER BY id'
        )->fetchAll();
    }

    /** @return string|null pesan error, null jika berhasil */
    public static function promoteToAdminLab(int $userId): ?string
    {
        if ($userId <= 0) {
            return 'Pengguna tidak valid.';
        }

        $db = Database::connection();
        $stmt = $db->prepare(
            "UPDATE users SET role = 'admin_lab' WHERE id = ? AND role = 'mahasiswa'"
        );
        $stmt->execute([$userId]);

        if ($stmt->rowCount() === 1) {
            return null;
        }

        $stmt = $db->prepare('SELECT role FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            return 'Pengguna tidak ditemukan.';
        }
        if ($user['role'] === 'admin_lab') {
            return 'Pengguna tersebut sudah menjadi Admin Lab.';
        }
        return 'Hanya mahasiswa yang dapat dijadikan Admin Lab.';
    }

    /** @return string|null pesan error, null jika berhasil */
    public static function demoteToMahasiswa(int $userId): ?string
    {
        if ($userId <= 0) {
            return 'Pengguna tidak valid.';
        }

        $db = Database::connection();
        $stmt = $db->prepare(
            "UPDATE users SET role = 'mahasiswa' WHERE id = ? AND role = 'admin_lab'"
        );
        $stmt->execute([$userId]);

        if ($stmt->rowCount() === 1) {
            return null;
        }

        $stmt = $db->prepare('SELECT role FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            return 'Pengguna tidak ditemukan.';
        }
        if ($user['role'] === 'mahasiswa') {
            return 'Pengguna tersebut sudah menjadi mahasiswa.';
        }
        return 'Hanya Admin Lab yang dapat diturunkan menjadi mahasiswa.';
    }
}
