<?php
declare(strict_types=1);

use App\Core\{ApiAuth, ApiRequest, ApiResponse};
use App\Modules\Loans\{BusinessCalendar, EmailNotifier, HolidayService, LoanRepository, QrService, ReturnConfirmationService};

/** @var \App\Core\Router $router */

if (!function_exists('api_loan_student')) {
    function api_loan_student(array $user): void { ApiAuth::requireRole($user, 'mahasiswa'); }
    function api_loan_staff(array $user): void { ApiAuth::requireRole($user, 'admin_lab', 'staff'); }
    function api_loan_can_view(array $user, array $loan): void { ApiAuth::requireOwnerOrStaff($user, $loan, 'user_id'); }

    function api_loan_json_date(array $data, string $key): DateTimeImmutable
    {
        $value = $data[$key] ?? null;
        if (!is_string($value)) ApiResponse::error('validation_error', "Field $key wajib berupa tanggal YYYY-MM-DD.", 422);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) ApiResponse::error('validation_error', "Field $key harus tanggal valid dengan format YYYY-MM-DD.", 422);
        return $date;
    }

    function api_loan_return_ready(array $items): bool
    {
        if (!$items) return false;
        foreach ($items as $item) if ($item['checked_at'] === null || (int) $item['returned_qty'] !== (int) $item['qty']) return false;
        return true;
    }
}

$router->get('/api/v1/loans', function () {
    $user = ApiAuth::user();
    $status = $_GET['status'] ?? '';
    $allowed = ['pending', 'approved', 'borrowed', 'returned', 'rejected', 'cancelled'];
    if ($status !== '' && (!is_string($status) || !in_array($status, $allowed, true))) ApiResponse::error('validation_error', 'status tidak dikenal.', 422);
    ApiResponse::success(LoanRepository::listFor($user, $status === '' ? null : $status));
});

$router->get('/api/v1/loans/{id}', function (string $id) {
    $user = ApiAuth::user();
    $loan = LoanRepository::find(ApiRequest::pathId($id));
    if (!$loan) ApiResponse::error('not_found', 'Peminjaman tidak ditemukan.', 404);
    api_loan_can_view($user, $loan);
    ApiResponse::success(['loan' => $loan, 'items' => LoanRepository::itemsOf((int) $loan['id'])]);
});

$router->post('/api/v1/loans', function () {
    $user = ApiAuth::user();
    api_loan_student($user);
    $data = ApiRequest::json();
    $today = new DateTimeImmutable('today');
    $borrow = api_loan_json_date($data, 'borrow_date');
    $due = api_loan_json_date($data, 'due_date');

    if (LoanRepository::hasOverdue((int) $user['user_id'], $today->format('Y-m-d'))) ApiResponse::error('conflict', 'Kembalikan dahulu peminjaman yang melewati jatuh tempo.', 409);
    if ($borrow < $today || $borrow > $today->modify('+30 days')) ApiResponse::error('validation_error', 'Tanggal ambil harus dari hari ini sampai 30 hari ke depan.', 422);
    if ($due <= $borrow || $due > $borrow->modify('+7 days') || $due > $today->modify('+60 days')) ApiResponse::error('validation_error', 'Tanggal kembali harus setelah tanggal ambil dan durasi maksimal 7 hari.', 422);

    $calendarData = HolidayService::load([(int) $borrow->format('Y'), (int) $due->format('Y')]);
    $calendar = new BusinessCalendar($calendarData['holidays']);
    if ($reason = $calendar->closedReason($borrow)) ApiResponse::error('closed_day', "Tanggal ambil jatuh pada $reason.", 422);
    if ($reason = $calendar->closedReason($due)) ApiResponse::error('closed_day', "Tanggal kembali jatuh pada $reason.", 422);

    $rawItems = $data['items'] ?? null;
    if (!is_array($rawItems) || $rawItems === [] || count($rawItems) > 10) ApiResponse::error('validation_error', 'items harus berisi 1 sampai 10 barang.', 422);
    $items = [];
    foreach ($rawItems as $row) {
        if (!is_array($row)) ApiResponse::error('validation_error', 'Setiap item harus berupa objek.', 422);
        $itemId = filter_var($row['item_id'] ?? null, FILTER_VALIDATE_INT);
        $qty = filter_var($row['qty'] ?? null, FILTER_VALIDATE_INT);
        if ($itemId === false || $itemId < 1 || $qty === false || $qty < 1 || $qty > 9999) ApiResponse::error('validation_error', 'Setiap item wajib memiliki item_id positif dan qty 1-9999.', 422);
        if (isset($items[$itemId])) ApiResponse::error('validation_error', 'item_id tidak boleh duplikat.', 422);
        $items[(int) $itemId] = (int) $qty;
    }

    $result = LoanRepository::create((int) $user['user_id'], $borrow->format('Y-m-d'), $due->format('Y-m-d'), $items);
    if (isset($result['error'])) ApiResponse::error('validation_error', $result['error'], 422);
    EmailNotifier::newRequest((int) $result['id']);
    ApiResponse::success(LoanRepository::find((int) $result['id']), 201);
});

$router->put('/api/v1/loans/{id}', function (string $id) {
    $user = ApiAuth::user();
    api_loan_student($user);
    $id = ApiRequest::pathId($id);
    $loan = LoanRepository::find($id);
    if (!$loan) ApiResponse::error('not_found', 'Peminjaman tidak ditemukan.', 404);
    if ((int) $loan['user_id'] !== (int) $user['user_id']) ApiResponse::error('forbidden', 'Peminjaman hanya dapat diubah pemiliknya.', 403);
    if ($loan['status'] !== 'pending') ApiResponse::error('conflict', 'Hanya peminjaman pending yang dapat diubah.', 409);

    $data = ApiRequest::json();
    $today = new DateTimeImmutable('today');
    $borrow = api_loan_json_date($data, 'borrow_date');
    $due = api_loan_json_date($data, 'due_date');
    if (LoanRepository::hasOverdue((int) $user['user_id'], $today->format('Y-m-d'))) ApiResponse::error('conflict', 'Kembalikan dahulu peminjaman yang melewati jatuh tempo.', 409);
    if ($borrow < $today || $borrow > $today->modify('+30 days')) ApiResponse::error('validation_error', 'Tanggal ambil harus dari hari ini sampai 30 hari ke depan.', 422);
    if ($due <= $borrow || $due > $borrow->modify('+7 days') || $due > $today->modify('+60 days')) ApiResponse::error('validation_error', 'Tanggal kembali harus setelah tanggal ambil dan durasi maksimal 7 hari.', 422);

    $calendarData = HolidayService::load([(int) $borrow->format('Y'), (int) $due->format('Y')]);
    $calendar = new BusinessCalendar($calendarData['holidays']);
    if ($reason = $calendar->closedReason($borrow)) ApiResponse::error('closed_day', "Tanggal ambil jatuh pada $reason.", 422);
    if ($reason = $calendar->closedReason($due)) ApiResponse::error('closed_day', "Tanggal kembali jatuh pada $reason.", 422);

    $rawItems = $data['items'] ?? null;
    if (!is_array($rawItems) || $rawItems === [] || count($rawItems) > 10) ApiResponse::error('validation_error', 'items harus berisi 1 sampai 10 barang.', 422);
    $items = [];
    foreach ($rawItems as $row) {
        if (!is_array($row)) ApiResponse::error('validation_error', 'Setiap item harus berupa objek.', 422);
        $itemId = filter_var($row['item_id'] ?? null, FILTER_VALIDATE_INT);
        $qty = filter_var($row['qty'] ?? null, FILTER_VALIDATE_INT);
        if ($itemId === false || $itemId < 1 || $qty === false || $qty < 1 || $qty > 9999) ApiResponse::error('validation_error', 'Setiap item wajib memiliki item_id positif dan qty 1-9999.', 422);
        if (isset($items[$itemId])) ApiResponse::error('validation_error', 'item_id tidak boleh duplikat.', 422);
        $items[(int) $itemId] = (int) $qty;
    }

    $result = LoanRepository::updatePending($id, (int) $user['user_id'], $borrow->format('Y-m-d'), $due->format('Y-m-d'), $items);
    if (isset($result['error'])) ApiResponse::error('conflict', $result['error'], 409);
    ApiResponse::success(LoanRepository::find($id));
});

$router->delete('/api/v1/loans/{id}', function (string $id) {
    $user = ApiAuth::user();
    $loan = LoanRepository::find(ApiRequest::pathId($id));
    if (!$loan) ApiResponse::error('not_found', 'Peminjaman tidak ditemukan.', 404);
    api_loan_can_view($user, $loan);
    $error = LoanRepository::changeStatus((int) $loan['id'], 'cancel', $user);
    if ($error !== null) ApiResponse::error('conflict', $error, 409);
    ApiResponse::message('Peminjaman dibatalkan (soft delete).');
});

$router->post('/api/v1/loans/{id}/status', function (string $id) {
    $user = ApiAuth::user();
    $loan = LoanRepository::find(ApiRequest::pathId($id));
    if (!$loan) ApiResponse::error('not_found', 'Peminjaman tidak ditemukan.', 404);
    api_loan_can_view($user, $loan);
    $data = ApiRequest::json();
    $action = $data['action'] ?? null;
    $allowed = ['approve', 'reject', 'borrow', 'return', 'cancel'];
    if (!is_string($action) || !in_array($action, $allowed, true)) ApiResponse::error('validation_error', 'action tidak dikenal.', 422, ['allowed' => $allowed]);
    if ($action !== 'cancel') api_loan_staff($user);

    $error = LoanRepository::changeStatus((int) $loan['id'], $action, $user);
    if ($error !== null) ApiResponse::error('conflict', $error, 409);
    if (in_array($action, ['approve', 'reject'], true)) EmailNotifier::studentStatus((int) $loan['id'], $action === 'approve' ? 'approved' : 'rejected');
    ApiResponse::success(['loan' => LoanRepository::find((int) $loan['id'])]);
});

$router->get('/api/v1/loans/{id}/return-summary', function (string $id) {
    $user = ApiAuth::user();
    $loan = LoanRepository::find(ApiRequest::pathId($id));
    if (!$loan) ApiResponse::error('not_found', 'Peminjaman tidak ditemukan.', 404);
    api_loan_can_view($user, $loan);

    $due = new DateTimeImmutable($loan['due_date']);
    $asOf = !empty($loan['returned_at'])
        ? new DateTimeImmutable(substr((string) $loan['returned_at'], 0, 10))
        : new DateTimeImmutable('today');
    $lateDays = 0;
    $degraded = false;
    if ($asOf > $due) {
        $firstYear = (int) $due->modify('+1 day')->format('Y');
        $lastYear = (int) $asOf->format('Y');
        if ($lastYear - $firstYear > 10) ApiResponse::error('validation_error', 'Rentang perhitungan terlambat terlalu panjang.', 422);
        $years = range($firstYear, $lastYear);
        $calendarData = HolidayService::load($years);
        $calendar = new BusinessCalendar($calendarData['holidays']);
        $degraded = $calendarData['degraded'];
        for ($day = $due->modify('+1 day'); $day <= $asOf; $day = $day->modify('+1 day')) {
            if ($calendar->isOpen($day)) $lateDays++;
        }
    }

    ApiResponse::success([
        'loan_id' => (int) $loan['id'],
        'due_date' => $loan['due_date'],
        'as_of' => $asOf->format('Y-m-d'),
        'late_business_days' => $lateDays,
        'holiday_api_degraded' => $degraded,
    ]);
});

$router->get('/api/v1/loans/{id}/return-checklist', function (string $id) {
    $user = ApiAuth::user();
    $loan = LoanRepository::find(ApiRequest::pathId($id));
    if (!$loan) ApiResponse::error('not_found', 'Peminjaman tidak ditemukan.', 404);
    api_loan_can_view($user, $loan);
    $items = LoanRepository::itemsOf((int) $loan['id']);
    ApiResponse::success(['loan_id' => (int) $loan['id'], 'status' => $loan['status'], 'items' => $items, 'ready' => api_loan_return_ready($items)]);
});

$router->put('/api/v1/loans/{id}/return-checklist', function (string $id) {
    $user = ApiAuth::user();
    api_loan_staff($user);
    $loan = LoanRepository::find(ApiRequest::pathId($id));
    if (!$loan) ApiResponse::error('not_found', 'Peminjaman tidak ditemukan.', 404);
    $data = ApiRequest::json();
    $quantities = $data['returned_qty'] ?? null;
    if (!is_array($quantities)) ApiResponse::error('validation_error', 'returned_qty harus berupa objek item_id => jumlah.', 422);
    $normalized = [];
    foreach ($quantities as $itemId => $qty) {
        if (!ctype_digit((string) $itemId) || (!is_int($qty) && !is_string($qty)) || !ctype_digit((string) $qty)) ApiResponse::error('validation_error', 'Setiap item checklist harus memiliki ID dan jumlah numerik.', 422);
        $normalized[(int) $itemId] = (int) $qty;
    }
    $error = LoanRepository::saveReturnChecklist((int) $loan['id'], (int) $user['user_id'], $normalized);
    if ($error !== null) ApiResponse::error('conflict', $error, 409);
    $items = LoanRepository::itemsOf((int) $loan['id']);
    ApiResponse::success(['items' => $items, 'ready' => api_loan_return_ready($items)]);
});

$router->delete('/api/v1/loans/{id}/return-checklist', function (string $id) {
    $user = ApiAuth::user();
    api_loan_staff($user);
    $loan = LoanRepository::find(ApiRequest::pathId($id));
    if (!$loan) ApiResponse::error('not_found', 'Peminjaman tidak ditemukan.', 404);
    $error = LoanRepository::resetReturnChecklist((int) $loan['id']);
    if ($error !== null) ApiResponse::error('conflict', $error, 409);
    ApiResponse::message('Checklist dihapus dan sesi konfirmasi sebelumnya dibatalkan.');
});

$router->get('/api/v1/loans/{id}/return-confirmation', function (string $id) {
    $user = ApiAuth::user();
    $loan = LoanRepository::find(ApiRequest::pathId($id));
    if (!$loan) ApiResponse::error('not_found', 'Peminjaman tidak ditemukan.', 404);
    api_loan_can_view($user, $loan);
    $confirmation = ReturnConfirmationService::latestForLoan((int) $loan['id']);
    if (!$confirmation) ApiResponse::error('not_found', 'Belum ada sesi konfirmasi.', 404);
    unset($confirmation['token_hash'], $confirmation['checklist_hash'], $confirmation['created_by']);
    ApiResponse::success($confirmation);
});

$router->post('/api/v1/loans/{id}/return-confirmation', function (string $id) {
    $user = ApiAuth::user();
    api_loan_staff($user);
    $result = ReturnConfirmationService::create(ApiRequest::pathId($id), (int) $user['user_id']);
    if ($result['error'] !== null) ApiResponse::error('conflict', $result['error'], 409);

    $confirmation = ReturnConfirmationService::findById((int) $result['id']);
    $confirmationUrl = ReturnConfirmationService::confirmationUrl((string) $result['token']);
    $qrPath = QrService::createImage(
        $confirmationUrl,
        'return-' . (int) $result['id'] . '-' . $confirmation['token_hash']
    );
    ApiResponse::success([
        'confirmation_id' => (int) $result['id'],
        'confirmation_url' => $confirmationUrl,
        'qr_image_endpoint' => '/api/v1/return-confirmations/' . (int) $result['id'] . '/qr',
        'qr_generated' => $qrPath !== null,
        'expires_in_seconds' => 300,
    ], 201);
});

$router->delete('/api/v1/loans/{id}/return-confirmation', function (string $id) {
    $user = ApiAuth::user();
    api_loan_staff($user);
    if (!ReturnConfirmationService::invalidateActive(ApiRequest::pathId($id))) ApiResponse::error('not_found', 'Tidak ada sesi konfirmasi aktif.', 404);
    ApiResponse::message('Sesi konfirmasi dibatalkan.');
});

$router->get('/api/v1/return-confirmations/{id}/qr', function (string $id) {
    $user = ApiAuth::user();
    api_loan_staff($user);
    $confirmation = ReturnConfirmationService::findById(ApiRequest::pathId($id));
    if (!$confirmation || $confirmation['invalidated_at'] !== null || $confirmation['admin_confirmed_at'] !== null) {
        ApiResponse::error('not_found', 'QR konfirmasi tidak tersedia atau sudah tidak aktif.', 404);
    }
    $path = ReturnConfirmationService::imagePath($confirmation);
    if ($path === null) ApiResponse::error('not_found', 'Gambar QR belum tersedia.', 404);
    header('Content-Type: image/png');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
});

$router->post('/api/v1/returns/confirm', function () {
    $user = ApiAuth::user();
    api_loan_student($user);
    $token = ApiRequest::requiredString(ApiRequest::json(), 'token', 64);
    $result = ReturnConfirmationService::confirmByStudent($token, (int) $user['user_id']);
    if ($result['error'] !== null) ApiResponse::error('conflict', $result['error'], 409);
    ApiResponse::message('Konfirmasi mahasiswa berhasil dicatat.', 200, ['loan_id' => $result['loan_id']]);
});
