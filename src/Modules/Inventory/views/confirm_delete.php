<?php use App\Core\Csrf; ?>
<div class="card">
  <h1>Konfirmasi hapus</h1>
  <p>Yakin ingin menghapus <strong><?= e($label) ?></strong>? Tindakan ini tidak bisa dibatalkan.</p>
  <form method="post" action="<?= e($action) ?>">
    <?= Csrf::field() ?>
    <button class="btn btn-danger" type="submit">Ya, hapus</button>
    <a class="btn btn-light" href="<?= e($back) ?>">Batal</a>
  </form>
</div>
