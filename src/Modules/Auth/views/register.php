<?php use App\Core\Csrf; ?>
<div class="card">
  <h1>Register</h1>
  <?php foreach ($errors ?? [] as $err): ?><div class="alert error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" action="/register" autocomplete="off">
    <?= Csrf::field() ?>
    <label for="name">Nama</label>
    <input type="text" id="name" name="name" value="<?= e($old['name'] ?? '') ?>" required maxlength="100">
    <label for="email">Email</label>
    <input type="email" id="email" name="email" value="<?= e($old['email'] ?? '') ?>" required maxlength="150">
    <label for="password">Password (minimal 8 karakter)</label>
    <input type="password" id="password" name="password" required minlength="8">
    <label for="password2">Ulangi password</label>
    <input type="password" id="password2" name="password2" required minlength="8">
    <button class="btn" type="submit">Daftar</button>
  </form>
  <p>Sudah punya akun? <a href="/login">Login</a></p>
</div>
