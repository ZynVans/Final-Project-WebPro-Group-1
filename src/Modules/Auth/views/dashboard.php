<div class="card">
  <h1>Dashboard</h1>
  <p>Halo, <strong><?= e($user['name']) ?></strong>. Role kamu: <strong><?= e($user['role']) ?></strong>.</p>
  <?php if (in_array($user['role'], ['staff', 'admin'], true)): ?>
    <p><a href="/staff">Halaman khusus staff</a></p>
  <?php endif; ?>
</div>
