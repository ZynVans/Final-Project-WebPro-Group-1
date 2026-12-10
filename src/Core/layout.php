<?php
use App\Core\{Auth, Csrf};
$user = Auth::user();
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
  <?= $content ?>
</main>
<footer class="footer">Final Project WebPro - Group 1</footer>
</body>
</html>
