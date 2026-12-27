<?php
declare(strict_types=1);

if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}
// Bellek veya süre sınırı gibi yakalanamayan hatalarda boş sayfa yerine açıklama gösterilir; 500 kodunu ve günlük kaydını PHP verir.
register_shutdown_function(static function (): void {
    if (!in_array(error_get_last()['type'] ?? 0, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true) || headers_sent()) {
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="tr"><meta charset="utf-8"><title>Sayfa açılamadı</title><h1>Sayfa açılamadı</h1><p>İşlem sunucunun sınırlarını aştı veya yarıda kaldı. Biraz sonra yeniden deneyin.</p><a href="/">Ana sayfaya dön</a>';
});
// Sunucuda uygulama kodu web klasörünün yanındaki bet_app içindedir; geliştirmede depo kökündedir.
$appDirectory = is_dir(__DIR__ . '/../bet_app/app') ? __DIR__ . '/../bet_app' : __DIR__ . '/..';
require $appDirectory . '/app/bootstrap.php';
App\Core\App::run(__DIR__);
