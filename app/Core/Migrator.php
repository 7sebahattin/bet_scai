<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Sürümlü SQL dosyalarını sırayla uygular.
 * MySQL tablo komutlarını geri alamadığı için ilerleme komut komut saklanır;
 * yarıda kalan bir göç, kaldığı komuttan sürer.
 */
final class Migrator
{
    public function __construct(private readonly Database $db, private readonly string $directory)
    {
    }

    /** @return list<string> */
    public function pending(): array
    {
        $done = $this->records();
        $pending = [];
        foreach ($this->files() as $version => $sql) {
            $record = $done[$version] ?? null;
            if ($record !== null && $record['checksum'] !== hash('sha256', $sql)) {
                throw new RuntimeException("Uygulanmış göç dosyası sonradan değişmiş: $version");
            }
            if ($record === null || $record['applied_at'] === null) {
                $pending[] = $version;
            }
        }
        return $pending;
    }

    /** @return list<string> Uygulanan sürümler */
    public function migrate(): array
    {
        if ((int) $this->db->value("SELECT GET_LOCK('bet_migrate', 5)") !== 1) {
            throw new RuntimeException('Başka bir veritabanı güncellemesi sürüyor.');
        }
        try {
            $this->db->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(100) NOT NULL PRIMARY KEY,
                checksum CHAR(64) NOT NULL,
                statements_done INT UNSIGNED NOT NULL DEFAULT 0,
                applied_at DATETIME NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pending = $this->pending();
            $files = $this->files();
            foreach ($pending as $version) {
                $this->apply($version, $files[$version]);
            }
            return $pending;
        } finally {
            $this->db->value("SELECT RELEASE_LOCK('bet_migrate')");
        }
    }

    /** @return array<string, array<string, mixed>> */
    public function records(): array
    {
        if (!$this->db->tableExists('schema_migrations')) {
            return [];
        }
        return array_column($this->db->rows('SELECT * FROM schema_migrations ORDER BY version'), null, 'version');
    }

    private function apply(string $version, string $sql): void
    {
        $this->db->run('INSERT IGNORE INTO schema_migrations (version, checksum) VALUES (?, ?)', [$version, hash('sha256', $sql)]);
        $done = (int) $this->db->value('SELECT statements_done FROM schema_migrations WHERE version = ?', [$version]);
        foreach (array_slice($this->statements($sql), $done) as $statement) {
            $this->db->pdo->exec($statement);
            $this->db->run('UPDATE schema_migrations SET statements_done = statements_done + 1 WHERE version = ?', [$version]);
        }
        $this->db->run('UPDATE schema_migrations SET applied_at = ? WHERE version = ?', [utc_now(), $version]);
    }

    /** Göç dosyalarında her komut, satır sonundaki noktalı virgülle biter. @return list<string> */
    private function statements(string $sql): array
    {
        $sql = (string) preg_replace('/^--.*$/m', '', $sql);
        return array_values(array_filter(array_map('trim', preg_split('/;\s*(?:\n|$)/', $sql) ?: [])));
    }

    /** @return array<string, string> */
    private function files(): array
    {
        $files = [];
        foreach (glob($this->directory . '/*.sql') ?: [] as $path) {
            $files[basename($path, '.sql')] = (string) file_get_contents($path);
        }
        if ($files === []) {
            throw new RuntimeException('Göç dosyaları bulunamadı.');
        }
        ksort($files, SORT_STRING);
        return $files;
    }
}
