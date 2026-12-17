<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function get(string $path, callable $handler): void    { $this->add('GET', $path, $handler); }
    public function post(string $path, callable $handler): void   { $this->add('POST', $path, $handler); }
    public function put(string $path, callable $handler): void    { $this->add('PUT', $path, $handler); }
    public function delete(string $path, callable $handler): void { $this->add('DELETE', $path, $handler); }

    private function add(string $method, string $path, callable $handler): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $path) . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = $path === '/' ? '/' : rtrim($path, '/');

        foreach ($this->routes as [$m, $regex, $handler]) {
            if ($m === $method && preg_match($regex, $path, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                $handler(...array_values($params));
                return;
            }
        }
        if (str_starts_with($path, '/api/')) {
            $allowed = [];
            foreach ($this->routes as [$registeredMethod, $regex, $handler]) {
                if (preg_match($regex, $path)) {
                    $allowed[] = $registeredMethod;
                }
            }
            if ($allowed !== []) {
                $allowed = array_values(array_unique($allowed));
                header('Allow: ' . implode(', ', $allowed));
                ApiResponse::error('method_not_allowed', 'HTTP method tidak didukung untuk endpoint ini.', 405, ['allowed_methods' => $allowed]);
            }
            ApiResponse::error('not_found', 'API endpoint tidak ditemukan.', 404);
        }

        http_response_code(404);
        echo '404 Not Found';
    }
}
