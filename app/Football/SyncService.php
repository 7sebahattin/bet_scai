<?php
declare(strict_types=1);

namespace App\Football;

use App\Core\Database;
use App\Core\Logger;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/** Dosyaları düğmeyle, her birini günde en çok bir kez indirir ve işler. */
final class SyncService
{
    private const RETRY_MINUTES = 10;

    public function __construct(private readonly Database $db, private readonly Downloader $downloader = new Downloader())
    {
    }

    /** @return array<string, array<string, mixed>> Dosyalar; "due": güncellenmesi gerekiyor */
    public function files(): array
    {
        $records = array_column($this->db->rows('SELECT * FROM data_files'), null, 'file_key');
        $baseUrls = array_column($this->db->rows('SELECT code, base_url FROM data_sources'), 'base_url', 'code');
        $files = [];
        foreach (DataFiles::all() as $key => $file) {
            $record = $records[$key] ?? null;
            $files[$key] = $file + [
                'imported_at' => $record['imported_at'] ?? null,
                'message' => $record['message'] ?? '',
                'failed' => ($record['failed_at'] ?? null) !== null,
                'url' => $baseUrls[$file['source']] . $file['path'],
                'due' => $this->isDue($file, $record),
            ];
        }
        return $files;
    }

    /** @return array{ok: bool, message: string, stop: bool} */
    public function sync(string $key): array
    {
        $file = DataFiles::all()[$key] ?? null;
        if ($file === null) {
            return ['ok' => false, 'message' => 'Böyle bir dosya yok.', 'stop' => true];
        }
        if ((int) $this->db->value("SELECT GET_LOCK('bet_scai_sync', 5)") !== 1) {
            return ['ok' => false, 'message' => 'Başka bir güncelleme sürüyor. Bitince tekrar deneyin.', 'stop' => true];
        }
        try {
            return $this->syncLocked($key, $file);
        } finally {
            $this->db->value("SELECT RELEASE_LOCK('bet_scai_sync')");
        }
    }

    /** Elle yüklenen football-data.co.uk dosyası; lig ve sezon içerikten anlaşılır. */
    public function importUpload(string $content): string
    {
        $importer = new ResultsImporter($this->db);
        $message = $importer->import($content);
        // Listede de güncel görünsün; aynı dosya bugün yeniden indirilmesin.
        foreach (array_intersect($importer->fileKeys(), array_keys(DataFiles::all())) as $key) {
            $this->db->run("INSERT INTO data_files (file_key, data_source_id, imported_at, message) SELECT ?, id, ?, ? FROM data_sources WHERE code = 'football_data_uk'
                ON DUPLICATE KEY UPDATE imported_at = VALUES(imported_at), message = VALUES(message), failed_at = NULL", [$key, utc_now(), 'Elle yüklendi. ' . $message]);
        }
        return $message;
    }

    /** @param array<string, mixed> $file @return array{ok: bool, message: string, stop: bool} */
    private function syncLocked(string $key, array $file): array
    {
        $record = $this->db->row('SELECT * FROM data_files WHERE file_key = ?', [$key]);
        if (!$this->isDue($file, $record)) {
            return ['ok' => true, 'message' => 'Zaten güncel.', 'stop' => false];
        }
        if (($record['failed_at'] ?? null) !== null && strtotime($record['failed_at'] . ' UTC') > time() - self::RETRY_MINUTES * 60) {
            return ['ok' => false, 'message' => 'Az önce denendi: ' . $record['message'] . ' ' . self::RETRY_MINUTES . ' dakika sonra tekrar deneyin.', 'stop' => false];
        }
        $source = $this->db->row('SELECT id, base_url FROM data_sources WHERE code = ?', [$file['source']]);
        $sourceId = (int) $source['id'];
        $this->db->run('INSERT IGNORE INTO data_files (file_key, data_source_id) VALUES (?, ?)', [$key, $sourceId]);
        try {
            $content = $this->content($key, $file, $sourceId, (string) $source['base_url'], $record);
            $message = $file['source'] === 'openfootball'
                ? (new ScheduleImporter($this->db))->import($content, $file['league'], $file['season'])
                : (new ResultsImporter($this->db))->import($content);
            $this->db->run('UPDATE data_files SET imported_at = ?, failed_at = NULL, message = ? WHERE file_key = ?', [utc_now(), $message, $key]);
            return ['ok' => true, 'message' => $message, 'stop' => false];
        } catch (Throwable $e) {
            $known = $e instanceof DownloadError || $e instanceof FormatError;
            if (!$known) {
                Logger::exception($e);
            }
            $message = $known ? $e->getMessage() : 'Dosya işlenemedi. Ayrıntı sunucudaki günlüğe yazıldı.';
            $this->db->run('UPDATE data_files SET failed_at = ?, message = ? WHERE file_key = ?', [utc_now(), $message, $key]);
            return ['ok' => false, 'message' => $message, 'stop' => $e instanceof DownloadError && $e->stop];
        }
    }

    /** Bugün indirilmiş ama işlenememiş dosya için kaynağa ikinci istek gitmez. */
    private function content(string $key, array $file, int $sourceId, string $baseUrl, ?array $record): string
    {
        $path = APP_ROOT . '/storage/cache/' . $key . '.dat';
        if ($this->isToday($record['downloaded_at'] ?? null) && is_file($path)) {
            $this->log($sourceId, $file['path'], 200, 0, null, true);
            return (string) file_get_contents($path);
        }
        $start = hrtime(true);
        try {
            $content = $this->downloader->get($baseUrl . $file['path']);
        } catch (DownloadError $e) {
            $this->log($sourceId, $file['path'], $e->httpStatus, $this->elapsed($start), $e->logCode, false);
            throw $e;
        }
        $this->log($sourceId, $file['path'], 200, $this->elapsed($start), null, false);
        if (!is_dir(dirname($path))) {
            @mkdir(dirname($path), 0700, true);
        }
        if (@file_put_contents($path, $content, LOCK_EX) !== false) {
            $this->db->run('UPDATE data_files SET downloaded_at = ? WHERE file_key = ?', [utc_now(), $key]);
        }
        return $content;
    }

    private function log(int $sourceId, string $endpoint, int $status, int $duration, ?string $error, bool $cacheHit): void
    {
        $this->db->run('INSERT INTO api_request_logs (data_source_id, endpoint, params_hash, http_status, duration_ms, cache_hit, error_code, requested_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$sourceId, $endpoint, hash('sha256', $endpoint), $status === 0 ? null : $status, $duration, (int) $cacheHit, $error, utc_now()]);
        if (!$cacheHit) {
            $this->db->run('INSERT INTO api_usage_daily (data_source_id, usage_date, request_count) VALUES (?, ?, 1)
                ON DUPLICATE KEY UPDATE request_count = request_count + 1', [$sourceId, gmdate('Y-m-d')]);
        }
    }

    /** @param array<string, mixed> $file @param array<string, mixed>|null $record */
    private function isDue(array $file, ?array $record): bool
    {
        $imported = $record['imported_at'] ?? null;
        if ($imported === null || ($record['failed_at'] ?? null) !== null) {
            return true;
        }
        if ($file['history']) {
            // Biten sezon, bittikten sonra (temmuz) bir kez alınır.
            return $imported < ($file['season'] + 1) . '-07-01';
        }
        return !$this->isToday($imported);
    }

    private function isToday(?string $utc): bool
    {
        return $utc !== null && local_time($utc, 'Y-m-d') === (new DateTimeImmutable('now', new DateTimeZone('Europe/Istanbul')))->format('Y-m-d');
    }

    private function elapsed(int $start): int
    {
        return intdiv(hrtime(true) - $start, 1_000_000);
    }
}
