<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Football\DataFiles;
use App\Football\SyncService;

/** Verilerin kendiliğinden indirilmesi: hosting zamanlayıcısı app/otomatik.php dosyasını, açık sayfalar /otomatik adresini çağırır. */
final class Automation
{
    /** İstek kayıtları bu kadar gün saklanır. */
    private const LOG_DAYS = 90;
    private const ANALYSIS_HOURS = 3;
    private const LAST_ANALYSIS = 'otomatik_analiz';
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
        self::process($db);
        $learning = new LearningService($db);
        while ($learning->running() !== null && time() < $end) {
            if ($learning->advance(max(1, min(30, $end - time())))['busy']) {
                break; // Açık bir sayfa sürdürüyor
            }
        }
        // Son dakikalar, inen maçların geriye dönük tahminine kalır.
        $sync->archive($end - 90);
        (new ArchiveModel($db))->update($end);
        return $total;
    }

    /** İnen sonuçları işler ve yaklaşan maçların tahminini günceller. */
    public static function process(Database $db): void
    {
        (new BetService($db))->settle();
        (new ResultService($db))->settle();
        self::analyse($db);
        (new PaperService($db))->run();
        (new BackupService($db))->daily();
    }

    /** Bir gün içinde başlayacak maçları 3 saatte bir kendiliğinden analiz eder; böylece başarı yalnızca seçilen değil bütün maçlarla ölçülür. */
    private static function analyse(Database $db): void
    {
        $user = $db->value('SELECT id FROM users ORDER BY id LIMIT 1');
        $before = gmdate('Y-m-d H:i:s', time() - self::ANALYSIS_HOURS * 3600);
        $db->run('INSERT IGNORE INTO app_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)', [self::LAST_ANALYSIS, '1', '2000-01-01 00:00:00']);
        // Satırı güncelleyebilen istek analizi üstlenir, aynı anda gelen ikincisi atlar.
        if ($user === false || $db->run('UPDATE app_settings SET updated_at = ? WHERE setting_key = ? AND updated_at < ?', [utc_now(), self::LAST_ANALYSIS, $before])->rowCount() === 0) {
            return;
        }
        $dates = $db->rows("SELECT DISTINCT q.code AS sport, m.match_date FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
            WHERE l.is_active = 1 AND m.status = 'scheduled' AND m.kickoff_at > ? AND m.kickoff_at <= ? ORDER BY m.match_date", [utc_now(), gmdate('Y-m-d H:i:s', time() + 86400)]);
        foreach ($dates as $d) {
            if ($d['sport'] === 'football') {
                (new FootballAnalysis($db))->run((int) $user, $d['match_date'], array_keys(DataFiles::LEAGUES), ['market' => '', 'min_probability' => 0, 'otomatik' => true]);
            } else {
                (new BasketballAnalysis($db))->run((int) $user, $d['match_date'], 0, true);
            }
        }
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
