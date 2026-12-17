<?php use App\Core\Csrf; ?>
<div class="card">
  <h1>Konfirmasi Pengembalian</h1>
  <p>Peminjaman <strong>#<?= (int) $loan['id'] ?></strong> atas nama <strong><?= e($loan['user_name']) ?></strong>.</p>

  <table>
    <thead><tr><th>Alat</th><th>Dipinjam</th><th>Dikembalikan</th></tr></thead>
    <tbody>
    <?php foreach ($items as $item): ?>
      <tr>
        <td><?= e($item['name']) ?></td>
        <td><?= (int) $item['qty'] ?></td>
        <td><?= (int) $item['returned_qty'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($confirmation['student_confirmed_at']): ?>
    <div class="alert ok">Kamu sudah mengonfirmasi pengembalian ini pada <?= e($confirmation['student_confirmed_at']) ?>.</div>
    <p><a class="btn" href="/loans/<?= (int) $loan['id'] ?>">Lihat Detail Peminjaman</a></p>
  <?php else: ?>
    <div class="note">
      Hanya konfirmasi jika kamu hadir dan jumlah barang di atas sudah sesuai dengan kondisi pengembalian.
      Sesi ini berlaku sampai <?= e($confirmation['expires_at']) ?>.
    </div>
    <form method="post" action="/returns/confirm">
      <?= Csrf::field() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <button class="btn" type="submit">Saya Hadir dan Setuju dengan Pengembalian Ini</button>
    </form>
  <?php endif; ?>
</div>
