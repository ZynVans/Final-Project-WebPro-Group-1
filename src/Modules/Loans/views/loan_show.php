<?php
use App\Core\Csrf;
$btn = static function (string $action, string $label, string $class = '') use ($loan): string {
    return '<form method="post" action="/loans/' . (int) $loan['id'] . '/' . $action . '" class="inline">'
        . Csrf::field()
        . '<button class="btn btn-sm ' . $class . '" type="submit">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</button></form>';
};
$st = $loan['status'];
?>
<div class="card">
  <div class="head">
    <h1>Peminjaman #<?= (int) $loan['id'] ?></h1>
    <?php $status = $loan['status']; $due = $loan['due_date']; require __DIR__ . '/status.php'; ?>
  </div>
  <p>Peminjam: <strong><?= e($loan['user_name']) ?></strong></p>
  <p>Tanggal ambil: <strong><?= e($loan['borrow_date']) ?></strong> &middot; Jatuh tempo: <strong><?= e($loan['due_date']) ?></strong></p>
  <?php if (!empty($loan['approver_name'])): ?>
    <p class="muted">Diproses oleh: <?= e($loan['approver_name']) ?></p>
  <?php endif; ?>
  <?php if (!empty($loan['returned_at'])): ?>
    <p class="muted">Dikembalikan oleh: <?= e($loan['returner_name'] ?? '-') ?> pada <?= e($loan['returned_at']) ?></p>
  <?php endif; ?>

  <table>
    <thead><tr><th>Alat</th><th>Jumlah</th><?php if ($isStaff && $st === 'pending'): ?><th>Stok tersedia saat ini</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($items as $it): ?>
      <tr>
        <td><?= e($it['name']) ?></td>
        <td><?= (int) $it['qty'] ?></td>
        <?php if ($isStaff && $st === 'pending'): ?>
          <td><?= (int) $it['available_stock'] ?><?= (int) $it['qty'] > (int) $it['available_stock'] ? ' <span class="badge late">kurang</span>' : '' ?></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php if (in_array($st, ['approved', 'borrowed'], true)): ?>
    <hr>
    <h2>QR Peminjaman</h2>
    <p>Kode manual: <strong><?= e($loanCode) ?></strong></p>
    <?php if ($hasQr): ?>
      <img class="qr-image" src="/loans/<?= (int) $loan['id'] ?>/qr" alt="QR peminjaman <?= (int) $loan['id'] ?>" width="320" height="320">
      <p><a class="btn btn-sm btn-light" href="/loans/<?= (int) $loan['id'] ?>/qr" target="_blank" rel="noopener">Buka QR</a></p>
    <?php else: ?>
      <div class="note"><?= e($qrError ?? 'QR belum tersedia. Kode manual tetap dapat digunakan.') ?></div>
    <?php endif; ?>
  <?php endif; ?>

  <?php if ($isStaff && $st === 'borrowed'): ?>
    <hr>
    <h2>Checklist Pengembalian</h2>
    <p class="muted">Isi jumlah fisik yang benar-benar kembali. Penyelesaian hanya dapat dilakukan jika seluruh jumlah sesuai.</p>
    <form method="post" action="/loans/<?= (int) $loan['id'] ?>/return-check">
      <?= Csrf::field() ?>
      <table>
        <thead><tr><th>Alat</th><th>Dipinjam</th><th>Jumlah kembali</th><th>Pemeriksaan</th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td><?= e($it['name']) ?></td>
            <td><?= (int) $it['qty'] ?></td>
            <td>
              <input type="number" name="returned_qty[<?= (int) $it['item_id'] ?>]" value="<?= (int) $it['returned_qty'] ?>" min="0" max="<?= (int) $it['qty'] ?>" required>
            </td>
            <td>
              <?php if ($it['checked_at']): ?>
                <?= e($it['checked_at']) ?><br>
                <small class="muted">oleh <?= e($it['checked_by_name'] ?? '-') ?></small>
              <?php else: ?>
                <span class="muted">Belum diperiksa</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <button class="btn" type="submit">Simpan Checklist</button>
    </form>
    <div class="note">
      <?= $returnReady
          ? 'Checklist sudah lengkap. Lanjutkan dengan meminta konfirmasi mahasiswa.'
          : 'Permintaan konfirmasi akan tersedia setelah semua barang diperiksa dan jumlahnya sesuai.' ?>
    </div>
  <?php endif; ?>

  <div class="actions" style="margin-top:16px">
    <?php if ($isStaff && $st === 'pending'): ?>
      <?= $btn('approve', 'Setujui') ?>
      <?= $btn('reject', 'Tolak', 'btn-danger') ?>
    <?php endif; ?>
    <?php if ($isStaff && $st === 'approved'): ?>
      <?= $btn('borrow', 'Tandai sudah diambil') ?>
    <?php endif; ?>
    <?php if ($isStaff && $st === 'borrowed' && $returnReady && !$returnConfirmation): ?>
      <?= $btn('return-confirm', 'Minta Konfirmasi Mahasiswa') ?>
    <?php endif; ?>
    <?php if ($isStaff && $st === 'borrowed' && $returnReady && $returnConfirmation && !$returnConfirmation['student_confirmed_at']): ?>
      <a class="btn btn-sm" href="/loans/<?= (int) $loan['id'] ?>/return-confirmation">Lihat QR Konfirmasi</a>
    <?php endif; ?>
    <?php if ($isStaff && $st === 'borrowed' && $returnReady && $returnConfirmation && $returnConfirmation['student_confirmed_at'] && !$returnConfirmation['admin_confirmed_at']): ?>
      <?= $btn('return', 'Selesaikan Pengembalian') ?>
    <?php endif; ?>
    <?php if (($isStaff && in_array($st, ['pending', 'approved'], true)) || (!$isStaff && $isOwner && $st === 'pending')): ?>
      <?= $btn('cancel', $isStaff ? 'Batalkan' : 'Batalkan pengajuan', 'btn-light') ?>
    <?php endif; ?>
    <a class="btn btn-sm btn-light" href="/loans">Kembali</a>
  </div>

  <?php if ($returnConfirmation && $returnConfirmation['student_confirmed_at']): ?>
    <p class="muted">Konfirmasi mahasiswa diberikan pada <?= e($returnConfirmation['student_confirmed_at']) ?>.</p>
  <?php endif; ?>
</div>
