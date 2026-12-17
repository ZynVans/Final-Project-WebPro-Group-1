<?php
declare(strict_types=1);

use App\Core\{Auth, Csrf, View};
use App\Modules\Auth\UserManager;

/** @var \App\Core\Router $router */

$router->get('/', function () {
    redirect(Auth::user() ? '/dashboard' : '/login');
});

$router->get('/login', function () {
    if (Auth::user()) {
        redirect('/dashboard');
    }
    View::render('Modules/Auth/views/login', [], 'Login');
});

$router->post('/login', function () {
    Csrf::verify();
    $email    = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '' || !Auth::attempt($email, $password)) {
        http_response_code(401);
        View::render('Modules/Auth/views/login', [
            'errors' => ['Email atau password salah.'],
            'old'    => ['email' => $email],
        ], 'Login');
        return;
    }
    $next = $_SESSION['return_confirm_next'] ?? null;
    unset($_SESSION['return_confirm_next']);
    if (is_string($next) && str_starts_with($next, '/returns/confirm?token=')) {
        redirect($next);
    }
    redirect('/dashboard');
});

$router->get('/register', function () {
    if (Auth::user()) {
        redirect('/dashboard');
    }
    View::render('Modules/Auth/views/register', [], 'Register');
});

$router->post('/register', function () {
    Csrf::verify();
    $name      = trim((string) ($_POST['name'] ?? ''));
    $email     = trim((string) ($_POST['email'] ?? ''));
    $password  = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password2'] ?? '');

    $errors = [];
    if ($name === '' || strlen($name) > 100) {
        $errors[] = 'Nama wajib diisi (maksimal 100 karakter).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $errors[] = 'Format email tidak valid.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password minimal 8 karakter.';
    }
    if ($password !== $password2) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }

    if (!$errors && !Auth::register($name, $email, $password)) {
        $errors[] = 'Email sudah terdaftar.';
    }

    if ($errors) {
        http_response_code(422);
        View::render('Modules/Auth/views/register', [
            'errors' => $errors,
            'old'    => ['name' => $name, 'email' => $email],
        ], 'Register');
        return;
    }

    flash('Registrasi berhasil. Silakan login.');
    redirect('/login');
});

$router->post('/logout', function () {
    Csrf::verify();
    Auth::logout();
    redirect('/login');
});

$router->get('/dashboard', function () {
    Auth::requireLogin();
    View::render('Modules/Auth/views/dashboard', ['user' => Auth::user()], 'Dashboard');
});

$router->get('/staff', function () {
    Auth::requireRole('staff');
    View::render('Modules/Auth/views/staff', [], 'Area Staff');
});

$router->get('/staff/users', function () {
    Auth::requireRole('staff');
    View::render('Modules/Auth/views/users', [
        'users' => UserManager::all(),
    ], 'Manajemen Pengguna');
});

$router->post('/staff/users/{id}/admin-lab', function (string $id) {
    Auth::requireRole('staff');
    Csrf::verify();

    if (!ctype_digit($id) || strlen($id) > 10) {
        abort(404, '404 Not Found');
    }

    $error = UserManager::promoteToAdminLab((int) $id);
    $error
        ? flash($error, 'error')
        : flash('Mahasiswa berhasil dijadikan Admin Lab. Minta pengguna logout dan login kembali.');
    redirect('/staff/users');
});

$router->post('/staff/users/{id}/mahasiswa', function (string $id) {
    Auth::requireRole('staff');
    Csrf::verify();

    if (!ctype_digit($id) || strlen($id) > 10) {
        abort(404, '404 Not Found');
    }

    $error = UserManager::demoteToMahasiswa((int) $id);
    $error
        ? flash($error, 'error')
        : flash('Admin Lab berhasil diturunkan menjadi mahasiswa. Minta pengguna logout dan login kembali.');
    redirect('/staff/users');
});
