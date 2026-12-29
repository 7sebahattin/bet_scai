<?php
declare(strict_types=1);

namespace App\Football;

use App\Basketball\NbaFiles;
use App\Basketball\NbaImporter;
use App\Basketball\NbaReader;
use App\Core\ApiKeys;
use App\Core\Database;
use App\Core\Logger;
use App\Odds\IddaaBulletin;
use App\Odds\OddsFiles;
use App\Odds\OddsImporter;
use App\Odds\OddsPapi;
use App\Odds\OddsPapiImporter;
use App\Odds\OddsPapiReader;
use App\Odds\OddsReader;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/** Sıradaki dosyayı indirir ve işler. Zamanlayıcı ve açık sayfalar çağırır; aynı anda yalnızca biri çalışır. */
final class SyncService
{
    private const RETRY_MINUTES = 10;
    /** İstek sınırı dolunca beklenen süre ve arada hiç veri alınamadan en çok kaç kez denendiği. */
    private const LIMIT_WAIT = 65;
    private const LIMIT_TRIES = 4;
    /** Son 10 dakikada sınır dolduysa istekler arasındaki süre bu kadar katına çıkar. */
    private const SLOWDOWN = 2;
    /** Oynanan haftalar en çok bu sıklıkta yenilenir. */
    private const ROUND_HOURS = 3;
    /** Bugünden kaç gün sonrasına kadarki haftaların kesin saati alınır. */
    private const DAYS_AHEAD = 10;
    /** Uzak haftalar da ara sıra yenilenir; maçlar öne alınabiliyor. */
    private const FAR_ROUND_DAYS = 14;

    /** balldontlie dakikada 5 isteğe izin verir. */
    private const NBA_PAUSE = 13;
    /** Oynanmakta olan NBA günleri: bugünden kaç gün öncesi ve sonrası. */
    private const NBA_DAYS = [-4, 7];

    /** OddsPapi istekleri arasındaki süre; geçmiş oranlarda daha uzundur. */
    private const PAPI_PAUSE = 2;
    private const ARCHIVE_PAUSE = 5;
    private const ARCHIVE_EMPTY = 30;
    private const ARCHIVE_KEY = 'papi-arsiv';

    /** @param int $pauseSeconds TheSportsDB dakikada 30 isteğe izin verir; istekler arasında beklenir. */
    public function __construct(private readonly Database $db, private readonly Downloader $downloader = new Downloader(), private readonly int $pauseSeconds = 3)
    {
    }

    /** @return array<string, array<string, mixed>> İndirilmesi gereken dosyalar, öncelik sırasıyla */
    public function due(): array
    {
        $current = DataFiles::currentSeason();
        $records = array_column($this->db->rows('SELECT * FROM data_files'), null, 'file_key');
        $due = [];
        foreach (DataFiles::seasons($current) as $key => $file) {
            $imported = $records[$key]['imported_at'] ?? null;
            // Biten sezon bir kez (bittikten sonra), süren sezon günde bir kez alınır.
            if ($imported === null || ($file['season'] === $current ? !$this->isToday($imported) : local_time($imported, 'Y-m-d') < ($file['season'] + 1) . '-07-01')) {
                $due[$file['season'] === $current ? 0 : 2][$key] = $file;
            }
        }
        foreach ($this->openRounds() as $round) {
            $season = (int) substr($round['label'], 0, 4);
            $key = "hafta-{$round['code']}-$season-{$round['round']}";
            $imported = $records[$key]['imported_at'] ?? null;
            [$order, $wait] = match (true) {
                $season !== $current => [3, 30 * 86400],
                (bool) $round['is_near'] => [1, self::ROUND_HOURS * 3600],
                default => [4, self::FAR_ROUND_DAYS * 86400],
            };
            if ($imported === null || strtotime($imported . ' UTC') < time() - $wait) {
                $due[$order][$key] = DataFiles::round($round['code'], $season, (int) $round['round']);
            }
        }
        foreach ($this->nbaFiles($current, $records) as $order => $files) {
            $due[$order] = ($due[$order] ?? []) + $files;
        }
        if (($odds = OddsFiles::due($this->db, $records) + IddaaBulletin::due($this->db, $records) + OddsPapi::due($this->db, $records)) !== []) {
            $due[1] = ($due[1] ?? []) + $odds;
        }
        ksort($due);
        $due = array_merge(...array_values($due) ?: [[]]);

        // Az önce hata veren dosyalar ve yanıt vermeyen kaynaklar bir süre denenmez.
        $blocked = $this->blockedSources();
        $since = gmdate('Y-m-d H:i:s', time() - self::RETRY_MINUTES * 60);
        return array_filter($due, static fn (array $file, string $key): bool => !isset($blocked[$file['source']]) && ($records[$key]['failed_at'] ?? '') < $since, ARRAY_FILTER_USE_BOTH);
    }

    /** @return array{done: bool, ok: bool, title: string, message: string, left: int, wait: int} wait: sonraki istekten önce beklenecek saniye */
    public function next(): array
    {
        if ((int) $this->db->value("SELECT GET_LOCK('bet_scai_sync', 5)") !== 1) {
            return ['done' => true, 'ok' => false, 'title' => '', 'message' => 'Başka bir güncelleme sürüyor. Bitince tekrar deneyin.', 'left' => 0, 'wait' => 0];
        }
        try {
            $due = $this->due();
            if ($due === []) {
                return ['done' => true, 'ok' => true, 'title' => '', 'message' => '', 'left' => 0, 'wait' => 0];
            }
            // Bir kaynak beklerken diğerinin dosyası alınır.
            $waits = [];
            foreach ($due as $file) {
                $waits[$file['source']] ??= $this->sourceWait($file['source']);
            }
            $key = (string) array_find_key($due, static fn (array $file): bool => $waits[$file['source']] === min($waits));
            $wait = min($waits);
            [$ok, $message] = $wait > 0 ? [true, ''] : $this->process($key, $due[$key]);
            $left = $this->due();
            if (!$ok && isset($left[$key])) {
                // İstek sınırı doldu: dosya sırada kalır, süre dolunca yeniden istenir.
                [$ok, $wait] = [true, $this->limitWait($due[$key]['source'])];
            }
            return ['done' => false, 'ok' => $ok, 'title' => $due[$key]['title'], 'message' => $message, 'left' => count($left), 'wait' => $wait];
        } finally {
            $this->db->value("SELECT RELEASE_LOCK('bet_scai_sync')");
        }
    }

    /**
     * Biten maçların geçmiş oranlarını indirir. Süre dolunca durur, kalanını sonraki tur alır. İstekler aylık haktan düşmez.
     *
     * @return int İşlenen maç sayısı
     */
    public function archive(int $end): int
    {
        $key = ApiKeys::get(OddsPapi::SOURCE);
        if ($key === null || !OddsPapi::ready($this->db) || isset($this->blockedSources()[OddsPapi::SOURCE]) || (int) $this->db->value("SELECT GET_LOCK('bet_scai_arsiv', 0)") !== 1) {
            return 0;
        }
        try {
            $source = $this->db->row('SELECT id, base_url FROM data_sources WHERE code = ?', [OddsPapi::SOURCE]);
            $importer = new OddsPapiImporter($this->db);
            $count = $empty = 0;
            $problem = null;
            while (time() < $end && ($match = $importer->next()) !== null) {
                try {
                    $this->archiveMatch($importer, $match, (int) $source['id'], $source['base_url'], $key);
                    $count++;
                    $empty = 0;
                } catch (DownloadError | FormatError $e) {
                    $status = $e instanceof DownloadError ? $e->httpStatus : 200;
                    // Anahtar ya da hak sorunu maçın suçu değildir: tur biter, maç sırada kalır.
                    if (in_array($status, [401, 403, 429], true)) {
                        $problem = $e->getMessage();
                        break;
                    }
                    $importer->failed((int) $match['match_id'], $status === 404);
                    // Tek tük maçın geçmişi olmayabilir; art arda gelirse sorun kaynaktadır.
                    if (!in_array($status, [200, 404], true) || ++$empty === self::ARCHIVE_EMPTY) {
                        $problem = $e->getMessage();
                        break;
                    }
                }
            }
            if ($problem !== null || $count > 0) {
                $this->db->run('INSERT IGNORE INTO data_files (file_key, data_source_id) VALUES (?, ?)', [self::ARCHIVE_KEY, $source['id']]);
                $this->db->run('UPDATE data_files SET imported_at = IF(?, ?, imported_at), failed_at = ?, message = ? WHERE file_key = ?', [(int) ($count > 0), utc_now(), $problem === null ? null : utc_now(), $problem === null ? "$count maçın geçmiş oranı indi." : 'Geçmiş oranlar (OddsPapi): ' . $problem, self::ARCHIVE_KEY]);
            }
            return $count;
        } finally {
            $this->db->value("SELECT RELEASE_LOCK('bet_scai_arsiv')");
        }
    }

    /** @param array<string, mixed> $match */
    private function archiveMatch(OddsPapiImporter $importer, array $match, int $sourceId, string $baseUrl, #[\SensitiveParameter] string $key): void
    {
        $books = OddsPapi::archiveSet($this->db, (int) $match['step']);
        $markets = OddsPapi::markets($this->db, $match['sport'] === 'football');
        $ids = implode(',', array_merge(...array_values(array_map(static fn (array $m): array => array_values($m['outcomes']), $markets))));
        $get = function (array $slugs) use ($match, $markets, $ids, $sourceId, $baseUrl, $key): array {
            if ($this->pauseSeconds > 0) {
                sleep(self::ARCHIVE_PAUSE);
            }
            $path = "/v4/historical-odds?fixtureId={$match['external_id']}&bookmakers=" . implode(',', array_map(rawurlencode(...), $slugs)) . "&outcomeId=$ids";
            return OddsPapiReader::history($this->download($sourceId, OddsPapi::SOURCE, OddsPapi::url($baseUrl, $path, $key), $path), $markets, (int) strtotime($match['starts_at'] . ' UTC'));
        };
        $slugs = array_map(strval(...), array_keys($books));
        $history = $slugs === [] ? [] : $get($slugs);
        if ($history === [] && count($slugs) > 1) {
            // Kaynak, şirketlerden biri okunamazsa hepsini boş döndürüyor; tek tek sorulur.
            foreach ($slugs as $slug) {
                $history += $get([$slug]);
            }
        }
        $importer->store((int) $match['match_id'], $books, $history);
    }

    /** @return list<array<string, mixed>> Son denemesi başarısız olan dosyalar */
    public function failures(): array
    {
        return $this->db->rows('SELECT message, failed_at FROM data_files WHERE failed_at > ? ORDER BY failed_at DESC LIMIT 20', [gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
    }

    /** Kullanıcının verdiği sayfayı bir kez ister. Yönlendirme izlenmez; site reddettiyse 24 saat yeniden istenmez. */
    public function page(string $code, string $url): string
    {
        if (strlen($url) > 255 || preg_match('~^https://([a-z0-9-]+(?:\.[a-z0-9-]+)+)/[A-Za-z0-9_./-]*$~D', $url, $m) !== 1) {
            throw new DownloadError('Adresi https:// ile başlayacak biçimde, sayfanın kendisinden kopyalayın.', 'ADRES', 0);
        }
        $ips = gethostbynamel($m[1]) ?: throw new DownloadError('Sunucu bu adresi bulamadı.', 'ADRES', 0);
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new DownloadError('Bu adres kullanılamaz.', 'ADRES', 0);
            }
        }
        $source = (int) $this->db->value('SELECT id FROM data_sources WHERE code = ?', [$code]);
        if ((int) $this->db->value('SELECT COUNT(*) FROM api_request_logs WHERE data_source_id = ? AND http_status IN (401, 403, 429) AND requested_at > ?', [$source, gmdate('Y-m-d H:i:s', time() - 86400)]) > 0) {
            throw new DownloadError('Site son 24 saat içinde isteği reddetti, bu yüzden yeniden sorulmuyor.', 'BEKLE', 0);
        }
        $this->db->run('UPDATE data_sources SET base_url = ? WHERE id = ?', [$url, $source]);
        return $this->download($source, $code, $url, (string) parse_url($url, PHP_URL_PATH));
    }

    /** Anahtarı tek istekle dener. @return string|null Kabul edilmediyse nedeni */
    public function checkKey(string $code, #[\SensitiveParameter] string $key): ?string
    {
        try {
            $source = $this->db->row('SELECT id, base_url FROM data_sources WHERE code = ?', [$code]);
            if ($code === OddsPapi::SOURCE) {
                OddsPapi::saveAccount($this->db, OddsPapiReader::account($this->download((int) $source['id'], $code, OddsPapi::url($source['base_url'], '/v4/account', $key), '/v4/account')));
                return null;
            }
            // The Odds API'nin spor listesi kredi harcamaz.
            [$path, $header] = $code === OddsFiles::SOURCE ? ['/v4/sports', 'x-api-key: '] : ['/v1/teams', 'Authorization: '];
            $this->download((int) $source['id'], $code, $source['base_url'] . $path, $path, [$header . $key]);
            return null;
        } catch (DownloadError | FormatError $e) {
            return $e->getMessage();
        }
    }

    /** @param array<string, array<string, mixed>> $records @return array<int, array<string, array<string, mixed>>> Öncelik => dosyalar */
    private function nbaFiles(int $current, array $records): array
    {
        if (ApiKeys::get(NbaFiles::SOURCE) === null) {
            return [];
        }
        $today = new DateTimeImmutable(NbaFiles::today());
        [$near, $far] = array_map(static fn (int $days): string => $today->modify(sprintf('%+d days', $days))->format('Y-m-d'), self::NBA_DAYS);
        $due = [];
        for ($season = $current; $season > $current - DataFiles::SEASON_COUNT; $season--) {
            foreach (NbaFiles::season($season) as $key => $file) {
                $imported = $records[$key]['imported_at'] ?? null;
                [$order, $wait] = match (true) {
                    // Biten günler, son maçtan birkaç gün sonra bir kez daha alınır ve kapanır.
                    $file['to'] < $near => [$season === $current ? 1 : 2, $imported !== null && substr($imported, 0, 10) > (new DateTimeImmutable($file['to']))->modify('+3 days')->format('Y-m-d') ? null : 0],
                    $file['from'] <= $far => [1, self::ROUND_HOURS * 3600],
                    default => [4, self::FAR_ROUND_DAYS * 86400],
                };
                if ($imported === null || ($wait !== null && strtotime($imported . ' UTC') <= time() - $wait)) {
                    $due[$order][$key] = $file;
                }
            }
        }
        return $due;
    }

    /** @param array<string, mixed> $file */
    private function importNba(int $sourceId, string $baseUrl, array $file): string
    {
        $games = [];
        $cursor = null;
        do {
            if ($cursor !== null && $this->pauseSeconds > 0) {
                sleep(self::NBA_PAUSE);
            }
            $path = $file['path'] . ($cursor === null ? '' : "&cursor=$cursor");
            [$page, $cursor] = NbaReader::games($this->download($sourceId, NbaFiles::SOURCE, $baseUrl . $path, $path, ['Authorization: ' . ApiKeys::get(NbaFiles::SOURCE)]));
            array_push($games, ...$page);
        } while ($cursor !== null);
        return (new NbaImporter($this->db))->import($games, $file['season']);
    }

    /** Lig listesi ve maçı olan sporların bülteni: bir okuma en çok üç istek. @param array<string, mixed> $file */
    private function importIddaa(int $sourceId, string $baseUrl, array $file): string
    {
        $get = fn (string $path): string => $this->download($sourceId, IddaaBulletin::SOURCE, $baseUrl . $path, $path);
        $competitions = IddaaBulletin::competitions($get(IddaaBulletin::COMPETITIONS));
        $events = [];
        foreach (['football' => array_diff($file['leagues'], ['NBA']), 'basketball' => array_intersect($file['leagues'], ['NBA'])] as $sport => $leagues) {
            if ($leagues !== []) {
                $events += IddaaBulletin::events($get(IddaaBulletin::EVENTS[$sport]), $competitions, $sport === 'football');
            }
        }
        $parts = [];
        foreach ($events as $league => $list) {
            $parts[] = "$league: " . (new OddsImporter($this->db))->import($list, $league, IddaaBulletin::SOURCE, true);
        }
        // Yarına kadar maçı olan lig bültende yoksa adı değişmiş olabilir; sessiz kalmasın.
        $absent = array_diff(array_intersect($file['leagues'], IddaaBulletin::leagues($this->db, time(), 12)), array_keys($events));
        return trim(($absent === [] ? '' : 'Bültende bulunamayan lig: ' . implode(', ', $absent) . '. ') . implode(' ', $parts)) ?: 'Bültende liglerimizden maç yok.';
    }

    /** @param array<string, mixed> $file */
    private function importOddsPapi(int $sourceId, string $baseUrl, array $file): string
    {
        $get = fn (?callable $enough = null): string => $this->download($sourceId, OddsPapi::SOURCE, OddsPapi::url($baseUrl, $file['path'], (string) ApiKeys::get(OddsPapi::SOURCE)), $file['path'], [], $enough);
        switch ($file['kind']) {
            case 'hesap':
                return OddsPapi::saveAccount($this->db, OddsPapiReader::account($get()));
            case 'marketler':
                $total = OddsPapiReader::total($get(static fn (string $part): bool => OddsPapiReader::total($part) !== null)) ?? throw new FormatError('2.5 gol marketi listede bulunamadı.');
                OddsPapi::saveTotal($this->db, $total);
                return 'Market numaraları alındı.';
            case 'maclar':
                return (new OddsPapiImporter($this->db))->link(OddsPapiReader::fixtures($get()), $file['league']);
            default:
                return (new OddsPapiImporter($this->db))->save(OddsPapiReader::odds($get(), OddsPapi::markets($this->db, true)));
        }
    }

    /** @return list<array<string, mixed>> Bitmemiş maçı olan haftalar */
    private function openRounds(): array
    {
        $limit = (new DateTimeImmutable('now', new DateTimeZone('Europe/Istanbul')))->modify('+' . self::DAYS_AHEAD . ' days')->format('Y-m-d');
        return $this->db->rows("SELECT l.code, s.label, m.round, MIN(m.match_date) <= ? AS is_near FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id
            WHERE p.code = 'football' AND l.is_active = 1 AND m.status <> 'finished' AND m.round IS NOT NULL
            GROUP BY l.id, l.code, s.label, m.round ORDER BY s.label DESC, l.id, m.round", [$limit]);
    }

    /** @return array<string, true> */
    private function blockedSources(): array
    {
        $blocked = [];
        foreach ($this->db->rows('SELECT id, code FROM data_sources WHERE is_active = 1') as $source) {
            $last = $this->db->rows('SELECT http_status FROM api_request_logs WHERE data_source_id = ? AND requested_at > ? ORDER BY id DESC LIMIT 3',
                [$source['id'], gmdate('Y-m-d H:i:s', time() - self::RETRY_MINUTES * 60)]);
            $refused = in_array((int) ($last[0]['http_status'] ?? 0), [401, 403], true) || $this->limitHits($source['code']) >= self::LIMIT_TRIES;
            $silent = count($last) === 3 && array_filter(array_column($last, 'http_status')) === [];
            if ($refused || $silent) {
                $blocked[$source['code']] = true;
            }
        }
        return $blocked;
    }

    /** Son 10 dakikada, son başarılı istekten bu yana kaç kez istek sınırına takıldık? */
    private function limitHits(string $source): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM api_request_logs r JOIN data_sources d ON d.id = r.data_source_id WHERE d.code = ? AND r.http_status = 429 AND r.requested_at > ?
            AND r.id > (SELECT COALESCE(MAX(o.id), 0) FROM api_request_logs o WHERE o.data_source_id = d.id AND o.error_code IS NULL)', [$source, gmdate('Y-m-d H:i:s', time() - self::RETRY_MINUTES * 60)]);
    }

    /** Bu kaynağa yeni istek için kaç saniye beklenmeli? */
    private function sourceWait(string $source): int
    {
        $wait = $this->limitWait($source);
        $pause = [NbaFiles::SOURCE => self::NBA_PAUSE, OddsPapi::SOURCE => self::PAPI_PAUSE][$source] ?? 0;
        if ($pause > 0 && $this->pauseSeconds > 0) {
            $last = $this->db->value('SELECT MAX(r.requested_at) FROM api_request_logs r JOIN data_sources d ON d.id = r.data_source_id WHERE d.code = ?', [$source]);
            $wait = max($wait, $last === null ? 0 : strtotime($last . ' UTC') + $pause - time());
        }
        return $wait;
    }

    /** İstek sınırı dolduysa kaç saniye daha beklenmeli? */
    private function limitWait(string $source): int
    {
        $last = $this->db->value('SELECT MAX(r.requested_at) FROM api_request_logs r JOIN data_sources d ON d.id = r.data_source_id WHERE d.code = ? AND r.http_status = 429 AND r.requested_at > ?', [$source, gmdate('Y-m-d H:i:s', time() - self::LIMIT_WAIT)]);
        return $last === null ? 0 : max(0, strtotime($last . ' UTC') + self::LIMIT_WAIT - time());
    }

    /** @param array<string, mixed> $file @return array{bool, string} */
    private function process(string $key, array $file): array
    {
        $source = $this->db->row('SELECT id, base_url FROM data_sources WHERE code = ?', [$file['source']]);
        $this->db->run('INSERT IGNORE INTO data_files (file_key, data_source_id) VALUES (?, ?)', [$key, $source['id']]);
        try {
            $message = match ($file['source']) {
                NbaFiles::SOURCE => $this->importNba((int) $source['id'], $source['base_url'], $file),
                OddsFiles::SOURCE => (new OddsImporter($this->db))->import(OddsReader::events($this->download((int) $source['id'], OddsFiles::SOURCE, $source['base_url'] . $file['path'], $file['path'], ['x-api-key: ' . ApiKeys::get(OddsFiles::SOURCE)]), $file['league'] !== 'NBA'), $file['league']),
                IddaaBulletin::SOURCE => $this->importIddaa((int) $source['id'], $source['base_url'], $file),
                OddsPapi::SOURCE => $this->importOddsPapi((int) $source['id'], $source['base_url'], $file),
                default => $this->importFootball((int) $source['id'], $source['base_url'], $file),
            };
            $message = mb_substr($message, 0, 255);
            $this->db->run('UPDATE data_files SET downloaded_at = ?, imported_at = ?, failed_at = NULL, message = ? WHERE file_key = ?', [utc_now(), utc_now(), $message, $key]);
            return [true, $message];
        } catch (Throwable $e) {
            if ($e instanceof DownloadError && $e->httpStatus === 429 && $this->limitHits($file['source']) < self::LIMIT_TRIES) {
                return [false, $e->getMessage()];
            }
            $known = $e instanceof DownloadError || $e instanceof FormatError;
            if (!$known) {
                Logger::exception($e);
            }
            $message = $known ? $e->getMessage() : 'Veri işlenemedi. Ayrıntı sunucudaki günlüğe yazıldı.';
            $this->db->run('UPDATE data_files SET failed_at = ?, message = ? WHERE file_key = ?', [utc_now(), mb_substr($file['title'] . ': ' . $message, 0, 255), $key]);
            return [false, $message];
        }
    }

    /** @param array<string, mixed> $file */
    private function importFootball(int $sourceId, string $baseUrl, array $file): string
    {
        $content = $this->download($sourceId, $file['source'], $baseUrl . $file['path'], $file['path']);
        $matches = $file['source'] === 'openfootball'
            ? SourceReader::openfootball($content, $file['league'])
            : SourceReader::theSportsDb($content, $file['league'], $file['season']);
        return (new MatchImporter($this->db))->import($matches, $file['source'], $file['league'], $file['season']);
    }

    /** @param list<string> $headers Günlüğe yazılmaz; $url de yazılmaz, yalnızca $endpoint yazılır */
    private function download(int $sourceId, string $source, #[\SensitiveParameter] string $url, string $endpoint, #[\SensitiveParameter] array $headers = [], ?callable $enough = null): string
    {
        if ($source === 'thesportsdb') {
            $last = $this->db->value('SELECT MAX(requested_at) FROM api_request_logs WHERE data_source_id = ?', [$sourceId]);
            $limited = $this->db->value('SELECT COUNT(*) FROM api_request_logs WHERE data_source_id = ? AND http_status = 429 AND requested_at > ?', [$sourceId, gmdate('Y-m-d H:i:s', time() - self::RETRY_MINUTES * 60)]);
            $pause = $this->pauseSeconds * ((int) $limited > 0 ? self::SLOWDOWN : 1);
            if ($last !== null && strtotime($last . ' UTC') + $pause >= time()) {
                sleep($pause);
            }
        }
        $start = hrtime(true);
        $status = 200;
        $error = null;
        try {
            return $this->downloader->get($url, $headers, $enough);
        } catch (DownloadError $e) {
            $status = $e->httpStatus;
            $error = $e->logCode;
            throw $e;
        } finally {
            // Kredili kaynak (The Odds API) harcanan ve kalan krediyi başlıkta bildirir.
            $credits = $source === OddsPapi::SOURCE ? OddsPapi::cost($endpoint) : (int) ($this->downloader->responseHeaders['x-requests-last'] ?? 0);
            $remaining = $this->downloader->responseHeaders['x-requests-remaining'] ?? null;
            $this->db->run('INSERT INTO api_request_logs (data_source_id, endpoint, params_hash, http_status, duration_ms, credits_used, error_code, requested_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$sourceId, mb_substr($endpoint, 0, 190), hash('sha256', $endpoint), $status === 0 ? null : $status, intdiv(hrtime(true) - $start, 1_000_000), $credits, $error, utc_now()]);
            $this->db->run('INSERT INTO api_usage_daily (data_source_id, usage_date, request_count, credits_used, remaining_reported) VALUES (?, ?, 1, ?, ?)
                ON DUPLICATE KEY UPDATE request_count = request_count + 1, credits_used = credits_used + VALUES(credits_used), remaining_reported = COALESCE(VALUES(remaining_reported), remaining_reported)',
                [$sourceId, gmdate('Y-m-d'), $credits, $remaining === null ? null : max(0, (int) $remaining)]);
        }
    }

    private function isToday(string $utc): bool
    {
        return local_time($utc, 'Y-m-d') === local_time(utc_now(), 'Y-m-d');
    }
}
