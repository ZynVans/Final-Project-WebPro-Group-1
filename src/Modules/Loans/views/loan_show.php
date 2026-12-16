<div class="card">
  <div class="head">
    <h1>Peminjaman #<?= (int) $loan['id'] ?></h1>
    <?php $status = $loan['status']; $due = $loan['due_date']; require __DIR__ . '/status.php'; ?>
  </div>
  <p>Peminjam: <strong><?= e($loan['user_name']) ?></strong></p>
  <p>Tanggal ambil: <strong><?= e($loan['borrow_date']) ?></strong> &middot; Jatuh tempo: <strong><?= e($loan['due_date']) ?></strong></p>
  <table>
    <thead><tr><th>Alat</th><th>Jumlah</th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): ?>
      <tr><td><?= e($it['name']) ?></td><td><?= (int) $it['qty'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p><a class="btn btn-light" href="/loans">Kembali</a></p>
</div>
