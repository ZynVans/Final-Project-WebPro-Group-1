<?php use App\Core\Csrf; ?>
<div class="card">
  <h1>Login</h1>
  <?php if (!empty($flash)): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
  <?php foreach ($errors ?? [] as $err): ?><div class="alert error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" action="/login" autocomplete="off">
    <?= Csrf::field() ?>
    <label for="email">Email</label>
    <input type="email" id="email" name="email" value="<?= e($old['email'] ?? '') ?>" required>
    <label for="password">Password</label>
    <input type="password" id="password" name="password" required>
    <button class="btn" type="submit">Masuk</button>
  </form>
  <p>Belum punya akun? <a href="/register">Register</a></p>
</div>
