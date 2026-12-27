<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Ayarlar sayfasındaki "Site durumu": kendiliğinden yürüyen işler aksadı mı, hata veya yabancı giriş denemesi var mı? */
final class HealthService
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array{name: string, ok: bool, value: string, hint: string}> */
    public function checks(): array
    {
        $ago = static fn (int $hours): string => gmdate('Y-m-d H:i:s', time() - $hours * 3600);
        $backup = (new BackupService($this->db))->all()[0]['time'] ?? null;
        $cron = Automation::lastRun($this->db);
        $data = $this->db->value('SELECT MAX(imported_at) FROM data_files') ?: null;
        $failures = (int) $this->db->value('SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND attempted_at > ?', [$ago(30 * 24)]);
        $errors = count(array_filter($this->log(), static fn (array $l): bool => $l['time'] > time() - 7 * 86400));
        $line = static fn (string $name, bool $ok, string $value, string $hint): array => ['name' => $name, 'ok' => $ok, 'value' => $value, 'hint' => $ok ? '' : $hint];
        return [
            $line('Son yedek', $backup !== null && $backup > time() - 48 * 3600, $backup === null ? 'Yok' : local_time(gmdate('Y-m-d H:i:s', $backup)), 'Aşağıdan "Şimdi yedek al" düğmesine basın.'),
            $line('Zamanlayıcı', $cron !== null && $cron > $ago(26), $cron === null ? 'Kurulmadı' : local_time($cron), 'Site kapalıyken veri inmez ve yedek alınmaz. Kurulumu Veri Kaynakları sayfasında yazıyor.'),
            $line('Son veri', $data !== null && $data > $ago(48), $data === null ? 'Yok' : local_time($data), 'İki gündür yeni veri inmedi. Veri Kaynakları sayfasına bakın.'),
            $line('Son 7 günün hataları', $errors === 0, (string) $errors, 'Ayrıntısı aşağıdaki hata kayıtlarında.'),
            $line('Hatalı giriş, 30 gün', $failures <= 20, (string) $failures, 'Başkası şifrenizi deniyor olabilir. Deneme sınırı koruyor; şifreniz başka bir sitede de kullanılıyorsa değiştirin.'),
        ];
    }

    /** Günlüğün son kayıtları, en yeni önce. Gizli değerler yazılırken silinir. @return list<array{time: int, text: string}> */
    public function log(int $limit = 50): array
    {
        $path = (string) ini_get('error_log');
        $size = $path !== '' && is_file($path) ? (int) filesize($path) : 0;
        if ($size === 0) {
            return [];
        }
        $text = (string) @file_get_contents($path, false, null, max(0, $size - 65_536));
        $list = [];
        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^\[([^\]]+)\] (.+)$/', $line, $m) === 1 && ($time = strtotime($m[1])) !== false) {
                $list[] = ['time' => $time, 'text' => mb_strimwidth(mb_scrub($m[2]), 0, 400, '...')];
            }
        }
        return array_slice(array_reverse($list), 0, $limit);
    }
}
