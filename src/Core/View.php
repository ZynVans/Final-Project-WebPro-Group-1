<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    public static function render(string $view, array $data = [], string $title = 'Lab Loans'): void
    {
        $file = dirname(__DIR__) . '/' . $view . '.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit('View not found');
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        $content = ob_get_clean();
        require __DIR__ . '/layout.php';
    }
}
