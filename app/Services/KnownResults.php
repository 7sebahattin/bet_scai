<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Biten maçlar, modellerin beklediği biçimde ve oynanma sırasıyla. */
final class KnownResults
{
    /**
     * @param string $before Bu günden önceki maçlar
     * @return list<array{id: int, day: int, season: int, home: int, away: int, h: int, a: int}>
     */
    public static function league(Database $db, int $leagueId, string $before = '9999-12-31'): array
    {
        // Futbolda 90 dakika, basketbolda uzatma dahil skor geçerlidir.
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'day' => self::day($r['match_date']), 'season' => (int) substr($r['label'], 0, 4),
            'home' => (int) $r['home_team_id'], 'away' => (int) $r['away_team_id'], 'h' => (int) $r['h'], 'a' => (int) $r['a'],
        ], $db->rows("SELECT m.id, m.match_date, s.label, m.home_team_id, m.away_team_id, IF(q.code = 'football', m.home_score_regular, m.home_score) AS h, IF(q.code = 'football', m.away_score_regular, m.away_score) AS a
            FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
            WHERE s.league_id = ? AND m.status = 'finished' AND m.match_date < ? ORDER BY m.match_date, IF(q.code = 'football', NULL, m.kickoff_at), m.id", [$leagueId, $before]));
    }

    /** 1970'ten beri gün */
    public static function day(string $date): int
    {
        return intdiv((int) strtotime($date . ' UTC'), 86400);
    }
}
