<?php
declare(strict_types=1);

// Run daily from cron, e.g. 0 8 * * * /usr/bin/php /path/to/project/scripts/email_due_reminders.php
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
require $root . '/src/Core/helpers.php';
App\Core\Env::load($root . '/.env');
date_default_timezone_set('Asia/Jakarta');
$count = App\Modules\Loans\EmailNotifier::remindDue((new DateTimeImmutable('today'))->format('Y-m-d'));
echo "Sent {$count} due reminder(s).\n";
