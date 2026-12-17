<?php use App\Core\Csrf; ?>
<div class="card">
  <h1>Scan QR Peminjaman</h1>
  <p class="muted">Scan hanya membuka detail peminjaman. Pengambilan atau pengembalian tetap dikonfirmasi dari halaman detail.</p>

  <?php foreach ($errors as $error): ?>
    <div class="alert error"><?= e($error) ?></div>
  <?php endforeach; ?>

  <div id="qr-reader" class="scanner-reader"></div>
  <div class="actions">
    <button class="btn" id="start-scan" type="button">Aktifkan Kamera</button>
    <button class="btn btn-light" id="stop-scan" type="button" disabled>Matikan Kamera</button>
  </div>
  <p id="scan-status" class="muted">Kamera belum aktif. Kamu juga dapat memakai kode manual.</p>

  <form method="post" action="/loans/scan" id="scan-form">
    <?= Csrf::field() ?>
    <label for="code">Hasil scan atau kode peminjaman</label>
    <input type="text" id="code" name="code" value="<?= e($oldCode) ?>" maxlength="200" placeholder="Contoh: LL-00045" required>
    <button class="btn" type="submit">Buka Peminjaman</button>
  </form>
</div>

<script src="/assets/js/html5-qrcode.min.js"></script>
<script src="/assets/js/scanner.js"></script>
