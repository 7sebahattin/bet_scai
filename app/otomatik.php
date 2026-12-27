<?php
declare(strict_types=1);

/** Hosting zamanlayıcısının (cron) çağırdığı dosya: eksik verileri indirir. Web'den erişilemez. */
if (isset($_SERVER['REQUEST_METHOD'])) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Migrator;
use App\Football\SyncService;
use App\Services\Automation;

set_time_limit(0);
try {
    $db = Database::connect(Config::load(dirname((string) realpath(APP_ROOT)) . '/bet-ayar.php'));
    if ((new Migrator($db, APP_ROOT . '/database/migrations'))->pending() !== []) {
        exit("Veritabanı güncellemesi bekliyor.\n");
    }
    $result = Automation::run($db, new SyncService($db), 600);
    echo "{$result['done']} dosya işlendi, {$result['failed']} hata, {$result['left']} kaldı.\n";
} catch (Throwable $e) {
    Logger::exception($e);
    fwrite(STDERR, "Güncelleme çalışmadı. Ayrıntı günlükte.\n");
    exit(1);
}
