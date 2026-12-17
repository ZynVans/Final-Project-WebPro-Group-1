<?php
$roleNames = ['mahasiswa' => 'Mahasiswa', 'admin_lab' => 'Admin Lab', 'staff' => 'Staff'];
$roleName = $roleNames[$user['role']] ?? ucfirst((string) $user['role']);
?>
<section class="dashboard-hero">
  <div class="hero-copy">
    <span class="eyebrow">LAB LOANS · DASHBOARD</span>
    <h1>Halo, <?= e($user['name']) ?> 👋</h1>
    <p>Selamat datang kembali. Pilih langkah berikutnya untuk mengelola peminjaman alat laboratorium.</p>
  </div>
  <span class="role-pill"><?= e($roleName) ?></span>
</section>

<section class="quick-grid" aria-label="Aksi cepat">
  <?php if ($user['role'] === 'mahasiswa'): ?>
    <a class="quick-card primary-card" href="/loans/create">
      <span class="quick-icon">＋</span><span class="quick-title">Ajukan peminjaman</span>
      <span class="quick-desc">Pilih alat dan tanggal peminjaman.</span><span class="quick-arrow">→</span>
    </a>
    <a class="quick-card" href="/items">
      <span class="quick-icon">▦</span><span class="quick-title">Lihat katalog alat</span>
      <span class="quick-desc">Cari alat dan cek ketersediaan stok.</span><span class="quick-arrow">→</span>
    </a>
    <a class="quick-card" href="/loans">
      <span class="quick-icon">◷</span><span class="quick-title">Peminjaman saya</span>
      <span class="quick-desc">Pantau status dan tanggal jatuh tempo.</span><span class="quick-arrow">→</span>
    </a>
  <?php else: ?>
    <a class="quick-card primary-card" href="/loans?status=pending">
      <span class="quick-icon">✓</span><span class="quick-title">Tinjau pengajuan</span>
      <span class="quick-desc">Periksa permintaan yang menunggu keputusan.</span><span class="quick-arrow">→</span>
    </a>
    <a class="quick-card" href="/loans">
      <span class="quick-icon">◷</span><span class="quick-title">Semua peminjaman</span>
      <span class="quick-desc">Lihat status pengajuan dan pengembalian alat.</span><span class="quick-arrow">→</span>
    </a>
    <a class="quick-card" href="/items">
      <span class="quick-icon">▦</span><span class="quick-title">Katalog & stok</span>
      <span class="quick-desc">Periksa ketersediaan dan kelola data alat.</span><span class="quick-arrow">→</span>
    </a>
    <?php if ($user['role'] === 'staff'): ?>
      <a class="quick-card" href="/staff/users">
        <span class="quick-icon">♙</span><span class="quick-title">Manajemen pengguna</span>
        <span class="quick-desc">Atur role mahasiswa dan admin lab.</span><span class="quick-arrow">→</span>
      </a>
    <?php endif; ?>
  <?php endif; ?>
</section>

<div class="dashboard-tip">
  <span class="tip-mark">i</span>
  <p><strong>Perlu bantuan?</strong> <?= $user['role'] === 'mahasiswa' ? 'Ajukan peminjaman dari katalog, lalu pantau perkembangannya di Peminjaman Saya.' : 'Gunakan daftar peminjaman untuk meninjau pengajuan, mencatat pengambilan, dan memproses pengembalian.' ?></p>
</div>
