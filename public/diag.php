<?php

declare(strict_types=1);

$expected = 'e41f8c2d9b7a4e6f1c3d5a8b0e2f4c6d';

if (! hash_equals($expected, (string) ($_GET['token'] ?? ''))) {
    http_response_code(404);
    exit('Not found');
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$root = dirname(__DIR__);
$result = [
    'php' => PHP_VERSION,
    'doc_root' => $_SERVER['DOCUMENT_ROOT'] ?? null,
    'root_exists' => is_dir($root),
    'vendor_dir' => is_dir($root.'/vendor'),
    'vendor_autoload' => is_file($root.'/vendor/autoload.php') ? filesize($root.'/vendor/autoload.php') : null,
    'framework_application' => is_file($root.'/vendor/laravel/framework/src/Illuminate/Foundation/Application.php')
        ? filesize($root.'/vendor/laravel/framework/src/Illuminate/Foundation/Application.php')
        : null,
    'env_file' => is_file($root.'/.env') ? filesize($root.'/.env') : null,
    'bootstrap_cache' => array_values(array_map(
        static fn (string $file): string => basename($file),
        glob($root.'/bootstrap/cache/*.php') ?: [],
    )),
    'storage_writable' => is_writable($root.'/storage'),
    'views_writable' => is_writable($root.'/storage/framework/views'),
];

if (is_file($root.'/bootstrap/cache/packages.php')) {
    $result['packages_cache'] = file_get_contents($root.'/bootstrap/cache/packages.php');
}

$autoloaded = false;

try {
    require $root.'/vendor/autoload.php';
    $autoloaded = true;
    $result['autoload'] = 'ok: '.(\Composer\InstalledVersions::getPrettyVersion('laravel/framework') ?? 'unknown');
} catch (Throwable $e) {
    $result['autoload'] = get_class($e).': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine();
}

if ($autoloaded) {
    try {
        $app = require $root.'/bootstrap/app.php';
        $result['app'] = 'ok';

        try {
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();
            $result['console_kernel'] = 'ok';
        } catch (Throwable $e) {
            $result['console_kernel'] = get_class($e).': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine();
        }

        try {
            $http = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $response = $http->handle(Illuminate\Http\Request::create('/up', 'GET'));
            $result['http_up'] = [
                'status' => $response->getStatusCode(),
                'length' => strlen((string) $response->getContent()),
                'content_type' => $response->headers->get('Content-Type'),
            ];
        } catch (Throwable $e) {
            $result['http_up'] = get_class($e).': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine();
        }
    } catch (Throwable $e) {
        $result['app'] = get_class($e).': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine();
    }
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
