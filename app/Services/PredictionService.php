<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Kayıtlı futbol tahminlerini okur. Her maçın başlamadan önceki son tahmini esas alınır. */
final class PredictionService
{
    public const PAGE_SIZE = 40;
    private const SELECT = "SELECT m.id, m.match_date, m.kickoff_at, m.date_confirmed, m.status, m.home_score_regular AS home_score, m.away_score_regular AS away_score, h.name AS home, a.name AS away,
            l.name AS league, l.code AS league_code, v.version, MIN(p.confidence) AS confidence, MAX(p.created_at) AS created_at,
            MAX(IF(x.code = 'HOME', p.probability, NULL)) AS p_home, MAX(IF(x.code = 'DRAW', p.probability, NULL)) AS p_draw, MAX(IF(x.code = 'AWAY', p.probability, NULL)) AS p_away,
            MAX(IF(x.code = 'OVER', p.probability, NULL)) AS p_over, MAX(IF(x.code = 'UNDER', p.probability, NULL)) AS p_under,
            MAX(IF(x.code = 'YES', p.probability, NULL)) AS p_yes, MAX(IF(x.code = 'NO', p.probability, NULL)) AS p_no, MIN(p.id) AS prediction_id
        FROM predictions p JOIN matches m ON m.id = p.match_id JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
        JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id JOIN market_selections x ON x.id = p.market_selection_id JOIN model_versions v ON v.id = p.model_version_id
        WHERE q.code = 'football' AND p.analysis_session_id = (SELECT MAX(z.analysis_session_id) FROM predictions z WHERE z.match_id = p.match_id)";
    private const GROUP = ' GROUP BY m.id, m.match_date, m.kickoff_at, m.date_confirmed, m.status, m.home_score_regular, m.away_score_regular, h.name, a.name, l.name, l.code, v.version ';

    public function __construct(private readonly Database $db)
    {
    }

    /** @param list<string> $leagues @return list<array<string, mixed>> */
    public function day(string $date, array $leagues): array
    {
        return $leagues === [] ? [] : ScoreService::attach($this->db, $this->db->rows(self::SELECT . ' AND m.match_date = ? AND l.code IN (' . implode(', ', array_fill(0, count($leagues), '?')) . ')' . self::GROUP . 'ORDER BY m.kickoff_at IS NULL, m.kickoff_at, m.id', [$date, ...$leagues]));
    }

    /** @return array{rows: list<array<string, mixed>>, more: bool} */
    public function history(?string $league, bool $finished, int $page): array
    {
        $rows = $this->db->rows(self::SELECT . ' AND m.status = ?' . ($league === null ? '' : ' AND l.code = ?') . self::GROUP . 'ORDER BY m.match_date ' . ($finished ? 'DESC' : 'ASC') . ', m.kickoff_at, m.id LIMIT '
            . (self::PAGE_SIZE + 1) . ' OFFSET ' . (max(1, $page) - 1) * self::PAGE_SIZE, [$finished ? 'finished' : 'scheduled', ...($league === null ? [] : [$league])]);
        return ['rows' => ScoreService::attach($this->db, array_slice($rows, 0, self::PAGE_SIZE)), 'more' => count($rows) > self::PAGE_SIZE];
    }

    /** @return list<array<string, mixed>> En son analiz edilen maçlar */
    public function recent(int $limit): array
    {
        return ScoreService::attach($this->db, $this->db->rows(self::SELECT . self::GROUP . 'ORDER BY created_at DESC, m.kickoff_at, m.id LIMIT ' . $limit));
    }

    /** @return array<int, array<string, mixed>> Başlamamış maçlar => tahmin */
    public function upcoming(): array
    {
        return array_column($this->db->rows(self::SELECT . " AND m.status = 'scheduled' AND IF(m.kickoff_at IS NULL, m.match_date > ?, m.kickoff_at > ?)" . self::GROUP . 'ORDER BY m.match_date, m.kickoff_at, m.id', [local_time(utc_now(), 'Y-m-d'), utc_now()]), null, 'id');
    }

    /** @return array<string, mixed>|null Tahmin, dayanağıyla birlikte */
    public function match(int $matchId): ?array
    {
        $row = $this->db->rows(self::SELECT . ' AND m.id = ?' . self::GROUP, [$matchId])[0] ?? null;
        if ($row === null) {
            return null;
        }
        $detail = $this->db->row('SELECT features, source_summary FROM prediction_features WHERE prediction_id = ?', [$row['prediction_id']]);
        return ScoreService::attach($this->db, [$row])[0] + ['features' => json_decode($detail['features'], true), 'source' => json_decode($detail['source_summary'], true)];
    }

    /**
     * Sonuçlanan maçlarda en olası görülen seçeneklerin tutma sayısı ve modelin kendi beklentisi.
     *
     * @return array{played: int, result_hits: int, result_expected: float, total_hits: int, total_expected: float}
     */
    public function summary(?string $league): array
    {
        $sum = ['played' => 0, 'result_hits' => 0, 'result_expected' => 0.0, 'total_hits' => 0, 'total_expected' => 0.0];
        foreach ($this->db->rows(self::SELECT . " AND m.status = 'finished'" . ($league === null ? '' : ' AND l.code = ?') . self::GROUP, $league === null ? [] : [$league]) as $row) {
            $outcome = self::outcome($row);
            foreach (['result' => ['home', 'draw', 'away'], 'total' => ['over', 'under']] as $market => $options) {
                $best = self::favourite($row, $options);
                $sum[$market . '_expected'] += (float) $row['p_' . $best];
                $sum[$market . '_hits'] += (int) in_array($best, $outcome, true);
            }
            $sum['played']++;
        }
        return $sum;
    }

    /** @param array<string, mixed> $row @param list<string> $options */
    public static function favourite(array $row, array $options): string
    {
        usort($options, static fn (string $a, string $b): int => (float) $row['p_' . $b] <=> (float) $row['p_' . $a]);
        return $options[0];
    }

    /** @param array<string, mixed> $row @return list<string> Gerçekleşen seçenekler; maç bitmediyse boş */
    public static function outcome(array $row): array
    {
        if ($row['status'] !== 'finished') {
            return [];
        }
        return [['home', 'draw', 'away'][1 - ($row['home_score'] <=> $row['away_score'])], $row['home_score'] + $row['away_score'] > 2.5 ? 'over' : 'under', $row['home_score'] > 0 && $row['away_score'] > 0 ? 'yes' : 'no'];
    }
}
