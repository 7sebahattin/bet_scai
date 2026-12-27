<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Odds\OddsBook;
use App\Odds\Value;

/** Biten maçların tahminlerini sonuçlandırır. Her maçta başlamadan önceki son tahmin değerlendirilir; gerçek bahislere dokunmaz. */
final class ResultService
{
    private const BATCH = 200;

    public function __construct(private readonly Database $db)
    {
    }

    /** @return int Sonuçlanan maç. Skoru sonradan düzelen maç yeniden değerlendirilir. */
    public function settle(): int
    {
        $matches = $this->db->rows("SELECT m.id, IF(q.code = 'football', m.home_score_regular, m.home_score) AS h, IF(q.code = 'football', m.away_score_regular, m.away_score) AS a, last.session
            FROM (SELECT match_id, MAX(analysis_session_id) AS session FROM predictions GROUP BY match_id) last JOIN matches m ON m.id = last.match_id JOIN teams t ON t.id = m.home_team_id JOIN sports q ON q.id = t.sport_id
            JOIN predictions p ON p.match_id = last.match_id AND p.analysis_session_id = last.session LEFT JOIN prediction_results r ON r.prediction_id = p.id
            WHERE m.status = 'finished' AND (r.id IS NULL OR r.settled_at < m.fetched_at)
            GROUP BY m.id, m.match_date, q.code, m.home_score_regular, m.home_score, m.away_score_regular, m.away_score, last.session HAVING h IS NOT NULL AND a IS NOT NULL ORDER BY m.match_date, m.id LIMIT " . self::BATCH);
        if ($matches === []) {
            return 0;
        }
        $closing = (new OddsBook($this->db))->closing(array_map(intval(...), array_column($matches, 'id')));
        foreach ($matches as $m) {
            $this->db->transaction(fn () => $this->match($m, $closing[(int) $m['id']] ?? []));
        }
        return count($matches);
    }

    /** @param array<string, mixed> $match @param array<string, array{odds: float, probability: float}> $closing */
    private function match(array $match, array $closing): void
    {
        [$h, $a] = [(int) $match['h'], (int) $match['a']];
        foreach ($this->db->rows("SELECT p.id, p.probability, p.push_probability, p.line_value, CONCAT(k.code, ':', x.code) AS code FROM predictions p JOIN market_selections x ON x.id = p.market_selection_id JOIN markets k ON k.id = x.market_id
            WHERE p.match_id = ? AND p.analysis_session_id = ?", [$match['id'], $match['session']]) as $p) {
            $outcome = Value::outcome($p['code'], (float) $p['line_value'], $h, $a);
            $last = $closing[$p['code'] . '|' . (float) $p['line_value']] ?? null;
            // İade edilen seçenek puanlanmaz; iade olasılığı olan çizgide kalan olasılık esas alınır.
            $own = (float) $p['probability'] / max(1e-9, 1 - (float) $p['push_probability']);
            [$brier, $loss] = self::binary($own, $outcome);
            [$marketBrier, $marketLoss] = $last === null ? [null, null] : self::binary($last['probability'], $outcome);
            $this->db->run('INSERT INTO prediction_results (prediction_id, outcome, actual_total, brier, log_loss, market_brier, market_log_loss, closing_odds, closing_probability, settled_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE outcome = VALUES(outcome), actual_total = VALUES(actual_total), brier = VALUES(brier), log_loss = VALUES(log_loss), market_brier = VALUES(market_brier), market_log_loss = VALUES(market_log_loss),
                closing_odds = VALUES(closing_odds), closing_probability = VALUES(closing_probability), settled_at = VALUES(settled_at)',
                [$p['id'], $outcome, $h + $a, $brier, $loss, $marketBrier, $marketLoss, $last['odds'] ?? null, $last === null ? null : round($last['probability'], 8), utc_now()]);
        }
    }

    /** @return array{?float, ?float} Tek seçeneğin Brier ve Log Loss değeri */
    private static function binary(float $p, string $outcome): array
    {
        if ($outcome === 'void') {
            return [null, null];
        }
        $hit = $outcome === 'won' ? 1 : 0;
        return [round(($p - $hit) ** 2, 8), round(-log(max(1e-9, $hit === 1 ? $p : 1 - $p)), 8)];
    }
}
