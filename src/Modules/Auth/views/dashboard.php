<div class="card">
  <h1>Dashboard</h1>
  <p>Halo, <strong><?= e($user['name']) ?></strong>. Role kamu: <strong><?= e($user['role']) ?></strong>.</p>
  <p><a href="/items">Lihat katalog alat</a> | <a href="/loans">Peminjaman</a></p>
  <?php if (in_array($user['role'], ['staff', 'admin'], true)): ?>
    <p><a href="/categories">Kelola kategori</a> | <a href="/staff">Halaman khusus staff</a></p>
  <?php endif; ?>
</div>
