<?php

declare(strict_types=1);

/**
 * One-time / guarded bootstrap helper for hosts without SSH.
 * - Verifies .env exists and has APP_KEY (does NOT overwrite .env).
 * - Ensures required storage/ and bootstrap/cache/ directories exist.
 * - Creates public/storage symlink if missing (falls back to reporting if blocked).
 */

use App\Services\Scripts\ScriptRunner;

$app = require __DIR__.'/_bootstrap.php';

$root = dirname(__DIR__, 2);
$runner = $app->make(ScriptRunner::class);
$configuredKey = (string) config('scripts.task_key');
$providedKey = $runner->keyFromRequest();

header('Content-Type: text/plain; charset=utf-8');

if ($configuredKey === '' || $providedKey === null || ! hash_equals($configuredKey, $providedKey)) {
    http_response_code(403);
    exit("Unauthorized: invalid or missing key.\n");
}

if (! (bool) config('app.maintenance_mode.enabled', false)) {
    http_response_code(409);
    exit("Setup can only run while maintenance mode is enabled. Enable maintenance mode and try again.\n");
}

$dirs = [
    'storage/app/public',
    'storage/framework/cache/data',
    'storage/framework/sessions',
    'storage/framework/views',
    'storage/logs',
    'bootstrap/cache',
];

foreach ($dirs as $dir) {
    $full = $root.'/'.$dir;
    if (! is_dir($full) && ! @mkdir($full, 0775, true) && ! is_dir($full)) {
        echo "[ERR] Could not create {$dir}\n";
    } else {
        echo "[OK]  {$dir}\n";
    }
}

$envPath = $root.'/.env';
if (! is_file($envPath)) {
    echo "[ERR] Missing .env on server. Create it manually with APP_KEY and DB credentials.\n";
} else {
    $env = (string) file_get_contents($envPath);
    if (! preg_match('/^APP_KEY=base64:.+/m', $env)) {
        echo "[WARN] APP_KEY is missing or not base64:... in .env\n";
    } else {
        echo "[OK]  .env has APP_KEY\n";
    }
}

$link = $root.'/public/storage';
$target = $root.'/storage/app/public';
if (is_link($link) || is_dir($link)) {
    echo "[OK]  public/storage already exists\n";
} elseif (@symlink($target, $link)) {
    echo "[OK]  Created public/storage symlink\n";
} else {
    echo "[WARN] symlink() blocked by host; copy public assets into public/storage during deploy.\n";
}
