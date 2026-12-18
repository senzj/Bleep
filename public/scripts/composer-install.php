<?php

/**
 * Installs production Composer dependencies on hosts without SSH.
 *
 * Standalone on purpose: it must not boot Laravel, because Composer rewrites
 * vendor/ while it runs. Uses the same secret as the other URL scripts
 * (SCRIPT_SECRET_KEY, or the legacy CACHE_CLEAR_SECRET).
 *
 * Flags (query string):
 *   force=1      run even if composer.lock is unchanged (default: --if-stale)
 *   dry_run=1    show what Composer would do, change nothing
 *   timeout=300  max seconds (default 300, capped at 900)
 *
 * Key: ?key=... or ?secret=..., or the X-Script-Key / X-Task-Key header.
 */

declare(strict_types=1);
use Composer\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\StreamOutput;

$root = dirname(__DIR__);

ini_set('display_errors', '0');
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Robots-Tag: noindex, nofollow');

$fail = static function (int $code, string $message): never {
    http_response_code($code);
    exit($message."\n");
};

// ---- Key (read from .env without booting Laravel) --------------------------
$environment = [];

foreach (@file($root.'/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    $line = trim($line);

    if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
        continue;
    }

    [$name, $value] = explode('=', $line, 2);
    $name = trim($name);
    $value = trim($value);

    if (strlen($value) >= 2) {
        $first = $value[0];
        $last = $value[strlen($value) - 1];

        if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
            $value = substr($value, 1, -1);
        }
    }

    $environment[$name] = $value;
}

$expected = $environment['SCRIPT_SECRET_KEY'] ?? '';

if ($expected === '') {
    $expected = $environment['CACHE_CLEAR_SECRET'] ?? '';
}

$provided = (string) (
    $_SERVER['HTTP_X_SCRIPT_KEY']
    ?? $_SERVER['HTTP_X_TASK_KEY']
    ?? $_GET['key']
    ?? $_GET['secret']
    ?? ''
);

if (strlen($expected) < 24) {
    $fail(503, 'Script key is not configured. Set SCRIPT_SECRET_KEY in .env.');
}

if (! hash_equals($expected, $provided)) {
    usleep(500_000); // slow down guessing
    $fail(403, 'Forbidden');
}

// ---- Flags -----------------------------------------------------------------
$force = ($_GET['force'] ?? '') === '1';
$dryRun = ($_GET['dry_run'] ?? '') === '1';
$timeout = min(max((int) ($_GET['timeout'] ?? 300), 30), 900);

@set_time_limit($timeout);
@ignore_user_abort(true);
ini_set('memory_limit', '1G');

// ---- Single run at a time --------------------------------------------------
$lock = fopen($root.'/storage/composer-install.lock', 'c');

if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
    $fail(409, 'Another install is already running.');
}

// ---- --if-stale: skip when composer.lock has not changed -------------------
$hashFile = $root.'/storage/composer-install.hash';
$lockHash = is_file($root.'/composer.lock') ? sha1_file($root.'/composer.lock') : '';

if (! $force && $lockHash !== '' && is_file($root.'/vendor/autoload.php')
    && @file_get_contents($hashFile) === $lockHash) {
    flock($lock, LOCK_UN);
    fclose($lock);
    exit("Up to date: composer.lock unchanged since the last install. Use force=1 to run anyway.\n");
}

// ---- composer.phar ---------------------------------------------------------
$phar = $root.'/storage/composer.phar';

if (! is_file($phar) && ! @copy('https://getcomposer.org/composer-stable.phar', $phar)) {
    flock($lock, LOCK_UN);
    fclose($lock);
    $fail(502, 'Could not download composer.phar (outbound requests may be blocked).');
}

putenv('COMPOSER_HOME='.$root.'/storage/composer-home');
putenv('COMPOSER_NO_INTERACTION=1');
putenv('COMPOSER_NO_AUDIT=1');
chdir($root);

require 'phar://'.$phar.'/vendor/autoload.php';

/** @var Symfony\Component\Console\Application $app */
/** @noinspection PhpUndefinedClassInspection */
$app = new Application; // @phpstan-ignore-line
$app->setAutoExit(false);

$args = [
    'command' => 'install',
    '--no-dev' => true,
    '--optimize-autoloader' => true,
    '--no-scripts' => true,
    '--no-interaction' => true,
    '--working-dir' => $root,
];

if ($dryRun) {
    $args['--dry-run'] = true;
}

$exit = $app->run(
    new ArrayInput($args),
    new StreamOutput(fopen('php://output', 'w'))
);

if ($exit === 0 && ! $dryRun) {
    file_put_contents($hashFile, $lockHash);

    // --no-scripts skipped package:discover; drop the stale caches so Laravel rebuilds them.
    foreach (['packages.php', 'services.php'] as $cache) {
        @unlink($root.'/bootstrap/cache/'.$cache);
    }
}

flock($lock, LOCK_UN);
fclose($lock);

echo "\nExit code: {$exit}\n";
http_response_code($exit === 0 ? 200 : 500);
