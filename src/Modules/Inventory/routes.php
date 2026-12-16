<?php
declare(strict_types=1);

use App\Core\{Auth, Csrf, View};
use App\Modules\Inventory\{CategoryRepository, ItemRepository};

/** @var \App\Core\Router $router */

if (!function_exists('inv_id')) {
    function inv_id(string $raw): int
    {
        if (!ctype_digit($raw) || strlen($raw) > 10) {
            abort(404, '404 Not Found');
        }
        return (int) $raw;
    }

    function inv_get(string $key): string
    {
        $v = $_GET[$key] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    function inv_post(string $key): string
    {
        $v = $_POST[$key] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    /** @return array{0: array, 1: array} [data, errors] */
    function inv_validate_item(): array
    {
        $name  = inv_post('name');
        $cat   = inv_post('category_id');
        $stock = inv_post('total_stock');
        $errors = [];

        if ($name === '' || strlen($name) > 150) {
            $errors[] = 'Nama alat wajib diisi (maksimal 150 karakter).';
        }
        if (!ctype_digit($cat) || !CategoryRepository::exists((int) $cat)) {
            $errors[] = 'Kategori tidak valid.';
        }
        if (!ctype_digit($stock) || strlen($stock) > 6) {
            $errors[] = 'Total stok harus berupa angka 0 atau lebih (maksimal 999999).';
        }
        return [['name' => $name, 'category_id' => $cat, 'total_stock' => $stock], $errors];
    }
}

$staffOnly = static fn () => Auth::requireRole('admin_lab', 'staff');

/* ---------- ITEMS ---------- */

$router->get('/items', function () {
    Auth::requireLogin();
    $q    = substr(inv_get('q'), 0, 100);
    $catS = inv_get('category');
    $cat  = ctype_digit($catS) && $catS !== '' ? (int) $catS : null;
    $pageS = inv_get('page');
    $page = ctype_digit($pageS) && $pageS !== '' ? (int) $pageS : 1;

    $result = ItemRepository::paginate($q, $cat, $page, 10);
    View::render('Modules/Inventory/views/items_index', $result + [
        'q' => $q, 'cat' => $cat,
        'categories' => CategoryRepository::all(),
        'canEdit' => in_array(Auth::user()['role'], ['admin_lab', 'staff'], true),
    ], 'Katalog Alat');
});

$router->get('/items/create', function () use ($staffOnly) {
    $staffOnly();
    View::render('Modules/Inventory/views/item_form', [
        'item' => ['name' => '', 'category_id' => '', 'total_stock' => '0'],
        'categories' => CategoryRepository::all(),
        'action' => '/items', 'heading' => 'Tambah Alat', 'errors' => [],
    ], 'Tambah Alat');
});

$router->post('/items', function () use ($staffOnly) {
    $staffOnly();
    Csrf::verify();
    [$data, $errors] = inv_validate_item();
    if ($errors) {
        http_response_code(422);
        View::render('Modules/Inventory/views/item_form', [
            'item' => $data, 'categories' => CategoryRepository::all(),
            'action' => '/items', 'heading' => 'Tambah Alat', 'errors' => $errors,
        ], 'Tambah Alat');
        return;
    }
    ItemRepository::create((int) $data['category_id'], $data['name'], (int) $data['total_stock']);
    flash('Alat berhasil ditambahkan.');
    redirect('/items');
});

$router->get('/items/{id}/edit', function (string $id) use ($staffOnly) {
    $staffOnly();
    $item = ItemRepository::find(inv_id($id)) ?? abort(404, '404 Not Found');
    View::render('Modules/Inventory/views/item_form', [
        'item' => $item, 'categories' => CategoryRepository::all(),
        'action' => '/items/' . $item['id'] . '/update', 'heading' => 'Ubah Alat', 'errors' => [],
    ], 'Ubah Alat');
});

$router->post('/items/{id}/update', function (string $id) use ($staffOnly) {
    $staffOnly();
    Csrf::verify();
    $id = inv_id($id);
    ItemRepository::find($id) ?? abort(404, '404 Not Found');
    [$data, $errors] = inv_validate_item();
    if (!$errors) {
        $msg = ItemRepository::update($id, (int) $data['category_id'], $data['name'], (int) $data['total_stock']);
        if ($msg) {
            $errors[] = $msg;
        }
    }
    if ($errors) {
        http_response_code(422);
        View::render('Modules/Inventory/views/item_form', [
            'item' => $data, 'categories' => CategoryRepository::all(),
            'action' => "/items/$id/update", 'heading' => 'Ubah Alat', 'errors' => $errors,
        ], 'Ubah Alat');
        return;
    }
    flash('Alat berhasil diperbarui.');
    redirect('/items');
});

$router->get('/items/{id}/delete', function (string $id) use ($staffOnly) {
    $staffOnly();
    $item = ItemRepository::find(inv_id($id)) ?? abort(404, '404 Not Found');
    View::render('Modules/Inventory/views/confirm_delete', [
        'label' => $item['name'], 'action' => '/items/' . $item['id'] . '/delete', 'back' => '/items',
    ], 'Hapus Alat');
});

$router->post('/items/{id}/delete', function (string $id) use ($staffOnly) {
    $staffOnly();
    Csrf::verify();
    $id = inv_id($id);
    ItemRepository::find($id) ?? abort(404, '404 Not Found');
    $msg = ItemRepository::delete($id);
    $msg ? flash($msg, 'error') : flash('Alat berhasil dihapus.');
    redirect('/items');
});

/* ---------- CATEGORIES ---------- */

$router->get('/categories', function () use ($staffOnly) {
    $staffOnly();
    View::render('Modules/Inventory/views/categories_index', [
        'categories' => CategoryRepository::all(), 'errors' => [], 'old' => '',
    ], 'Kategori');
});

$router->post('/categories', function () use ($staffOnly) {
    $staffOnly();
    Csrf::verify();
    $name = inv_post('name');
    $errors = [];
    if ($name === '' || strlen($name) > 100) {
        $errors[] = 'Nama kategori wajib diisi (maksimal 100 karakter).';
    } elseif ($msg = CategoryRepository::create($name)) {
        $errors[] = $msg;
    }
    if ($errors) {
        http_response_code(422);
        View::render('Modules/Inventory/views/categories_index', [
            'categories' => CategoryRepository::all(), 'errors' => $errors, 'old' => $name,
        ], 'Kategori');
        return;
    }
    flash('Kategori berhasil ditambahkan.');
    redirect('/categories');
});

$router->get('/categories/{id}/edit', function (string $id) use ($staffOnly) {
    $staffOnly();
    $cat = CategoryRepository::find(inv_id($id)) ?? abort(404, '404 Not Found');
    View::render('Modules/Inventory/views/category_form', ['cat' => $cat, 'errors' => []], 'Ubah Kategori');
});

$router->post('/categories/{id}/update', function (string $id) use ($staffOnly) {
    $staffOnly();
    Csrf::verify();
    $id  = inv_id($id);
    $cat = CategoryRepository::find($id) ?? abort(404, '404 Not Found');
    $name = inv_post('name');
    $errors = [];
    if ($name === '' || strlen($name) > 100) {
        $errors[] = 'Nama kategori wajib diisi (maksimal 100 karakter).';
    } elseif ($msg = CategoryRepository::update($id, $name)) {
        $errors[] = $msg;
    }
    if ($errors) {
        http_response_code(422);
        View::render('Modules/Inventory/views/category_form', [
            'cat' => ['id' => $cat['id'], 'name' => $name], 'errors' => $errors,
        ], 'Ubah Kategori');
        return;
    }
    flash('Kategori berhasil diperbarui.');
    redirect('/categories');
});

$router->get('/categories/{id}/delete', function (string $id) use ($staffOnly) {
    $staffOnly();
    $cat = CategoryRepository::find(inv_id($id)) ?? abort(404, '404 Not Found');
    View::render('Modules/Inventory/views/confirm_delete', [
        'label' => $cat['name'], 'action' => '/categories/' . $cat['id'] . '/delete', 'back' => '/categories',
    ], 'Hapus Kategori');
});

$router->post('/categories/{id}/delete', function (string $id) use ($staffOnly) {
    $staffOnly();
    Csrf::verify();
    $id = inv_id($id);
    CategoryRepository::find($id) ?? abort(404, '404 Not Found');
    $msg = CategoryRepository::delete($id);
    $msg ? flash($msg, 'error') : flash('Kategori berhasil dihapus.');
    redirect('/categories');
});
