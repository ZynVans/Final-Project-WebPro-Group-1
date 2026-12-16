<?php use App\Core\Csrf; ?>
<div class="card">
  <h1>Manajemen Pengguna</h1>
  <p class="muted">Staff dapat menjadikan mahasiswa sebagai Admin Lab dan menurunkannya kembali.</p>

  <table>
    <thead>
      <tr><th>Nama</th><th>Email</th><th>Role</th><th>Aksi</th></tr>
    </thead>
    <tbody>
    <?php foreach ($users as $row): ?>
      <tr>
        <td><?= e($row['name']) ?></td>
        <td><?= e($row['email']) ?></td>
        <td><span class="badge"><?= e($row['role']) ?></span></td>
        <td>
          <?php if ($row['role'] === 'mahasiswa'): ?>
            <form method="post" action="/staff/users/<?= (int) $row['id'] ?>/admin-lab">
              <?= Csrf::field() ?>
              <button class="btn btn-sm" type="submit">Jadikan Admin Lab</button>
            </form>
          <?php elseif ($row['role'] === 'admin_lab'): ?>
            <form method="post" action="/staff/users/<?= (int) $row['id'] ?>/mahasiswa">
              <?= Csrf::field() ?>
              <button class="btn btn-sm btn-light" type="submit">Turunkan ke Mahasiswa</button>
            </form>
          <?php else: ?>
            <span class="muted">-</span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$users): ?>
      <tr><td colspan="4" class="muted">Belum ada pengguna.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>

  <div class="note">Setelah role diubah, pengguna perlu logout dan login kembali.</div>
</div>
