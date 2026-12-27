<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Football\SyncService;

/** Verilerin kendiliğinden indirilmesi: hosting zamanlayıcısı app/otomatik.php dosyasını, açık sayfalar /otomatik adresini çağırır. */
final class Automation
{
    /** İstek kayıtları bu kadar gün saklanır. */
    private const LOG_DAYS = 90;
    private const LAST_RUN = 'otomatik_son_calisma';

    /** Zamanlayıcı turu. Süre dolunca durur, kalanını sonraki tur alır. @return array{done: int, failed: int, left: int} */
    public static function run(Database $db, SyncService $sync, int $maxSeconds): array
    {
        $db->run('INSERT INTO app_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)', [self::LAST_RUN, '1', utc_now()]);
        $db->run('DELETE FROM api_request_logs WHERE requested_at < ? LIMIT 5000', [gmdate('Y-m-d H:i:s', time() - self::LOG_DAYS * 86400)]);
        $end = time() + $maxSeconds;
        $total = ['done' => 0, 'failed' => 0, 'left' => 0];
        do {
            $step = $sync->next();
            $total['left'] = $step['left'];
            if ($step['done']) {
                break;
            }
            if ($step['wait'] === 0) {
                $total[$step['ok'] ? 'done' : 'failed']++;
            } elseif (time() + $step['wait'] < $end) {
                sleep($step['wait']);
            } else {
                break;
            }
        } while (time() < $end);
        (new BetService($db))->settle();
        return $total;
    }

    /** Zamanlayıcı en son ne zaman çalıştı? UTC */
    public static function lastRun(Database $db): ?string
    {
        return $db->value('SELECT updated_at FROM app_settings WHERE setting_key = ?', [self::LAST_RUN]) ?: null;
    }

    /** Hosting panelindeki Cron İşleri ekranına yapıştırılacak komut. */
    public static function command(): string
    {
        $php = dirname(PHP_BINARY) . '/php';
        return (PHP_BINARY !== '' && @is_executable($php) ? $php : '/usr/local/bin/php') . ' -q ' . (realpath(APP_ROOT) ?: APP_ROOT) . '/app/otomatik.php >/dev/null 2>&1';
    }
}
