<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Futbol ekranlarının okuduğu veriler. */
final class FootballService
{
    public const PAGE_SIZE = 40;
    private const MATCH = 'SELECT m.id, m.match_date, m.kickoff_at, m.date_confirmed, m.status, m.home_score, m.away_score, m.home_team_id, m.away_team_id,
            m.season_id, h.name AS home, a.name AS away
        FROM matches m JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id ';

    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> Yeniden eskiye */
    public function seasons(string $league): array
    {
        return $this->db->rows("SELECT s.id, s.label FROM seasons s JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id
            WHERE p.code = 'football' AND l.code = ? ORDER BY s.label DESC", [$league]);
    }

    /** @return array{rows: list<array<string, mixed>>, more: bool} */
    public function matches(int $seasonId, bool $finished, int $page): array
    {
        $order = $finished ? 'DESC' : 'ASC';
        $rows = $this->db->rows(self::MATCH . "WHERE m.season_id = ? AND m.status = ? ORDER BY m.match_date $order, m.kickoff_at IS NULL, m.kickoff_at, m.id LIMIT "
            . (self::PAGE_SIZE + 1) . ' OFFSET ' . (max(1, $page) - 1) * self::PAGE_SIZE, [$seasonId, $finished ? 'finished' : 'scheduled']);
        return ['rows' => array_slice($rows, 0, self::PAGE_SIZE), 'more' => count($rows) > self::PAGE_SIZE];
    }

    /** @return list<array<string, mixed>> */
    public function standings(int $seasonId): array
    {
        return $this->db->rows("SELECT t.id, t.name, COUNT(*) AS played, SUM(x.gf > x.ga) AS won, SUM(x.gf = x.ga) AS drawn, SUM(x.gf < x.ga) AS lost,
                SUM(x.gf) AS goals_for, SUM(x.ga) AS goals_against, SUM(x.gf) - SUM(x.ga) AS difference, 3 * SUM(x.gf > x.ga) + SUM(x.gf = x.ga) AS points
            FROM (
                SELECT home_team_id AS team_id, CAST(home_score_regular AS SIGNED) AS gf, CAST(away_score_regular AS SIGNED) AS ga FROM matches WHERE season_id = ? AND status = 'finished'
                UNION ALL
                SELECT away_team_id, CAST(away_score_regular AS SIGNED), CAST(home_score_regular AS SIGNED) FROM matches WHERE season_id = ? AND status = 'finished'
            ) x JOIN teams t ON t.id = x.team_id
            GROUP BY t.id, t.name ORDER BY points DESC, difference DESC, goals_for DESC, t.name", [$seasonId, $seasonId]);
    }

    /** @return array<string, mixed>|null */
    public function team(int $id): ?array
    {
        return $this->db->row("SELECT t.id, t.name, t.country FROM teams t JOIN sports p ON p.id = t.sport_id WHERE t.id = ? AND p.code = 'football'", [$id]);
    }

    /** @return list<array<string, mixed>> Takımın sezonları; yeniden eskiye */
    public function teamSeasons(int $teamId): array
    {
        return $this->db->rows('SELECT DISTINCT s.id, s.label, l.code AS league_code, l.name AS league FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id
            WHERE m.home_team_id = ? OR m.away_team_id = ? ORDER BY s.label DESC', [$teamId, $teamId]);
    }

    /** @return list<array<string, mixed>> */
    public function teamMatches(int $teamId, int $seasonId, bool $finished, int $limit): array
    {
        return $this->db->rows(self::MATCH . 'WHERE m.season_id = ? AND m.status = ? AND (m.home_team_id = ? OR m.away_team_id = ?) ORDER BY m.match_date '
            . ($finished ? 'DESC' : 'ASC') . ' LIMIT ' . $limit, [$seasonId, $finished ? 'finished' : 'scheduled', $teamId, $teamId]);
    }

    /**
     * Maç başına ortalamalar: istatistik => [all|home|away => [attığı/yaptığı, yediği/rakibin yaptığı]].
     *
     * @return array{played: array<string, int>, averages: array<string, array<string, array{?float, ?float}>>}
     */
    public function teamAverages(int $teamId, int $seasonId): array
    {
        $rows = $this->db->rows("SELECT 'GOALS' AS code, m.home_team_id = ? AS is_home, COUNT(*) AS n,
                SUM(IF(m.home_team_id = ?, m.home_score_regular, m.away_score_regular)) AS own, SUM(IF(m.home_team_id = ?, m.away_score_regular, m.home_score_regular)) AS other
            FROM matches m WHERE m.season_id = ? AND m.status = 'finished' AND (m.home_team_id = ? OR m.away_team_id = ?) GROUP BY is_home
            UNION ALL
            SELECT s.stat_code, m.home_team_id = ?, COUNT(DISTINCT m.id), SUM(IF(s.team_id = ?, s.stat_value, 0)), SUM(IF(s.team_id = ?, 0, s.stat_value))
            FROM matches m JOIN match_statistics s ON s.match_id = m.id
            WHERE m.season_id = ? AND m.status = 'finished' AND (m.home_team_id = ? OR m.away_team_id = ?) GROUP BY s.stat_code, m.home_team_id = ?",
            [$teamId, $teamId, $teamId, $seasonId, $teamId, $teamId, $teamId, $teamId, $teamId, $seasonId, $teamId, $teamId, $teamId]);
        $sums = [];
        foreach ($rows as $row) {
            foreach (['all', $row['is_home'] ? 'home' : 'away'] as $place) {
                $sum = $sums[$row['code']][$place] ?? [0, 0.0, 0.0];
                $sums[$row['code']][$place] = [$sum[0] + (int) $row['n'], $sum[1] + (float) $row['own'], $sum[2] + (float) $row['other']];
            }
        }
        $played = $averages = [];
        foreach (['all', 'home', 'away'] as $place) {
            $played[$place] = $sums['GOALS'][$place][0] ?? 0;
            foreach ($sums as $code => $places) {
                [$n, $own, $other] = $places[$place] ?? [0, 0, 0];
                $averages[$code][$place] = $n === 0 ? [null, null] : [$own / $n, $other / $n];
            }
        }
        return ['played' => $played, 'averages' => $averages];
    }

    /** @return array<string, mixed>|null */
    public function match(int $id): ?array
    {
        $match = $this->db->row(self::MATCH . "JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id WHERE m.id = ? AND p.code = 'football'", [$id]);
        return $match === null ? null : $match + (array) $this->db->row('SELECT s.label AS season, l.name AS league, l.code AS league_code FROM seasons s JOIN leagues l ON l.id = s.league_id WHERE s.id = ?', [$match['season_id']]);
    }

    /** @return array<string, array<int, string>> istatistik => [takım => değer] */
    public function matchStatistics(int $matchId): array
    {
        $result = [];
        foreach ($this->db->rows('SELECT team_id, stat_code, stat_value FROM match_statistics WHERE match_id = ?', [$matchId]) as $row) {
            $result[$row['stat_code']][(int) $row['team_id']] = $row['stat_value'];
        }
        return $result;
    }

    /** @return list<array<string, mixed>> Her satır: şirketin bir andaki 1X2 ve 2.5 oranları */
    public function matchOdds(int $matchId): array
    {
        $lines = [];
        foreach ($this->db->rows("SELECT b.name AS bookmaker, o.captured_at, o.captured_estimated, o.is_closing, CONCAT(k.code, ':', x.code) AS selection, o.decimal_odds
            FROM odds_snapshots o JOIN bookmakers b ON b.id = o.bookmaker_id JOIN market_selections x ON x.id = o.market_selection_id JOIN markets k ON k.id = x.market_id
            WHERE o.match_id = ? AND (k.code = '1X2' OR o.line_value = 2.5) ORDER BY b.id, o.is_closing, o.captured_at, o.id", [$matchId]) as $row) {
            $key = $row['bookmaker'] . $row['is_closing'] . $row['captured_at'];
            $lines[$key] ??= ['bookmaker' => $row['bookmaker'], 'captured_at' => $row['captured_at'], 'estimated' => (bool) $row['captured_estimated'], 'closing' => (bool) $row['is_closing'], 'odds' => []];
            $lines[$key]['odds'][$row['selection']] = $row['decimal_odds'];
        }
        return array_values($lines);
    }
}
