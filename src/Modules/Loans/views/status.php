<?php
$labels = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'borrowed' => 'Dipinjam',
           'returned' => 'Dikembalikan', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];
$late = $status === 'borrowed' && $due < $today;
?>
<span class="badge <?= $late ? 'late' : e($status) ?>"><?= $late ? 'Terlambat' : e($labels[$status] ?? $status) ?></span>
