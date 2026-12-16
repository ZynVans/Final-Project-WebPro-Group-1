<?php use App\Core\Csrf; ?>
<div class="card">
  <h1>Kategori</h1>
  <?php foreach ($errors as $err): ?><div class="alert error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" action="/categories" class="toolbar" autocomplete="off">
    <?= Csrf::field() ?>
    <div>
      <label for="name">Kategori baru</label>
      <input type="text" id="name" name="name" value="<?= e($old) ?>" required maxlength="100">
    </div>
    <div><button class="btn" type="submit">Tambah</button></div>
  </form>

  <table>
    <thead><tr><th>Nama</th><th>Jumlah alat</th><th>Aksi</th></tr></thead>
    <tbody>
    <?php foreach ($categories as $c): ?>
      <tr>
        <td><?= e($c['name']) ?></td>
        <td><?= (int) $c['item_count'] ?></td>
        <td class="actions">
          <a class="btn btn-sm btn-light" href="/categories/<?= (int) $c['id'] ?>/edit">Ubah</a>
          <a class="btn btn-sm btn-danger" href="/categories/<?= (int) $c['id'] ?>/delete">Hapus</a>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$categories): ?><tr><td colspan="3" class="muted">Belum ada kategori.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
