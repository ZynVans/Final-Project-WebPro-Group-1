<?php use App\Core\Csrf; ?>
<div class="card">
  <h1><?= e($heading) ?></h1>
  <?php foreach ($errors as $err): ?><div class="alert error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" action="<?= e($action) ?>" autocomplete="off">
    <?= Csrf::field() ?>
    <label for="name">Nama alat</label>
    <input type="text" id="name" name="name" value="<?= e((string) $item['name']) ?>" required maxlength="150">

    <label for="category_id">Kategori</label>
    <select id="category_id" name="category_id" required>
      <option value="">Pilih kategori</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= (int) $c['id'] ?>" <?= (string) $item['category_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>

    <label for="total_stock">Total stok</label>
    <input type="number" id="total_stock" name="total_stock" value="<?= e((string) $item['total_stock']) ?>" min="0" max="999999" required>

    <button class="btn" type="submit">Simpan</button>
    <a class="btn btn-light" href="/items">Batal</a>
  </form>
</div>
