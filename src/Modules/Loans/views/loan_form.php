<?php use App\Core\Csrf; ?>
<div class="card">
  <h1>Ajukan Peminjaman</h1>
  <?php foreach ($errors as $err): ?><div class="alert error"><?= e($err) ?></div><?php endforeach; ?>

  <div class="note">
    Lab tutup pada akhir pekan dan hari libur nasional. Maksimal peminjaman 7 hari.
    <?php if ($degraded): ?>
      <br><strong>Perhatian:</strong> data hari libur tidak bisa diambil dari layanan eksternal saat ini,
      jadi sementara hanya akhir pekan yang dicek.
    <?php elseif ($upcoming): ?>
      <br>Hari libur terdekat:
      <?php $parts = []; foreach ($upcoming as $date => $name) { $parts[] = e($date) . ' (' . e($name) . ')'; } echo implode(', ', $parts); ?>
    <?php endif; ?>
  </div>

  <form method="post" action="/loans" autocomplete="off">
    <?= Csrf::field() ?>
    <div class="toolbar">
      <div>
        <label for="borrow_date">Tanggal ambil</label>
        <input type="date" id="borrow_date" name="borrow_date" value="<?= e((string) $old['borrow_date']) ?>" min="<?= e($today) ?>" required>
      </div>
      <div>
        <label for="due_date">Tanggal kembali</label>
        <input type="date" id="due_date" name="due_date" value="<?= e((string) $old['due_date']) ?>" min="<?= e($today) ?>" required>
      </div>
    </div>

    <label>Alat yang dipinjam</label>
    <table>
      <thead><tr><th>Alat</th><th>Kategori</th><th>Tersedia</th><th style="width:110px">Jumlah</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <?php $q = $old['qty'][$it['id']] ?? ''; $q = is_string($q) ? $q : ''; ?>
        <tr>
          <td><?= e($it['name']) ?></td>
          <td><?= e($it['category_name']) ?></td>
          <td><?= (int) $it['available_stock'] ?></td>
          <td><input type="number" name="qty[<?= (int) $it['id'] ?>]" value="<?= e($q) ?>" min="0" max="<?= (int) $it['available_stock'] ?>" placeholder="0"></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$items): ?><tr><td colspan="4" class="muted">Belum ada alat yang tersedia.</td></tr><?php endif; ?>
      </tbody>
    </table>

    <button class="btn" type="submit">Kirim pengajuan</button>
    <a class="btn btn-light" href="/loans">Batal</a>
  </form>
</div>
