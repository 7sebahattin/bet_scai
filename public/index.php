<?php
declare(strict_types=1);

if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}
// Sunucuda uygulama kodu web klasörünün yanındaki bet_app içindedir; geliştirmede depo kökündedir.
$appDirectory = is_dir(__DIR__ . '/../bet_app/app') ? __DIR__ . '/../bet_app' : __DIR__ . '/..';
require $appDirectory . '/app/bootstrap.php';
App\Core\App::run(__DIR__);
