<?php
declare(strict_types=1);

use App\Core\{Env, Router};

$root = dirname(__DIR__);

spl_autoload_register(function (string $class) use ($root): void {
    $prefix = 'App\\';
    if (str_starts_with($class, $prefix)) {
        $file = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
require $root . '/src/Core/helpers.php';

Env::load($root . '/.env');

date_default_timezone_set('Asia/Jakarta');

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'");

$router = new Router();

// Route tiap modul didaftarkan di sini
require $root . '/src/Modules/Auth/routes.php';
require $root . '/src/Modules/Inventory/routes.php';
require $root . '/src/Modules/Loans/routes.php';
require $root . '/src/Modules/Inventory/api_routes.php';
require $root . '/src/Modules/Loans/api_routes.php';

try {
    $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
} catch (Throwable $e) {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (str_starts_with($path, '/api/')) {
        error_log('API error: ' . $e->getMessage());
        \App\Core\ApiResponse::error('internal_error', 'Terjadi kesalahan internal pada API.', 500);
    }
    throw $e;
}
