<?php use App\Core\Csrf; ?>
<div class="card">
  <h1>Ubah Kategori</h1>
  <?php foreach ($errors as $err): ?><div class="alert error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" action="/categories/<?= (int) $cat['id'] ?>/update" autocomplete="off">
    <?= Csrf::field() ?>
    <label for="name">Nama kategori</label>
    <input type="text" id="name" name="name" value="<?= e($cat['name']) ?>" required maxlength="100">
    <button class="btn" type="submit">Simpan</button>
    <a class="btn btn-light" href="/categories">Batal</a>
  </form>
</div>
