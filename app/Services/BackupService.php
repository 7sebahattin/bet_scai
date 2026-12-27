<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use PDO;
use Pdo\Mysql;
use RuntimeException;
use Throwable;

/** Veritabanının sıkıştırılmış SQL yedeği. Dosyalar web'den erişilemeyen storage/backups içindedir. */
final class BackupService
{
    /** En yeni bu kadar yedek saklanır. */
    public const KEEP = 10;
    private const EVERY_HOURS = 24;
    private const LAST_TRY = 'yedek_denemesi';
    /** Yalnızca yapısı yedeklenen günlük tabloları. */
    private const WITHOUT_ROWS = ['login_attempts', 'api_request_logs'];
    private const CHUNK = 400_000;

    /** Testler değiştirebilir. */
    public static ?string $directory = null;

    public function __construct(private readonly Database $db)
    {
    }

    /** Yedek alır, eskileri siler ve dosya adını döndürür. */
    public function create(): string
    {
        if ((int) $this->db->value("SELECT GET_LOCK('bet_backup', 0)") !== 1) {
            throw new RuntimeException('Başka bir yedekleme sürüyor.');
        }
        @set_time_limit(300);
        $name = 'bet-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sql.gz';
        $temporary = self::directory() . "/$name.tmp";
        $old = umask(0077);
        $file = false;
        try {
            if (!is_dir(self::directory()) && !@mkdir(self::directory(), 0700, true)) {
                throw new RuntimeException('Yedek klasörü açılamadı.');
            }
            $file = @gzopen($temporary, 'wb6');
            if ($file === false) {
                throw new RuntimeException('Yedek dosyası açılamadı.');
            }
            $this->dump($file);
            $closed = gzclose($file);
            $file = false;
            if (!$closed || !self::complete($temporary) || !@rename($temporary, self::directory() . "/$name")) {
                throw new RuntimeException('Yedek dosyası tamamlanamadı. Disk alanı dolmuş olabilir.');
            }
        } finally {
            if ($file !== false) {
                @gzclose($file);
            }
            @unlink($temporary);
            umask($old);
            $this->db->value("SELECT RELEASE_LOCK('bet_backup')");
        }
        foreach (array_slice($this->all(), self::KEEP) as $extra) {
            @unlink(self::directory() . '/' . $extra['name']);
        }
        // Yarıda kesilen isteklerden kalanlar
        foreach (glob(self::directory() . '/bet-*.tmp') ?: [] as $left) {
            if ((int) @filemtime($left) < time() - 3600) {
                @unlink($left);
            }
        }
        return $name;
    }

    /** Günde bir kez kendiliğinden yedek alır. Hata, çağıran işi durdurmaz; bir saat sonra yeniden denenir. */
    public function daily(): void
    {
        $newest = $this->all()[0]['time'] ?? 0;
        if ($newest > time() - self::EVERY_HOURS * 3600) {
            return;
        }
        $this->db->run('INSERT IGNORE INTO app_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)', [self::LAST_TRY, '1', '2000-01-01 00:00:00']);
        if ($this->db->run('UPDATE app_settings SET updated_at = ? WHERE setting_key = ? AND updated_at < ?', [utc_now(), self::LAST_TRY, gmdate('Y-m-d H:i:s', time() - 3600)])->rowCount() === 0) {
            return;
        }
        try {
            $this->create();
        } catch (Throwable $e) {
            Logger::exception($e);
        }
    }

    /** @return list<array{name: string, time: int, size: int}> En yeni önce */
    public function all(): array
    {
        $list = [];
        foreach (glob(self::directory() . '/bet-*.sql.gz') ?: [] as $path) {
            if (preg_match('/^bet-(\d{8})-(\d{6})-[a-f0-9]{6}\.sql\.gz$/D', basename($path), $m) === 1) {
                $list[] = ['name' => $m[0], 'time' => (int) strtotime("$m[1]T$m[2]Z"), 'size' => (int) @filesize($path)];
            }
        }
        usort($list, static fn (array $a, array $b): int => $b['name'] <=> $a['name']);
        return $list;
    }

    /** Yalnızca listedeki bir yedeğin yolu; başka ad verilirse null. */
    public function path(string $name): ?string
    {
        return in_array($name, array_column($this->all(), 'name'), true) ? self::directory() . '/' . $name : null;
    }

    private static function directory(): string
    {
        return self::$directory ?? APP_ROOT . '/storage/backups';
    }

    /** @param resource $file */
    private function dump($file): void
    {
        $write = static function (string $text) use ($file): void {
            if (gzwrite($file, $text) !== strlen($text)) {
                throw new RuntimeException('Yedek yazılamadı. Disk alanı dolmuş olabilir.');
            }
        };
        $pdo = $this->db->pdo;
        $write('-- bet.scai.tr veritabanı yedeği, ' . utc_now() . " UTC\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\n");
        // Yedek sürerken yazılanlar karışmasın: bütün tablolar aynı andaki halleriyle okunur.
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        try {
            foreach ($this->db->rows("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME") as $row) {
                $this->table($row['t'], $write);
            }
        } finally {
            $pdo->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, true);
            $pdo->exec('COMMIT');
        }
        $write("\nSET FOREIGN_KEY_CHECKS = 1;\n-- Yedek tamam\n");
    }

    private function table(string $table, callable $write): void
    {
        $pdo = $this->db->pdo;
        $create = $this->db->row("SHOW CREATE TABLE `$table`")['Create Table'];
        $write("\nDROP TABLE IF EXISTS `$table`;\n$create;\n");
        if (in_array($table, self::WITHOUT_ROWS, true)) {
            return;
        }
        // Hesaplanan sütunlara değer yazılamaz.
        $columns = '`' . implode('`, `', array_column($this->db->rows("SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND EXTRA NOT LIKE '%GENERATED%' ORDER BY ORDINAL_POSITION", [$table]), 'c')) . '`';
        // Satırlar belleğe toplanmadan tek tek okunur.
        $pdo->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, false);
        $rows = $pdo->query("SELECT $columns FROM `$table`", PDO::FETCH_NUM);
        $buffer = '';
        foreach ($rows as $row) {
            $values = array_map(static fn (mixed $v): string => match (true) {
                $v === null => 'NULL',
                is_int($v) => (string) $v,
                is_float($v) => var_export($v, true),
                default => $pdo->quote((string) $v),
            }, $row);
            $buffer .= ($buffer === '' ? "INSERT INTO `$table` ($columns) VALUES\n(" : ",\n(") . implode(', ', $values) . ')';
            if (strlen($buffer) > self::CHUNK) {
                $write($buffer . ";\n");
                $buffer = '';
            }
        }
        $rows->closeCursor();
        $pdo->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, true);
        if ($buffer !== '') {
            $write($buffer . ";\n");
        }
    }

    /** Dosya baştan sona açılıyor ve son satırı yerinde mi? */
    private static function complete(string $path): bool
    {
        $file = @gzopen($path, 'rb');
        if ($file === false) {
            return false;
        }
        $end = '';
        while (!gzeof($file)) {
            $part = @gzread($file, 262_144);
            if ($part === false || $part === '') {
                break;
            }
            $end = substr($end . $part, -40);
        }
        gzclose($file);
        return str_ends_with($end, "-- Yedek tamam\n");
    }
}
