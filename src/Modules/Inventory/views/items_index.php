<?php
use App\Core\Csrf;
$qs = static fn (int $p): string => '/items?' . http_build_query(array_filter(
    ['q' => $q, 'category' => $cat, 'page' => $p],
    static fn ($v) => $v !== null && $v !== ''
));
?>
<div class="card">
  <div class="head">
    <h1>Katalog Alat</h1>
    <?php if ($canEdit): ?><a class="btn" href="/items/create">+ Tambah Alat</a><?php endif; ?>
  </div>

  <form method="get" action="/items" class="toolbar">
    <div>
      <label for="q">Cari nama alat</label>
      <input type="text" id="q" name="q" value="<?= e($q) ?>" maxlength="100">
    </div>
    <div>
      <label for="category">Kategori</label>
      <select id="category" name="category">
        <option value="">Semua</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= $cat === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div><button class="btn" type="submit">Filter</button></div>
  </form>

  <p class="muted"><?= (int) $total ?> alat ditemukan.</p>

  <table>
    <thead>
      <tr><th>Nama</th><th>Kategori</th><th>Tersedia</th><th>Total</th><?php if ($canEdit): ?><th>Aksi</th><?php endif; ?></tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e($r['name']) ?></td>
        <td><?= e($r['category_name']) ?></td>
        <td><?= (int) $r['available_stock'] ?></td>
        <td><?= (int) $r['total_stock'] ?></td>
        <?php if ($canEdit): ?>
        <td class="actions">
          <a class="btn btn-sm btn-light" href="/items/<?= (int) $r['id'] ?>/edit">Ubah</a>
          <a class="btn btn-sm btn-danger" href="/items/<?= (int) $r['id'] ?>/delete">Hapus</a>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted">Tidak ada data.</td></tr><?php endif; ?>
    </tbody>
  </table>

  <?php if ($pages > 1): ?>
  <div class="pagination">
    <?php for ($p = 1; $p <= $pages; $p++): ?>
      <?php if ($p === $page): ?><span class="current"><?= $p ?></span>
      <?php else: ?><a href="<?= e($qs($p)) ?>"><?= $p ?></a><?php endif; ?>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>
