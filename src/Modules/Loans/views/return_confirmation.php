<?php use App\Core\Csrf; ?>
<div class="card">
  <h1>Konfirmasi Pengembalian #<?= (int) $loan['id'] ?></h1>
  <p>Mahasiswa: <strong><?= e($loan['user_name']) ?></strong></p>

  <?php if ($confirmation['admin_confirmed_at']): ?>
    <div class="alert ok">Pengembalian sudah diselesaikan pada <?= e($confirmation['admin_confirmed_at']) ?>.</div>
  <?php elseif ($confirmation['student_confirmed_at']): ?>
    <div class="alert ok">
      Mahasiswa sudah mengonfirmasi pada <?= e($confirmation['student_confirmed_at']) ?>.
      Kembali ke detail untuk menyelesaikan pengembalian.
    </div>
  <?php else: ?>
    <p class="muted">Minta mahasiswa memindai QR ini dengan HP, memeriksa checklist, lalu menekan persetujuan. QR berlaku sampai <?= e($confirmation['expires_at']) ?>.</p>
    <?php if (strtotime((string) $confirmation['expires_at']) <= time()): ?>
      <div class="alert error">Sesi konfirmasi ini sudah kedaluwarsa. Klik Buat QR Baru.</div>
    <?php endif; ?>

    <?php if ($hasQr): ?>
      <img class="qr-image" src="/return-confirmations/<?= (int) $confirmation['id'] ?>/qr" alt="QR konfirmasi pengembalian" width="320" height="320">
      <p><a class="btn btn-sm btn-light" href="/return-confirmations/<?= (int) $confirmation['id'] ?>/qr" target="_blank" rel="noopener">Buka QR</a></p>
    <?php else: ?>
      <div class="alert error"><?= e($qrError ?? 'QR konfirmasi belum dapat dibuat.') ?></div>
    <?php endif; ?>

    <?php if ($confirmUrl): ?>
      <details class="confirmation-link">
        <summary>Link konfirmasi</summary>
        <code><?= e($confirmUrl) ?></code>
      </details>
    <?php endif; ?>

    <form method="post" action="/loans/<?= (int) $loan['id'] ?>/return-confirm">
      <?= Csrf::field() ?>
      <button class="btn btn-light" type="submit">Buat QR Baru</button>
    </form>
  <?php endif; ?>

  <p><a class="btn btn-light" href="/loans/<?= (int) $loan['id'] ?>">Kembali ke Detail</a></p>
</div>
