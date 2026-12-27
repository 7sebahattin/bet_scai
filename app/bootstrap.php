<?php
declare(strict_types=1);

/** Sınıfları yükler ve ortak PHP ayarlarını yapar. Web ve testler ortak kullanır. */
const APP_ROOT = __DIR__ . '/..';

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1'); // Hata dökümünde işlev girdileri (şifre gibi) yer almasın
// Hostingin varsayılan günlüğü web klasöründe olabilir; uygulamanınki storage içindedir ve en çok iki dosyada 2'şer MB tutar.
$log = APP_ROOT . '/storage/logs/app.log';
is_dir(dirname($log)) || @mkdir(dirname($log), 0700, true);
if (is_file($log) && filesize($log) > 2_000_000) {
    @rename($log, dirname($log) . '/app.eski.log');
}
ini_set('error_log', $log);
unset($log);
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__ . '/Helpers/functions.php';
