<div class="card">
  <h1>Dashboard</h1>
  <p>Halo, <strong><?= e($user['name']) ?></strong>. Role kamu: <strong><?= e($user['role']) ?></strong>.</p>
  <p><a href="/items">Lihat katalog alat</a> | <a href="/loans">Peminjaman</a></p>
  <?php if (in_array($user['role'], ['admin_lab', 'staff'], true)): ?>
    <p><a href="/categories">Kelola kategori</a></p>
  <?php endif; ?>
  <?php if ($user['role'] === 'staff'): ?>
    <p><a href="/staff/users">Kelola pengguna</a></p>
  <?php endif; ?>
</div>
