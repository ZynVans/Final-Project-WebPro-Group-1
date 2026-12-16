<div class="card">
  <div class="head">
    <h1>Peminjaman</h1>
    <?php if ($isStudent): ?><a class="btn" href="/loans/create">+ Ajukan Peminjaman</a><?php endif; ?>
  </div>
  <table>
    <thead>
      <tr><th>#</th><?php if ($isStaff): ?><th>Peminjam</th><?php endif; ?><th>Tanggal ambil</th><th>Jatuh tempo</th><th>Jumlah alat</th><th>Status</th><th></th></tr>
    </thead>
    <tbody>
    <?php foreach ($loans as $l): ?>
      <tr>
        <td><?= (int) $l['id'] ?></td>
        <?php if ($isStaff): ?><td><?= e($l['user_name']) ?></td><?php endif; ?>
        <td><?= e($l['borrow_date']) ?></td>
        <td><?= e($l['due_date']) ?></td>
        <td><?= (int) $l['total_qty'] ?></td>
        <td><?php $status = $l['status']; $due = $l['due_date']; require __DIR__ . '/status.php'; ?></td>
        <td><a class="btn btn-sm btn-light" href="/loans/<?= (int) $l['id'] ?>">Detail</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$loans): ?><tr><td colspan="7" class="muted">Belum ada peminjaman.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
