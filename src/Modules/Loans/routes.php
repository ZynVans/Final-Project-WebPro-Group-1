<?php
declare(strict_types=1);

use App\Core\{Auth, Csrf, View};
use App\Modules\Loans\{BusinessCalendar, HolidayService, LoanRepository, QrService, ReturnConfirmationService, EmailNotifier};

/** @var \App\Core\Router $router */

if (!function_exists('loan_post')) {
    function loan_post(string $key): string
    {
        $v = $_POST[$key] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    function loan_return_ready(array $items): bool
    {
        if (!$items) {
            return false;
        }
        foreach ($items as $item) {
            if ($item['checked_at'] === null || (int) $item['returned_qty'] !== (int) $item['qty']) {
                return false;
            }
        }
        return true;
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

$router->get('/loans/scan', function () {
    Auth::requireRole('admin_lab', 'staff');
    View::render('Modules/Loans/views/scan', [
        'errors' => [],
        'oldCode' => '',
    ], 'Scan QR Peminjaman');
});

$router->post('/loans/scan', function () {
    Auth::requireRole('admin_lab', 'staff');
    Csrf::verify();

    $code = loan_post('code');
    $result = QrService::resolve($code);
    if ($result['error'] !== null) {
        http_response_code(422);
        View::render('Modules/Loans/views/scan', [
            'errors' => [$result['error']],
            'oldCode' => $code,
        ], 'Scan QR Peminjaman');
        return;
    }

    redirect('/loans/' . $result['loan']['id']);
});

$router->get('/loans/{id}/qr', function (string $id) {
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
    if (!in_array($loan['status'], ['approved', 'borrowed'], true)) {
        abort(404, 'QR belum tersedia.');
    }

    $path = QrService::imagePathForLoan((int) $id);
    if ($path === null) {
        abort(404, 'QR belum tersedia.');
    }

    header('Content-Type: image/png');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
});

$router->post('/loans/{id}/return-confirm', function (string $id) {
    Auth::requireRole('admin_lab', 'staff');
    Csrf::verify();
    if (!ctype_digit($id) || strlen($id) > 10) {
        abort(404, '404 Not Found');
    }

    $result = ReturnConfirmationService::create((int) $id, (int) Auth::user()['id']);
    if ($result['error'] !== null) {
        flash($result['error'], 'error');
        redirect('/loans/' . (int) $id);
    }

    $_SESSION['return_qr_' . (int) $id] = $result['token'];
    redirect('/loans/' . (int) $id . '/return-confirmation');
});

$router->get('/loans/{id}/return-confirmation', function (string $id) {
    Auth::requireRole('admin_lab', 'staff');
    if (!ctype_digit($id) || strlen($id) > 10) {
        abort(404, '404 Not Found');
    }

    $loan = LoanRepository::find((int) $id) ?? abort(404, '404 Not Found');
    $confirmation = ReturnConfirmationService::latestForLoan((int) $id);
    if (!$confirmation) {
        flash('Belum ada sesi konfirmasi untuk peminjaman ini.', 'error');
        redirect('/loans/' . (int) $id);
    }

    $sessionKey = 'return_qr_' . (int) $id;
    $token = $_SESSION[$sessionKey] ?? null;
    unset($_SESSION[$sessionKey]);

    $confirmUrl = '';
    $hasQr = ReturnConfirmationService::imagePath($confirmation) !== null;
    $qrError = null;

    if (!$confirmation['student_confirmed_at'] && !$confirmation['admin_confirmed_at']) {
        if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
            $confirmUrl = ReturnConfirmationService::confirmationUrl($token);
            $hasQr = QrService::createImage(
                $confirmUrl,
                'return-' . (int) $confirmation['id'] . '-' . $confirmation['token_hash']
            ) !== null;
            if (!$hasQr) {
                $qrError = 'QR API tidak dapat dihubungi atau gambar tidak dapat disimpan. Coba buat QR baru.';
            }
        } elseif (!$hasQr) {
            $qrError = 'QR sesi ini belum tersedia. Klik Buat QR Baru untuk membuat sesi lain.';
        }
    }

    header('Cache-Control: no-store');
    View::render('Modules/Loans/views/return_confirmation', [
        'loan' => $loan,
        'confirmation' => $confirmation,
        'confirmUrl' => $confirmUrl,
        'hasQr' => $hasQr,
        'qrError' => $qrError,
    ], 'Konfirmasi Pengembalian');
});

$router->get('/return-confirmations/{id}/qr', function (string $id) {
    Auth::requireRole('admin_lab', 'staff');
    if (!ctype_digit($id) || strlen($id) > 10) {
        abort(404, '404 Not Found');
    }

    $confirmation = ReturnConfirmationService::findById((int) $id) ?? abort(404, '404 Not Found');
    $path = ReturnConfirmationService::imagePath($confirmation);
    if ($path === null) {
        abort(404, 'QR konfirmasi belum tersedia.');
    }

    header('Content-Type: image/png');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
});

$router->get('/returns/confirm', function () {
    if (!Auth::user()) {
        $_SESSION['return_confirm_next'] = $_SERVER['REQUEST_URI'];
        redirect('/login');
    }
    Auth::requireRole('mahasiswa');

    $rawToken = $_GET['token'] ?? '';
    $token = is_string($rawToken) ? trim($rawToken) : '';
    $result = ReturnConfirmationService::preview($token, (int) Auth::user()['id']);
    if ($result['error'] !== null) {
        http_response_code(422);
        View::render('Modules/Loans/views/return_confirm_error', [
            'error' => $result['error'],
        ], 'Konfirmasi Tidak Valid');
        return;
    }

    header('Cache-Control: no-store');
    View::render('Modules/Loans/views/student_return_confirm', $result + [
        'token' => $token,
    ], 'Konfirmasi Pengembalian');
});

$router->post('/returns/confirm', function () {
    Auth::requireRole('mahasiswa');
    Csrf::verify();

    $result = ReturnConfirmationService::confirmByStudent(
        loan_post('token'),
        (int) Auth::user()['id']
    );
    if ($result['error'] !== null) {
        http_response_code(422);
        View::render('Modules/Loans/views/return_confirm_error', [
            'error' => $result['error'],
        ], 'Konfirmasi Tidak Valid');
        return;
    }

    flash('Konfirmasi berhasil dicatat. Admin Lab sekarang dapat menyelesaikan pengembalian.');
    redirect('/loans/' . $result['loan_id']);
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

    $qrError = null;
    $hasQr = false;
    if (in_array($loan['status'], ['approved', 'borrowed'], true)) {
        $qrError = QrService::ensureForLoan((int) $loan['id']);
        $hasQr = QrService::imagePathForLoan((int) $loan['id']) !== null;
    }

    $items = LoanRepository::itemsOf((int) $loan['id']);
    $returnReady = $isStaff && $loan['status'] === 'borrowed' && loan_return_ready($items);
    $returnConfirmation = ReturnConfirmationService::latestForLoan((int) $loan['id']);

    View::render('Modules/Loans/views/loan_show', [
        'loan' => $loan,
        'isStaff' => $isStaff,
        'isOwner' => (int) $loan['user_id'] === (int) $user['id'],
        'items' => $items,
        'today' => (new DateTimeImmutable('today'))->format('Y-m-d'),
        'hasQr' => $hasQr,
        'qrError' => $qrError,
        'loanCode' => QrService::manualCode((int) $loan['id']),
        'returnReady' => $returnReady,
        'returnConfirmation' => $returnConfirmation,
    ], 'Detail Peminjaman');
});

$router->post('/loans/{id}/return-check', function (string $id) {
    Auth::requireRole('admin_lab', 'staff');
    Csrf::verify();
    if (!ctype_digit($id) || strlen($id) > 10) {
        abort(404, '404 Not Found');
    }

    $loan = LoanRepository::find((int) $id) ?? abort(404, '404 Not Found');
    if ($loan['status'] !== 'borrowed') {
        flash('Checklist hanya dapat diisi untuk peminjaman yang sedang dipinjam.', 'error');
        redirect('/loans/' . $loan['id']);
    }

    $rawQuantities = $_POST['returned_qty'] ?? [];
    $quantities = is_array($rawQuantities) ? $rawQuantities : [];
    $error = LoanRepository::saveReturnChecklist(
        (int) $loan['id'],
        (int) Auth::user()['id'],
        $quantities
    );

    if ($error !== null) {
        flash($error, 'error');
    } else {
        $ready = loan_return_ready(LoanRepository::itemsOf((int) $loan['id']));
        flash(
            $ready
                ? 'Checklist lengkap. Minta konfirmasi mahasiswa untuk melanjutkan pengembalian.'
                : 'Checklist disimpan, tetapi jumlah barang kembali belum sesuai.'
        );
    }
    redirect('/loans/' . $loan['id']);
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
        if ($error === null && in_array($action, ['approve', 'reject'], true)) {
            EmailNotifier::studentStatus((int) $loan['id'], $action === 'approve' ? 'approved' : 'rejected');
        }
        if ($error === null && $action === 'approve') {
            $qrError = QrService::ensureForLoan((int) $loan['id']);
            if ($qrError !== null) {
                $okMessage .= ' QR belum tersedia; kode manual tetap dapat digunakan.';
            }
        }
        $error ? flash($error, 'error') : flash($okMessage);
        redirect('/loans/' . $loan['id']);
    });
}
