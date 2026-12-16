<?php
declare(strict_types=1);

use App\Core\{Auth, Csrf, View};
use App\Modules\Loans\{BusinessCalendar, HolidayService, LoanRepository, EmailNotifier};

/** @var \App\Core\Router $router */

if (!function_exists('loan_post')) {
    function loan_post(string $key): string
    {
        $v = $_POST[$key] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    function loan_parse_date(string $s): ?DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        return ($d && $d->format('Y-m-d') === $s) ? $d : null;
    }

    /** @return array{cal: BusinessCalendar, holidays: array, degraded: bool} */
    function loan_calendar(DateTimeImmutable $today): array
    {
        $year = (int) $today->format('Y');
        $res  = HolidayService::load([$year, $year + 1]);
        return ['cal' => new BusinessCalendar($res['holidays']), 'holidays' => $res['holidays'], 'degraded' => $res['degraded']];
    }

    function loan_render_form(array $old, array $errors, int $status = 200): void
    {
        $today = new DateTimeImmutable('today');
        $c = loan_calendar($today);
        if (!isset($old['borrow_date'])) {
            $borrow = $c['cal']->nextOpenDay($today->modify('+1 day'));
            $old['borrow_date'] = $borrow->format('Y-m-d');
            // Saran: 3 hari kerja, tapi tidak melewati batas 7 hari (mundur ke hari buka terakhir).
            $due   = $c['cal']->addBusinessDays($borrow, 3);
            $limit = $borrow->modify('+7 days');
            while ($due > $limit || !$c['cal']->isOpen($due)) {
                $due = $due->modify('-1 day');
            }
            $old['due_date']    = $due->format('Y-m-d');
            $old['qty']         = [];
        }
        http_response_code($status);
        View::render('Modules/Loans/views/loan_form', [
            'old' => $old, 'errors' => $errors,
            'items' => LoanRepository::availableItems(),
            'upcoming' => $c['cal']->upcoming($today, 5),
            'degraded' => $c['degraded'],
            'today' => $today->format('Y-m-d'),
        ], 'Ajukan Peminjaman');
    }
}

$router->get('/loans', function () {
    Auth::requireLogin();
    $user = Auth::user();
    $status = $_GET['status'] ?? '';
    $status = is_string($status) && in_array($status, ['pending', 'approved', 'borrowed', 'returned', 'rejected', 'cancelled'], true) ? $status : null;
    View::render('Modules/Loans/views/loans_index', [
        'loans' => LoanRepository::listFor($user, $status),
        'status' => $status,
        'isStaff' => in_array($user['role'], ['admin_lab', 'staff'], true),
        'isStudent' => $user['role'] === 'mahasiswa',
        'today' => (new DateTimeImmutable('today'))->format('Y-m-d'),
    ], 'Peminjaman');
});

$router->get('/loans/create', function () {
    Auth::requireRole('mahasiswa');
    loan_render_form([], []);
});

$router->post('/loans', function () {
    Auth::requireRole('mahasiswa');
    Csrf::verify();
    $user  = Auth::user();
    $today = new DateTimeImmutable('today');
    $c     = loan_calendar($today);
    $cal   = $c['cal'];
    $errors = [];

    $borrowS = loan_post('borrow_date');
    $dueS    = loan_post('due_date');
    $borrow  = loan_parse_date($borrowS);
    $due     = loan_parse_date($dueS);

    if (LoanRepository::hasOverdue($user['id'], $today->format('Y-m-d'))) {
        $errors[] = 'Kamu masih punya peminjaman yang melewati jatuh tempo. Kembalikan dulu sebelum mengajukan yang baru.';
    }

    if (!$borrow) {
        $errors[] = 'Tanggal ambil tidak valid.';
    } elseif ($borrow < $today) {
        $errors[] = 'Tanggal ambil tidak boleh di masa lalu.';
    } elseif ($borrow > $today->modify('+30 days')) {
        $errors[] = 'Tanggal ambil maksimal 30 hari ke depan.';
    } elseif ($r = $cal->closedReason($borrow)) {
        $errors[] = "Tanggal ambil jatuh pada $r. Lab tutup, pilih tanggal lain.";
    }

    if (!$due) {
        $errors[] = 'Tanggal kembali tidak valid.';
    } elseif ($borrow && $due <= $borrow) {
        $errors[] = 'Tanggal kembali harus setelah tanggal ambil.';
    } elseif ($borrow && $due > $borrow->modify('+7 days')) {
        $errors[] = 'Durasi peminjaman maksimal 7 hari.';
    } elseif ($due > $today->modify('+60 days')) {
        $errors[] = 'Tanggal kembali terlalu jauh.';
    } elseif ($r = $cal->closedReason($due)) {
        $errors[] = "Tanggal kembali jatuh pada $r. Lab tutup, pilih tanggal lain.";
    }

    $items = [];
    $rawQty = $_POST['qty'] ?? [];
    if (is_array($rawQty)) {
        foreach ($rawQty as $id => $q) {
            if (is_string($q) && ctype_digit((string) $id) && ctype_digit($q) && strlen($q) <= 4 && (int) $q > 0) {
                $items[(int) $id] = (int) $q;
            }
        }
    }
    if (!$items) {
        $errors[] = 'Pilih minimal satu alat dengan jumlah lebih dari 0.';
    } elseif (count($items) > 10) {
        $errors[] = 'Maksimal 10 jenis alat dalam satu pengajuan.';
    }

    $old = ['borrow_date' => $borrowS, 'due_date' => $dueS, 'qty' => $rawQty];
    if ($errors) {
        loan_render_form($old, $errors, 422);
        return;
    }

    $result = LoanRepository::create($user['id'], $borrow->format('Y-m-d'), $due->format('Y-m-d'), $items);
    if (isset($result['error'])) {
        loan_render_form($old, [$result['error']], 422);
        return;
    }
    EmailNotifier::newRequest((int) $result['id']);
    flash('Pengajuan peminjaman berhasil dikirim. Menunggu persetujuan staff.');
    redirect('/loans/' . $result['id']);
});

$router->get('/loans/{id}', function (string $id) {
    Auth::requireLogin();
    if (!ctype_digit($id) || strlen($id) > 10) {
        abort(404, '404 Not Found');
    }
    $loan = LoanRepository::find((int) $id) ?? abort(404, '404 Not Found');
    $user = Auth::user();
    $isStaff = in_array($user['role'], ['admin_lab', 'staff'], true);
    if (!$isStaff && (int) $loan['user_id'] !== (int) $user['id']) {
        abort(403, '403 Forbidden');
    }
    View::render('Modules/Loans/views/loan_show', [
        'loan' => $loan,
        'isStaff' => $isStaff,
        'isOwner' => (int) $loan['user_id'] === (int) $user['id'],
        'items' => LoanRepository::itemsOf((int) $loan['id']),
        'today' => (new DateTimeImmutable('today'))->format('Y-m-d'),
    ], 'Detail Peminjaman');
});


$loanMessages = [
    'approve' => 'Peminjaman disetujui. Stok alat sudah dipesan.',
    'reject'  => 'Peminjaman ditolak.',
    'borrow'  => 'Alat ditandai sudah diambil.',
    'return'  => 'Alat ditandai sudah dikembalikan. Stok bertambah kembali.',
    'cancel'  => 'Peminjaman dibatalkan.',
];
foreach ($loanMessages as $action => $okMessage) {
    $router->post('/loans/{id}/' . $action, function (string $id) use ($action, $okMessage) {
        Auth::requireLogin();
        $user = Auth::user();
        $isStaff = in_array($user['role'], ['admin_lab', 'staff'], true);
        if ($action !== 'cancel' && !$isStaff) {
            abort(403, '403 Forbidden');
        }
        Csrf::verify();
        if (!ctype_digit($id) || strlen($id) > 10) {
            abort(404, '404 Not Found');
        }
        $loan = LoanRepository::find((int) $id) ?? abort(404, '404 Not Found');
        if (!$isStaff && (int) $loan['user_id'] !== (int) $user['id']) {
            abort(403, '403 Forbidden');
        }
        $error = LoanRepository::changeStatus((int) $loan['id'], $action, $user);
        if (!$error && in_array($action, ['approve', 'reject'], true)) {
            EmailNotifier::studentStatus((int) $loan['id'], $action === 'approve' ? 'approved' : 'rejected');
        }
        $error ? flash($error, 'error') : flash($okMessage);
        redirect('/loans/' . $loan['id']);
    });
}
