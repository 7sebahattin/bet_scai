<?php
declare(strict_types=1);

namespace App\Odds;

use App\Core\ApiKeys;
use App\Core\Database;

/**
 * The Odds API istekleri. Ücretsiz plan ayda 500 kredi verir; bir istek market sayısı kadar kredi harcar.
 * Yalnızca yakında maçı olan lig sorulur ve kalan kredi ayın günlerine yayılır.
 */
final class OddsFiles
{
    public const SOURCE = 'odds_api';
    private const MONTHLY_CREDITS = 500;
    /** Lig => [kaynaktaki kodu, istenen marketler] */
    private const LEAGUES = [
        'E0' => ['soccer_epl', 'h2h,totals'],
        'SP1' => ['soccer_spain_la_liga', 'h2h,totals'],
        'D1' => ['soccer_germany_bundesliga', 'h2h,totals'],
        'I1' => ['soccer_italy_serie_a', 'h2h,totals'],
        'F1' => ['soccer_france_ligue_one', 'h2h,totals'],
        'NBA' => ['basketball_nba', 'h2h,spreads,totals'],
    ];
    /** İlk maçına bu kadar saat kalan ligin oranı alınır, bu kadar saatte bir yenilenir. */
    private const HOURS_AHEAD = 24;
    private const REFRESH_HOURS = 8;

    /** @param array<string, array<string, mixed>> $records data_files kayıtları @return array<string, array<string, mixed>> */
    public static function due(Database $db, array $records): array
    {
        if (ApiKeys::get(self::SOURCE) === null) {
            return [];
        }
        $budget = self::budget($db);
        $files = [];
        foreach ($db->rows("SELECT l.code, l.name FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id WHERE m.status = 'scheduled' AND m.kickoff_at > ? AND m.kickoff_at < ?
            GROUP BY l.id, l.code, l.name ORDER BY MIN(m.kickoff_at), l.id", [utc_now(), gmdate('Y-m-d H:i:s', time() + self::HOURS_AHEAD * 3600)]) as $league) {
            $key = 'oran-' . $league['code'];
            $last = $records[$key]['imported_at'] ?? null;
            if (!isset(self::LEAGUES[$league['code']]) || ($last !== null && strtotime($last . ' UTC') > time() - self::REFRESH_HOURS * 3600)) {
                continue;
            }
            [$sport, $markets] = self::LEAGUES[$league['code']];
            $budget -= substr_count($markets, ',') + 1;
            if ($budget < 0) {
                break;
            }
            $files[$key] = [
                'source' => self::SOURCE, 'league' => $league['code'], 'title' => $league['name'] . ' oranları',
                'path' => "/v4/sports/$sport/odds?regions=eu&oddsFormat=decimal&markets=$markets&commenceTimeFrom=" . gmdate('Y-m-d\TH:i:s\Z') . '&commenceTimeTo=' . gmdate('Y-m-d\TH:i:s\Z', time() + 7 * 86400),
            ];
        }
        return $files;
    }

    /** Bu ay kalan kredi, kaynağın son bildirdiği sayıya göre. */
    public static function remaining(Database $db): int
    {
        $last = $db->value('SELECT u.remaining_reported FROM api_usage_daily u JOIN data_sources d ON d.id = u.data_source_id WHERE d.code = ? AND u.usage_date >= ? AND u.remaining_reported IS NOT NULL ORDER BY u.usage_date DESC LIMIT 1', [self::SOURCE, gmdate('Y-m-01')]);
        return $last === false ? self::MONTHLY_CREDITS : (int) $last;
    }

    /** Bugün daha kaç kredi harcanabilir? */
    private static function budget(Database $db): int
    {
        $left = self::remaining($db);
        $today = (int) $db->value('SELECT COALESCE(SUM(u.credits_used), 0) FROM api_usage_daily u JOIN data_sources d ON d.id = u.data_source_id WHERE d.code = ? AND u.usage_date = ?', [self::SOURCE, gmdate('Y-m-d')]);
        $days = (int) gmdate('t') - (int) gmdate('j') + 1;
        return min($left, (int) ceil(($left + $today) / $days) - $today);
    }
}
