<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'App\\';
    if (str_starts_with($class, $prefix)) {
        $file = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require $file;
    }
});
App\Core\Env::load($root . '/.env');

$tokenId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
if ($tokenId === false || $tokenId < 1) {
    fwrite(STDERR, "Usage: php scripts/revoke_api_token.php <token-id>\n");
    exit(2);
}

$stmt = App\Core\Database::connection()->prepare(
    'UPDATE api_tokens SET revoked_at = NOW() WHERE id = ? AND revoked_at IS NULL'
);
$stmt->execute([$tokenId]);
fwrite(STDOUT, $stmt->rowCount() ? "Token {$tokenId} revoked.\n" : "Token not found or already revoked.\n");
