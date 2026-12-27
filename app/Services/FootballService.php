<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Futbol ekranlarının okuduğu veriler. */
final class FootballService
{
    public const PAGE_SIZE = 40;
    private const MATCH = 'SELECT m.id, m.match_date, m.kickoff_at, m.date_confirmed, m.status, m.home_score, m.away_score, m.home_team_id, m.away_team_id,
            m.season_id, m.round, h.name AS home, a.name AS away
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
     * Sezon özeti; $before verilirse yalnızca o günden önceki maçlar sayılır.
     *
     * @return array<string, array{played: int, scored: ?float, conceded: ?float, over: ?float, both: ?float, clean: ?float}> all, home, away
     */
    public function teamStats(int $teamId, int $seasonId, ?string $before = null): array
    {
        $rows = $this->db->rows("SELECT m.home_team_id = ? AS is_home, m.home_score_regular AS h, m.away_score_regular AS a FROM matches m
            WHERE m.season_id = ? AND m.status = 'finished' AND (m.home_team_id = ? OR m.away_team_id = ?) AND m.match_date < ?", [$teamId, $seasonId, $teamId, $teamId, $before ?? '9999-12-31']);
        $stats = [];
        foreach (['all' => null, 'home' => 1, 'away' => 0] as $place => $isHome) {
            $games = array_values(array_filter($rows, static fn (array $r): bool => $isHome === null || (int) $r['is_home'] === $isHome));
            $goals = array_map(static fn (array $r): array => $r['is_home'] ? [(int) $r['h'], (int) $r['a']] : [(int) $r['a'], (int) $r['h']], $games);
            $average = static fn (callable $value): ?float => $goals === [] ? null : array_sum(array_map($value, $goals)) / count($goals);
            $stats[$place] = [
                'played' => count($goals),
                'scored' => $average(static fn (array $g): int => $g[0]),
                'conceded' => $average(static fn (array $g): int => $g[1]),
                'over' => $average(static fn (array $g): int => (int) (array_sum($g) > 2)),
                'both' => $average(static fn (array $g): int => (int) ($g[0] > 0 && $g[1] > 0)),
                'clean' => $average(static fn (array $g): int => (int) ($g[1] === 0)),
            ];
        }
        return $stats;
    }

    /** @return list<array<string, mixed>> Verilen günden önceki son maçlar */
    public function lastMatches(int $teamId, string $before, int $limit): array
    {
        return $this->db->rows(self::MATCH . "WHERE m.status = 'finished' AND m.match_date < ? AND (m.home_team_id = ? OR m.away_team_id = ?) ORDER BY m.match_date DESC LIMIT " . $limit, [$before, $teamId, $teamId]);
    }

    /** @return list<array<string, mixed>> İki takımın verilen günden önceki karşılaşmaları */
    public function meetings(int $a, int $b, string $before): array
    {
        return $this->db->rows(self::MATCH . "WHERE m.status = 'finished' AND m.match_date < ? AND ((m.home_team_id = ? AND m.away_team_id = ?) OR (m.home_team_id = ? AND m.away_team_id = ?))
            ORDER BY m.match_date DESC LIMIT 8", [$before, $a, $b, $b, $a]);
    }

    /** @return array<string, int> Oynanacak maç olan günler => maç sayısı */
    public function matchDays(string $from, string $to): array
    {
        return array_column($this->db->rows("SELECT m.match_date, COUNT(*) AS n FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id
            WHERE p.code = 'football' AND l.is_active = 1 AND m.status = 'scheduled' AND m.match_date BETWEEN ? AND ? GROUP BY m.match_date ORDER BY m.match_date", [$from, $to]), 'n', 'match_date');
    }

    /** @param list<string> $leagues @return list<array<string, mixed>> */
    public function dayMatches(string $date, array $leagues): array
    {
        return $this->db->rows(self::MATCH . "JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id
            WHERE p.code = 'football' AND m.match_date = ? AND l.code IN (" . implode(', ', array_fill(0, count($leagues), '?')) . ') ORDER BY m.kickoff_at IS NULL, m.kickoff_at, m.id', [$date, ...$leagues]);
    }

    /** @return list<array<string, mixed>> Lig başına son durum */
    public function leagueStatus(string $label): array
    {
        return $this->db->rows("SELECT l.name, l.code, SUM(m.status = 'finished') AS finished, COUNT(*) AS total, MAX(IF(m.status = 'finished', m.match_date, NULL)) AS last_result,
                SUM(m.status <> 'finished' AND m.match_date < ?) AS waiting
            FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id
            WHERE p.code = 'football' AND l.is_active = 1 AND s.label = ? GROUP BY l.id, l.name, l.code ORDER BY FIELD(l.code, 'E0', 'SP1', 'D1', 'I1', 'F1')", [local_time(utc_now(), 'Y-m-d'), $label]);
    }

    /** @return array<string, mixed>|null */
    public function match(int $id): ?array
    {
        $match = $this->db->row(self::MATCH . "JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id WHERE m.id = ? AND p.code = 'football'", [$id]);
        return $match === null ? null : $match + (array) $this->db->row('SELECT s.label AS season, l.name AS league, l.code AS league_code FROM seasons s JOIN leagues l ON l.id = s.league_id WHERE s.id = ?', [$match['season_id']]);
    }
}
