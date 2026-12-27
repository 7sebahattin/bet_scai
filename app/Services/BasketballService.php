<?php
declare(strict_types=1);

namespace App\Services;

use App\Basketball\NbaFiles;
use App\Core\Database;

/** NBA ekranlarının okuduğu maçlar, takımlar ve kayıtlı tahminler. */
final class BasketballService
{
    public const PAGE_SIZE = 40;
    private const MATCH = "SELECT m.id, m.match_date, m.kickoff_at, m.status, m.stage, m.home_score, m.away_score, m.home_team_id, m.away_team_id, m.season_id, h.name AS home, a.name AS away, s.label AS season
        FROM matches m JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
        WHERE q.code = 'basketball' ";
    /** Her maçın başlamadan önceki son tahmini; dayanağı oturumun ilk seçeneğinde durur. */
    private const PREDICTION = "SELECT m.id, m.match_date, m.kickoff_at, m.status, m.home_score, m.away_score, h.name AS home, a.name AS away, v.version, p.confidence, p.created_at, f.features, f.source_summary
        FROM predictions p JOIN prediction_features f ON f.prediction_id = p.id JOIN matches m ON m.id = p.match_id JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
        JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id JOIN model_versions v ON v.id = p.model_version_id
        WHERE q.code = 'basketball' AND p.analysis_session_id = (SELECT MAX(z.analysis_session_id) FROM predictions z WHERE z.match_id = p.match_id) ";

    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> Yeniden eskiye */
    public function seasons(): array
    {
        return $this->db->rows("SELECT s.id, s.label FROM seasons s JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id WHERE q.code = 'basketball' AND l.code = 'NBA' ORDER BY s.label DESC");
    }

    /** @return array{rows: list<array<string, mixed>>, more: bool} */
    public function matches(int $seasonId, bool $finished, int $page): array
    {
        $order = $finished ? 'DESC' : 'ASC';
        return $this->paged(self::MATCH . "AND m.season_id = ? AND m.status = ? ORDER BY m.match_date $order, m.kickoff_at, m.id", [$seasonId, $finished ? 'finished' : 'scheduled'], $page);
    }

    /** @return array<string, list<array<string, mixed>>> Konferans => takımlar; yalnızca normal sezon */
    public function standings(int $seasonId): array
    {
        $groups = [];
        foreach ($this->db->rows("SELECT t.id, t.name, t.conference, SUM(x.pf > x.pa) AS won, SUM(x.pf < x.pa) AS lost, AVG(x.pf) AS scored, AVG(x.pa) AS conceded
            FROM (
                SELECT home_team_id AS team_id, CAST(home_score AS SIGNED) AS pf, CAST(away_score AS SIGNED) AS pa FROM matches WHERE season_id = ? AND status = 'finished' AND stage = 'regular'
                UNION ALL SELECT away_team_id, CAST(away_score AS SIGNED), CAST(home_score AS SIGNED) FROM matches WHERE season_id = ? AND status = 'finished' AND stage = 'regular'
            ) x JOIN teams t ON t.id = x.team_id GROUP BY t.id, t.name, t.conference
            ORDER BY t.conference, SUM(x.pf > x.pa) / COUNT(*) DESC, AVG(x.pf - x.pa) DESC", [$seasonId, $seasonId]) as $row) {
            $groups[['East' => 'Doğu', 'West' => 'Batı'][$row['conference']] ?? 'NBA'][] = $row;
        }
        return $groups;
    }

    /** @return array<string, mixed>|null */
    public function team(int $id): ?array
    {
        return $this->db->row("SELECT t.id, t.name, t.conference FROM teams t JOIN sports q ON q.id = t.sport_id WHERE t.id = ? AND q.code = 'basketball'", [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function teamMatches(int $teamId, int $seasonId, bool $finished, int $limit): array
    {
        return $this->db->rows(self::MATCH . 'AND m.season_id = ? AND m.status = ? AND (m.home_team_id = ? OR m.away_team_id = ?) ORDER BY m.match_date ' . ($finished ? 'DESC' : 'ASC') . ' LIMIT ' . $limit,
            [$seasonId, $finished ? 'finished' : 'scheduled', $teamId, $teamId]);
    }

    /** @return array<string, array{played: int, won: int, scored: ?float, conceded: ?float}> all, home, away; $before gününden önceki maçlar */
    public function teamStats(int $teamId, int $seasonId, string $before = '9999-12-31'): array
    {
        $stats = [];
        foreach (['all' => '', 'home' => ' AND home_team_id = ' . $teamId, 'away' => ' AND away_team_id = ' . $teamId] as $place => $filter) {
            $row = $this->db->row("SELECT COUNT(*) AS played, COALESCE(SUM(IF(home_team_id = ?, home_score > away_score, away_score > home_score)), 0) AS won, AVG(IF(home_team_id = ?, home_score, away_score)) AS scored, AVG(IF(home_team_id = ?, away_score, home_score)) AS conceded
                FROM matches WHERE season_id = ? AND status = 'finished' AND match_date < ? AND (home_team_id = ? OR away_team_id = ?)$filter", [$teamId, $teamId, $teamId, $seasonId, $before, $teamId, $teamId]);
            $stats[$place] = ['played' => (int) $row['played'], 'won' => (int) $row['won'], 'scored' => $row['scored'] === null ? null : (float) $row['scored'], 'conceded' => $row['conceded'] === null ? null : (float) $row['conceded']];
        }
        return $stats;
    }

    /** @return list<array<string, mixed>> */
    public function lastMatches(int $teamId, string $before, int $limit): array
    {
        return $this->db->rows(self::MATCH . "AND m.status = 'finished' AND m.match_date < ? AND (m.home_team_id = ? OR m.away_team_id = ?) ORDER BY m.match_date DESC LIMIT " . $limit, [$before, $teamId, $teamId]);
    }

    /** @return array<string, mixed>|null */
    public function match(int $id): ?array
    {
        return $this->db->row(self::MATCH . 'AND m.id = ?', [$id]);
    }

    /** @return array<string, int> Oynanacak maç olan ABD günleri => maç sayısı */
    public function matchDays(string $from, string $to): array
    {
        return array_column($this->db->rows("SELECT m.match_date, COUNT(*) AS n FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
            WHERE q.code = 'basketball' AND m.status = 'scheduled' AND m.match_date BETWEEN ? AND ? GROUP BY m.match_date ORDER BY m.match_date", [$from, $to]), 'n', 'match_date');
    }

    /** @return list<array<string, mixed>> */
    public function dayMatches(string $date): array
    {
        return $this->db->rows(self::MATCH . "AND m.match_date = ? AND m.status <> 'postponed' ORDER BY m.kickoff_at, m.id", [$date]);
    }

    /** @return array<string, mixed>|null Bu sezonun indirme durumu */
    public function status(string $label): ?array
    {
        $row = $this->db->row("SELECT SUM(m.status = 'finished') AS finished, SUM(m.status <> 'postponed') AS total, MAX(IF(m.status = 'finished', m.match_date, NULL)) AS last_result, SUM(m.status = 'scheduled' AND m.match_date < ?) AS waiting
            FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id WHERE q.code = 'basketball' AND s.label = ?", [NbaFiles::today(), $label]);
        return $row['total'] === null ? null : $row;
    }

    /** @return array<int, array<string, mixed>> Maç => tahmin */
    public function dayPredictions(string $date): array
    {
        return array_column(ScoreService::attach($this->db, array_map(self::decode(...), $this->db->rows(self::PREDICTION . 'AND m.match_date = ? ORDER BY m.kickoff_at, m.id', [$date]))), null, 'id');
    }

    /** @return array<int, array<string, mixed>> Başlamamış maçlar => tahmin */
    public function upcoming(): array
    {
        return array_column(array_map(self::decode(...), $this->db->rows(self::PREDICTION . "AND m.status = 'scheduled' AND m.kickoff_at > ? ORDER BY m.kickoff_at, m.id", [utc_now()])), null, 'id');
    }

    /** @return array<string, mixed>|null */
    public function prediction(int $matchId): ?array
    {
        $row = $this->db->row(self::PREDICTION . 'AND m.id = ?', [$matchId]);
        return $row === null ? null : ScoreService::attach($this->db, [self::decode($row)])[0];
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit): array
    {
        return ScoreService::attach($this->db, array_map(self::decode(...), $this->db->rows(self::PREDICTION . 'ORDER BY p.created_at DESC, m.kickoff_at, m.id LIMIT ' . $limit)));
    }

    /** @return array{rows: list<array<string, mixed>>, more: bool} */
    public function history(bool $finished, int $page): array
    {
        $data = $this->paged(self::PREDICTION . 'AND m.status = ? ORDER BY m.match_date ' . ($finished ? 'DESC' : 'ASC') . ', m.kickoff_at, m.id', [$finished ? 'finished' : 'scheduled'], $page);
        return ['rows' => ScoreService::attach($this->db, array_map(self::decode(...), $data['rows'])), 'more' => $data['more']];
    }

    /** @return array{played: int, hits: int, expected: float, margin_error: float, total_error: float} Sonuçlanan tahminlerin özeti; hatalar ortalama mutlak sayı farkıdır */
    public function summary(): array
    {
        $sum = ['played' => 0, 'hits' => 0, 'expected' => 0.0, 'margin_error' => 0.0, 'total_error' => 0.0];
        foreach ($this->db->rows(self::PREDICTION . "AND m.status = 'finished'") as $row) {
            $f = self::decode($row)['features'];
            $margin = $row['home_score'] - $row['away_score'];
            $sum['played']++;
            $sum['hits'] += (int) (($f['home_win'] >= 0.5) === ($margin > 0));
            $sum['expected'] += max($f['home_win'], 1 - $f['home_win']);
            $sum['margin_error'] += abs($f['margin'] - $margin);
            $sum['total_error'] += abs($f['total'] - $row['home_score'] - $row['away_score']);
        }
        $n = max(1, $sum['played']);
        return ['margin_error' => $sum['margin_error'] / $n, 'total_error' => $sum['total_error'] / $n] + $sum;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function decode(array $row): array
    {
        return ['features' => json_decode($row['features'], true), 'source' => json_decode($row['source_summary'], true)] + $row;
    }

    /** @param list<mixed> $values @return array{rows: list<array<string, mixed>>, more: bool} */
    private function paged(string $sql, array $values, int $page): array
    {
        $rows = $this->db->rows($sql . ' LIMIT ' . (self::PAGE_SIZE + 1) . ' OFFSET ' . (max(1, $page) - 1) * self::PAGE_SIZE, $values);
        return ['rows' => array_slice($rows, 0, self::PAGE_SIZE), 'more' => count($rows) > self::PAGE_SIZE];
    }
}
