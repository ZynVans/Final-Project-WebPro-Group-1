<?php
use App\Core\{Auth, Csrf};
$user  = Auth::user();
$flash = pull_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
  <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
<header class="topbar">
  <a class="brand" href="/">Lab Loans</a>
  <nav>
    <?php if ($user): ?>
      <a href="/items">Alat</a>
      <a href="/loans">Peminjaman</a>
      <?php if (in_array($user['role'], ['admin_lab', 'staff'], true)): ?>
        <a href="/categories">Kategori</a>
        <a href="/loans/scan">Scan QR</a>
      <?php endif; ?>
      <?php if ($user['role'] === 'staff'): ?>
        <a href="/staff/users">Pengguna</a>
      <?php endif; ?>
      <span class="who"><?= e($user['name']) ?> (<?= e($user['role']) ?>)</span>
      <form method="post" action="/logout" class="inline">
        <?= Csrf::field() ?>
        <button type="submit" class="link">Logout</button>
      </form>
    <?php else: ?>
      <a href="/login">Login</a>
      <a href="/register">Register</a>
    <?php endif; ?>
  </nav>
</header>
<main class="container">
  <?php if ($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div><?php endif; ?>
  <?= $content ?>
</main>
<footer class="footer">Final Project WebPro - Group 1</footer>
</body>
</html>
