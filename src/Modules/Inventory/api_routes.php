<?php
declare(strict_types=1);

use App\Core\{ApiAuth, ApiRequest, ApiResponse, Database};
use App\Modules\Inventory\{CategoryRepository, ItemRepository};
use App\Modules\Loans\{BusinessCalendar, HolidayService};

/** @var \App\Core\Router $router */

if (!function_exists('api_inventory_staff')) {
    function api_inventory_staff(array $user): void
    {
        ApiAuth::requireRole($user, 'admin_lab', 'staff');
    }

    function api_inventory_json_int(array $data, string $key, int $min = 0, int $max = 999999): int
    {
        $value = filter_var($data[$key] ?? null, FILTER_VALIDATE_INT);
        if ($value === false || $value < $min || $value > $max) {
            ApiResponse::error('validation_error', "Field $key harus bilangan bulat dari $min sampai $max.", 422);
        }
        return $value;
    }

    function api_inventory_name(array $data, string $key, int $maxLength): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value)) {
            ApiResponse::error('validation_error', "Field $key wajib berupa teks.", 422);
        }
        $value = trim($value);
        if ($value === '' || strlen($value) > $maxLength) {
            ApiResponse::error('validation_error', "Field $key wajib diisi dan maksimal $maxLength karakter.", 422);
        }
        return $value;
    }
}

$router->get('/api/v1/items', function () {
    $user = ApiAuth::user();
    $q = $_GET['q'] ?? '';
    $q = is_string($q) ? substr(trim($q), 0, 100) : '';
    $categoryRaw = $_GET['category_id'] ?? '';
    $categoryId = null;
    if ($categoryRaw !== '') {
        if (!is_string($categoryRaw) || !ctype_digit($categoryRaw)) {
            ApiResponse::error('validation_error', 'category_id harus berupa bilangan bulat positif.', 422);
        }
        $categoryId = (int) $categoryRaw;
    }
    $pageRaw = $_GET['page'] ?? '1';
    $page = is_string($pageRaw) && ctype_digit($pageRaw) ? max(1, min(100000, (int) $pageRaw)) : 1;
    $result = ItemRepository::paginate($q, $categoryId, $page, 50);
    ApiResponse::success([
        'items' => $result['rows'],
        'pagination' => ['page' => $result['page'], 'pages' => $result['pages'], 'total' => $result['total']],
    ]);
});

$router->get('/api/v1/items/{id}', function (string $id) {
    ApiAuth::user();
    $item = ItemRepository::find(ApiRequest::pathId($id));
    if (!$item) ApiResponse::error('not_found', 'Alat tidak ditemukan.', 404);
    ApiResponse::success($item);
});

$router->post('/api/v1/items', function () {
    $user = ApiAuth::user();
    api_inventory_staff($user);
    $data = ApiRequest::json();
    $categoryId = api_inventory_json_int($data, 'category_id', 1, 2147483647);
    $name = api_inventory_name($data, 'name', 150);
    $stock = api_inventory_json_int($data, 'total_stock');
    if (!CategoryRepository::exists($categoryId)) {
        ApiResponse::error('validation_error', 'Kategori tidak ditemukan.', 422);
    }
    ItemRepository::create($categoryId, $name, $stock);
    $id = (int) Database::connection()->lastInsertId();
    ApiResponse::success(ItemRepository::find($id), 201);
});

$router->put('/api/v1/items/{id}', function (string $id) {
    $user = ApiAuth::user();
    api_inventory_staff($user);
    $id = ApiRequest::pathId($id);
    if (!ItemRepository::find($id)) ApiResponse::error('not_found', 'Alat tidak ditemukan.', 404);
    $data = ApiRequest::json();
    $categoryId = api_inventory_json_int($data, 'category_id', 1, 2147483647);
    $name = api_inventory_name($data, 'name', 150);
    $stock = api_inventory_json_int($data, 'total_stock');
    if (!CategoryRepository::exists($categoryId)) {
        ApiResponse::error('validation_error', 'Kategori tidak ditemukan.', 422);
    }
    $error = ItemRepository::update($id, $categoryId, $name, $stock);
    if ($error !== null) ApiResponse::error('conflict', $error, 409);
    ApiResponse::success(ItemRepository::find($id));
});

$router->delete('/api/v1/items/{id}', function (string $id) {
    $user = ApiAuth::user();
    api_inventory_staff($user);
    $id = ApiRequest::pathId($id);
    if (!ItemRepository::find($id)) ApiResponse::error('not_found', 'Alat tidak ditemukan.', 404);
    $error = ItemRepository::delete($id);
    if ($error !== null) ApiResponse::error('conflict', $error, 409);
    ApiResponse::message('Alat berhasil dihapus.', 200);
});

$router->get('/api/v1/categories', function () {
    ApiAuth::user();
    ApiResponse::success(CategoryRepository::all());
});

$router->get('/api/v1/categories/{id}', function (string $id) {
    ApiAuth::user();
    $category = CategoryRepository::find(ApiRequest::pathId($id));
    if (!$category) ApiResponse::error('not_found', 'Kategori tidak ditemukan.', 404);
    ApiResponse::success($category);
});

$router->post('/api/v1/categories', function () {
    $user = ApiAuth::user();
    api_inventory_staff($user);
    $data = ApiRequest::json();
    $name = api_inventory_name($data, 'name', 100);
    $error = CategoryRepository::create($name);
    if ($error !== null) ApiResponse::error('conflict', $error, 409);
    $stmt = Database::connection()->prepare('SELECT id, name FROM categories WHERE name = ?');
    $stmt->execute([$name]);
    ApiResponse::success($stmt->fetch(), 201);
});

$router->put('/api/v1/categories/{id}', function (string $id) {
    $user = ApiAuth::user();
    api_inventory_staff($user);
    $id = ApiRequest::pathId($id);
    if (!CategoryRepository::find($id)) ApiResponse::error('not_found', 'Kategori tidak ditemukan.', 404);
    $name = api_inventory_name(ApiRequest::json(), 'name', 100);
    $error = CategoryRepository::update($id, $name);
    if ($error !== null) ApiResponse::error('conflict', $error, 409);
    ApiResponse::success(CategoryRepository::find($id));
});

$router->delete('/api/v1/categories/{id}', function (string $id) {
    $user = ApiAuth::user();
    api_inventory_staff($user);
    $id = ApiRequest::pathId($id);
    if (!CategoryRepository::find($id)) ApiResponse::error('not_found', 'Kategori tidak ditemukan.', 404);
    $error = CategoryRepository::delete($id);
    if ($error !== null) ApiResponse::error('conflict', $error, 409);
    ApiResponse::message('Kategori berhasil dihapus.', 200);
});

// Inventory feature consumes the holiday API to expose lab closure dates alongside stock availability.
$router->get('/api/v1/inventory/availability', function () {
    ApiAuth::user();
    $rawDate = $_GET['date'] ?? (new DateTimeImmutable('today'))->format('Y-m-d');
    $dateString = is_string($rawDate) ? $rawDate : '';
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateString);
    if (!$date || $date->format('Y-m-d') !== $dateString || $date < new DateTimeImmutable('today') || $date > (new DateTimeImmutable('today'))->modify('+365 days')) {
        ApiResponse::error('validation_error', 'date harus tanggal valid dari hari ini sampai 365 hari ke depan, format YYYY-MM-DD.', 422);
    }

    $calendarData = HolidayService::load([(int) $date->format('Y')]);
    $calendar = new BusinessCalendar($calendarData['holidays']);
    $reason = $calendar->closedReason($date);
    $items = ItemRepository::paginate('', null, 1, 50);
    ApiResponse::success([
        'date' => $dateString,
        'lab_open' => $reason === null,
        'closed_reason' => $reason,
        'holiday_api_degraded' => $calendarData['degraded'],
        'items' => $items['rows'],
    ]);
});
