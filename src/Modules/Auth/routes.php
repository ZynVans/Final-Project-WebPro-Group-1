<?php
declare(strict_types=1);

use App\Core\{Auth, Csrf, View};

/** @var \App\Core\Router $router */

$router->get('/', function () {
    redirect(Auth::user() ? '/dashboard' : '/login');
});

$router->get('/login', function () {
    if (Auth::user()) {
        redirect('/dashboard');
    }
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    View::render('Modules/Auth/views/login', ['flash' => $flash], 'Login');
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

    $_SESSION['flash'] = 'Registrasi berhasil. Silakan login.';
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
    Auth::requireRole('staff', 'admin');
    View::render('Modules/Auth/views/staff', [], 'Area Staff');
});
