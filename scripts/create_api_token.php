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
date_default_timezone_set('Asia/Jakarta');

$email = trim((string) ($argv[1] ?? ''));
$label = trim((string) ($argv[2] ?? 'local-development'));
$days = filter_var($argv[3] ?? '30', FILTER_VALIDATE_INT);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $label === '' || strlen($label) > 100 || $days === false || $days < 1 || $days > 365) {
    fwrite(STDERR, "Usage: php scripts/create_api_token.php <user-email> [label] [valid-days 1-365]\n");
    exit(2);
}

$db = App\Core\Database::connection();
$stmt = $db->prepare('SELECT id, email, role FROM users WHERE email = ?');
$stmt->execute([$email]);
$user = $stmt->fetch();
if (!$user) {
    fwrite(STDERR, "User not found: {$email}\n");
    exit(1);
}

$token = 'll_' . bin2hex(random_bytes(32));
$expiresAt = (new DateTimeImmutable('now'))->modify('+' . $days . ' days')->format('Y-m-d H:i:s');
$db->prepare(
    'INSERT INTO api_tokens (user_id, label, token_prefix, token_hash, expires_at)
     VALUES (?, ?, ?, ?, ?)'
)->execute([(int) $user['id'], $label, substr($token, 0, 11), hash('sha256', $token), $expiresAt]);

fwrite(STDOUT, "API token created for {$user['email']} ({$user['role']}).\n");
fwrite(STDOUT, "Token ID: " . $db->lastInsertId() . "\nExpires at: {$expiresAt}\n");
fwrite(STDOUT, "Copy this token now; it cannot be retrieved later:\n{$token}\n");
