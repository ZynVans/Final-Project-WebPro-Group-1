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

  <div class="actions" style="margin-top:16px">
    <?php if ($isStaff && $st === 'pending'): ?>
      <?= $btn('approve', 'Setujui') ?>
      <?= $btn('reject', 'Tolak', 'btn-danger') ?>
    <?php endif; ?>
    <?php if ($isStaff && $st === 'approved'): ?>
      <?= $btn('borrow', 'Tandai sudah diambil') ?>
    <?php endif; ?>
    <?php if ($isStaff && $st === 'borrowed'): ?>
      <?= $btn('return', 'Tandai sudah dikembalikan') ?>
    <?php endif; ?>
    <?php if (($isStaff && in_array($st, ['pending', 'approved'], true)) || (!$isStaff && $isOwner && $st === 'pending')): ?>
      <?= $btn('cancel', $isStaff ? 'Batalkan' : 'Batalkan pengajuan', 'btn-light') ?>
    <?php endif; ?>
    <a class="btn btn-sm btn-light" href="/loans">Kembali</a>
  </div>
</div>
