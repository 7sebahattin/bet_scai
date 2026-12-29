<?php
declare(strict_types=1);

namespace App\Odds;

use App\Core\ApiKeys;
use App\Core\Database;

/**
 * OddsPapi istekleri. Ücretsiz plan ayda 250 istek verir; hesap bilgisi ve geçmiş oranlar bu haktan düşmez.
 * Canlıda yalnızca Pinnacle'ın futbol oranları alınır, kalan hak ayın günlerine yayılır.
 * Kaynak anahtarı yalnızca adresin içinde kabul eder; bu yüzden adres hiçbir yere yazılmaz, günlüğe anahtarsız yol gider.
 */
final class OddsPapi
{
    public const SOURCE = 'oddspapi';
    private const MONTHLY_REQUESTS = 250;
    /** Lig => kaynaktaki turnuva numarası */
    public const LEAGUES = ['E0' => 17, 'SP1' => 8, 'I1' => 23, 'D1' => 35, 'F1' => 34, 'NBA' => 132];
    /** Kaynağın oran geçmişi bu tarihte başlar. */
    public const ARCHIVE_FROM = '2026-01-13';
    /** Geçmiş oranı alınan şirketler: kaynaktaki kod => bizdeki kod. Bir istekte en çok üç şirket sorulabilir. */
    public const ARCHIVE_SETS = [
        ['pinnacle' => 'pinnacle', '1xbet' => 'onexbet', 'bet365' => 'bet365'],
        ['tipico' => 'tipico', 'betano.de' => 'betano', 'unibet' => 'unibet'],
    ];
    private const HOURS_AHEAD = 24;
    private const REFRESH_HOURS = 12;
    private const FIXTURE_DAYS = 7;
    /** Hak bitince kaynak geçmiş oranları da kapatır; birkaç istek her zaman yedekte kalır. */
    private const RESERVE = 5;
    /** Her istek haktan düşer; hata veren dosya bu kadar saat beklenir. */
    private const RETRY_HOURS = 6;
    private const STATE = 'oddspapi_hesap';

    /** @param array<string, array<string, mixed>> $records data_files kayıtları @return array<string, array<string, mixed>> */
    public static function due(Database $db, array $records): array
    {
        if (ApiKeys::get(self::SOURCE) === null) {
            return [];
        }
        $age = static fn (string $key): float => ($records[$key]['imported_at'] ?? null) === null ? INF : (time() - strtotime($records[$key]['imported_at'] . ' UTC')) / 3600;
        $failed = static fn (string $key): bool => ($records[$key]['failed_at'] ?? null) !== null && strtotime($records[$key]['failed_at'] . ' UTC') > time() - self::RETRY_HOURS * 3600;
        $file = static fn (string $kind, string $title, string $path, string $league = ''): array => ['source' => self::SOURCE, 'kind' => $kind, 'league' => $league, 'title' => $title, 'path' => $path];

        $files = [];
        if ($age('papi-hesap') > 24 && !$failed('papi-hesap')) {
            $files['papi-hesap'] = $file('hesap', 'OddsPapi hesabı', '/v4/account');
        }
        $state = self::state($db);
        if ($state === []) {
            return $files; // Hangi şirketlere izin olduğu bilinmeden istek harcanmaz.
        }
        if (!isset($state['total'])) {
            $files['papi-marketler'] = $file('marketler', 'OddsPapi market listesi', '/v4/markets?language=en');
        }
        $names = array_column($db->rows('SELECT code, name FROM leagues WHERE is_active = 1'), 'name', 'code');
        foreach (array_intersect_key(self::LEAGUES, $names) as $league => $tournament) {
            $key = "papi-mac-$league";
            if ($age($key) > self::FIXTURE_DAYS * 24) {
                $from = $age($key) === INF ? self::ARCHIVE_FROM : max(self::ARCHIVE_FROM, gmdate('Y-m-d', time() - 30 * 86400));
                $files[$key] = $file('maclar', $names[$league] . ' maç listesi (OddsPapi)', "/v4/fixtures?tournamentId=$tournament&from=$from&to=" . gmdate('Y-m-d', time() + 14 * 86400), $league);
            }
        }
        foreach ($db->rows("SELECT l.code FROM odds_archive a JOIN matches m ON m.id = a.match_id JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
            WHERE q.code = 'football' AND l.is_active = 1 AND m.status = 'scheduled' AND m.kickoff_at > ? AND m.kickoff_at < ? GROUP BY l.id, l.code ORDER BY MIN(m.kickoff_at), l.id", [utc_now(), gmdate('Y-m-d H:i:s', time() + self::HOURS_AHEAD * 3600)]) as $row) {
            $league = $row['code'];
            if (isset(self::LEAGUES[$league]) && $age("papi-oran-$league") > self::REFRESH_HOURS) {
                $files["papi-oran-$league"] = $file('oranlar', $names[$league] . ' Pinnacle oranları', '/v4/odds-by-tournaments?tournamentIds=' . self::LEAGUES[$league] . '&bookmaker=' . rawurlencode(self::pinnacle($state)), $league);
            }
        }
        $files = array_filter($files, static fn (string $key): bool => !$failed($key), ARRAY_FILTER_USE_KEY);
        $budget = self::budget($db);
        return array_filter($files, static function (array $f) use (&$budget): bool {
            return self::cost($f['path']) === 0 || --$budget >= 0;
        });
    }

    /** Geçmiş oranlar indirilebilir mi? 2.5 çizgisinin numarası önce beklenir; bulunamıyorsa o market olmadan sürülür. */
    public static function ready(Database $db): bool
    {
        $state = self::state($db);
        return isset($state['total']) || ($state !== [] && (int) $db->value("SELECT COUNT(*) FROM data_files WHERE file_key = 'papi-marketler' AND failed_at IS NOT NULL") > 0);
    }

    /** İstek aylık haktan düşer mi? */
    public static function cost(string $path): int
    {
        return str_starts_with($path, '/v4/account') || str_starts_with($path, '/v4/historical-odds') ? 0 : 1;
    }

    public static function url(string $base, string $path, #[\SensitiveParameter] string $key): string
    {
        return $base . $path . (str_contains($path, '?') ? '&' : '?') . 'apiKey=' . rawurlencode($key);
    }

    /** @param array{limit: int, used: int, bookmakers: list<string>} $account */
    public static function saveAccount(Database $db, array $account): string
    {
        self::save($db, ['month' => gmdate('Y-m'), 'counted' => self::counted($db)] + $account + self::state($db));
        return max(0, $account['limit'] - $account['used']) . ' istek hakkı kaldı.';
    }

    /** 2.5 gol çizgisinin seçenek numaraları. @param array{int, int} $outcomes Üst ve alt */
    public static function saveTotal(Database $db, array $outcomes): void
    {
        self::save($db, ['total' => $outcomes] + self::state($db));
    }

    /** Bu ay kalan istek: kaynağın son bildirdiği sayıdan, o zamandan beri yaptıklarımız düşülür. */
    public static function remaining(Database $db): int
    {
        $state = self::state($db);
        $limit = $state['limit'] ?? self::MONTHLY_REQUESTS;
        return max(0, ($state['month'] ?? '') === gmdate('Y-m') ? $limit - $state['used'] - (self::counted($db) - $state['counted']) : $limit - self::counted($db));
    }

    /**
     * İzlenen marketlerin seçenek numaraları.
     *
     * @return array<string, array{market: string, line: float, outcomes: array<string, int>}>
     */
    public static function markets(Database $db, bool $football): array
    {
        if (!$football) {
            return ['HANDICAP' => ['market' => 'HANDICAP', 'line' => 0.0, 'outcomes' => ['HOME' => 111, 'AWAY' => 112]]];
        }
        $total = self::state($db)['total'] ?? null;
        return ['1X2' => ['market' => '1X2', 'line' => 0.0, 'outcomes' => ['HOME' => 101, 'DRAW' => 102, 'AWAY' => 103]], 'BTTS' => ['market' => 'BTTS', 'line' => 0.0, 'outcomes' => ['YES' => 104, 'NO' => 105]]]
            + ($total === null ? [] : ['TOTAL' => ['market' => 'TOTAL', 'line' => 2.5, 'outcomes' => ['OVER' => $total[0], 'UNDER' => $total[1]]]]);
    }

    /** Bu adımda sorulacak şirketler; hesabın izin vermedikleri çıkarılır. @return array<string, string> kaynaktaki kod => bizdeki kod */
    public static function archiveSet(Database $db, int $step): array
    {
        $state = self::state($db);
        $set = [];
        foreach (self::ARCHIVE_SETS[$step] as $slug => $code) {
            $slug = $code === 'pinnacle' ? self::pinnacle($state) : $slug;
            if (($state['bookmakers'] ?? []) === [] || in_array($slug, $state['bookmakers'], true)) {
                $set[$slug] = $code;
            }
        }
        return $set;
    }

    /** @return array<string, mixed> Hesap bilgisi; henüz alınmadıysa boş */
    private static function state(Database $db): array
    {
        return json_decode((string) $db->value('SELECT setting_value FROM app_settings WHERE setting_key = ?', [self::STATE]), true) ?: [];
    }

    /** @param array<string, mixed> $state */
    private static function save(Database $db, array $state): void
    {
        $db->run('INSERT INTO app_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)', [self::STATE, json_encode($state, JSON_THROW_ON_ERROR), utc_now()]);
    }

    /** Ücretsiz planda Pinnacle, 30 saniye gecikmeli "pinnacle+30" koduyla da verilebilir. @param array<string, mixed> $state */
    private static function pinnacle(array $state): string
    {
        $allowed = $state['bookmakers'] ?? [];
        return in_array('pinnacle', $allowed, true) || !in_array('pinnacle+30', $allowed, true) ? 'pinnacle' : 'pinnacle+30';
    }

    private static function counted(Database $db, string $from = ''): int
    {
        return (int) $db->value('SELECT COALESCE(SUM(u.credits_used), 0) FROM api_usage_daily u JOIN data_sources d ON d.id = u.data_source_id WHERE d.code = ? AND u.usage_date >= ?', [self::SOURCE, $from === '' ? gmdate('Y-m-01') : $from]);
    }

    /** Bugün daha kaç istek yapılabilir? İlk kurulumun listeleri de sığsın diye günlük pay en az 10'dur. */
    private static function budget(Database $db): int
    {
        $left = self::remaining($db);
        $today = self::counted($db, gmdate('Y-m-d'));
        $days = (int) gmdate('t') - (int) gmdate('j') + 1;
        return min($left - self::RESERVE, max(10, (int) ceil(($left + $today) / $days)) - $today);
    }
}
