<?php
declare(strict_types=1);

namespace App\Services;

use App\Analytics\FootballBacktest;
use App\Analytics\Paired;
use App\Core\Database;
use App\Odds\OddsBook;
use App\Odds\Value;

/** Sonuçlanan tahminlerin başarısı. Gerçek bahisler ayrı hesaplanır ve bu sayılara karışmaz. */
final class PerformanceService
{
    /** Bundan az maçta sonuçlar yorumlanmaz. */
    public const ENOUGH = 100;
    private const NAMES = [
        'football' => ['1X2' => 'Maç sonucu', 'TOTAL' => '2.5 Alt / Üst', 'BTTS' => 'Karşılıklı gol'],
        'basketball' => ['WINNER' => 'Maçı kazanan', 'HANDICAP' => 'Handikap, piyasa çizgisinde', 'TOTAL' => 'Toplam sayı, piyasa çizgisinde'],
    ];
    private const ODDS_RANGES = [[1, 1.5], [1.5, 2], [2, 3], [3, 5], [5, INF]];
    private const VALUE_RANGES = [[0, 0.05], [0.05, 0.1], [0.1, INF]];

    public function __construct(private readonly Database $db)
    {
    }

    /** @param int $days Son kaç gün; 0 hepsi @return array{matches: int, first: ?string, markets: array<string, array<string, mixed>>, leagues: list<array<string, mixed>>, paper: array<string, mixed>} */
    public function report(string $sport, int $days): array
    {
        $groups = $this->groups($sport, $days);
        $first = $groups === [] ? null : min(array_column($groups, 'date'));
        $base = $first === null ? [] : $this->base($sport, $first);
        $markets = $leagues = [];
        foreach ($this->scored($groups) as $g) {
            $markets[$g['type']][] = $g;
            if ($g['type'] === '1X2') {
                $leagues[$g['league']][] = $g;
            }
        }
        $report = [];
        foreach (self::NAMES[$sport] as $type => $name) {
            if (isset($markets[$type])) {
                $report[$type] = ['name' => $name] + self::market($markets[$type], $base[$type] ?? [0.5, 0.5]);
            }
        }
        $byLeague = [];
        foreach ($leagues as $name => $list) {
            $byLeague[] = ['name' => $name] + self::market($list, $base['1X2']);
        }
        return ['matches' => count(array_unique(array_column($groups, 'match'))), 'first' => $first, 'markets' => $report, 'leagues' => $byLeague, 'paper' => self::paper($groups)];
    }

    /** @return list<array<string, mixed>> Maç, market ve çizgi başına bir kayıt; seçenekler sıralı */
    private function groups(string $sport, int $days): array
    {
        $groups = [];
        foreach ($this->db->rows("SELECT p.match_id, m.match_date, l.name AS league, k.code AS market, x.code AS side, p.line_value, p.probability, p.push_probability, p.offered_odds, p.expected_value, p.fair_market_probability, r.outcome, r.closing_probability
            FROM prediction_results r JOIN predictions p ON p.id = r.prediction_id JOIN market_selections x ON x.id = p.market_selection_id JOIN markets k ON k.id = x.market_id JOIN sports q ON q.id = k.sport_id
            JOIN matches m ON m.id = p.match_id JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id
            WHERE q.code = ? AND m.match_date >= ? AND (q.code = 'football' OR (k.code = 'HANDICAP' AND p.line_value = 0) OR p.offered_odds IS NOT NULL OR r.closing_probability IS NOT NULL)
            AND p.analysis_session_id = (SELECT MAX(z.analysis_session_id) FROM predictions z WHERE z.match_id = p.match_id) ORDER BY m.match_date, m.id", [$sport, $days === 0 ? '1970-01-01' : gmdate('Y-m-d', time() - $days * 86400)]) as $r) {
            $line = $r['side'] === 'AWAY' ? 0 - (float) $r['line_value'] : (float) $r['line_value'];
            $key = $r['match_id'] . '|' . $r['market'] . '|' . $line;
            $groups[$key] ??= ['match' => (int) $r['match_id'], 'date' => $r['match_date'], 'league' => $r['league'], 'market' => $r['market'], 'type' => $r['market'] === 'HANDICAP' && $line === 0.0 ? 'WINNER' : $r['market'], 'sides' => []];
            $groups[$key]['sides'][$r['side']] = [
                'p' => (float) $r['probability'], 'push' => (float) $r['push_probability'], 'outcome' => $r['outcome'], 'closing' => $r['closing_probability'] === null ? null : (float) $r['closing_probability'],
                'odds' => $r['offered_odds'] === null ? null : (float) $r['offered_odds'], 'ev' => $r['expected_value'] === null ? null : (float) $r['expected_value'],
                'market' => $r['fair_market_probability'] === null ? null : (float) $r['fair_market_probability'],
            ];
        }
        return array_values($groups);
    }

    /**
     * Puanlanabilir kayıtlar. NBA handikap ve toplamda yalnızca piyasanın çizgisi, her maçtan bir kez alınır; modelin kendi çizgileri hep %50 civarı olduğu için bir şey ölçmez.
     *
     * @param list<array<string, mixed>> $groups
     * @return list<array<string, mixed>> probabilities, actual, closing eklenmiş
     */
    private function scored(array $groups): array
    {
        $result = [];
        foreach ($groups as $g) {
            $sides = array_map(static fn (string $side): ?array => $g['sides'][$side] ?? null, OddsBook::MARKETS[$g['market']]);
            if (in_array(null, $sides, true) || in_array('void', array_column($sides, 'outcome'), true)) {
                continue;
            }
            $closing = array_column($sides, 'closing');
            $closing = in_array(null, $closing, true) ? null : $closing;
            $chosen = count($sides) === 2 && $g['league'] === 'NBA' && $g['type'] !== 'WINNER';
            if ($chosen && $closing === null) {
                continue;
            }
            $sum = array_sum(array_column($sides, 'p'));
            $result[$g['match'] . '|' . $g['type']] ??= $g + ['probabilities' => array_map(static fn (array $s): float => $s['p'] / $sum, $sides), 'actual' => (int) array_search('won', array_column($sides, 'outcome'), true), 'closing' => $closing];
        }
        return array_values($result);
    }

    /** @param list<array<string, mixed>> $list @param list<float> $base @return array<string, mixed> */
    private static function market(array $list, array $base): array
    {
        $loss = static fn (array $p, int $actual): float => -log(max(1e-9, $p[$actual]));
        $model = FootballBacktest::score(array_map(static fn (array $g): array => [$g['probabilities'], $g['actual']], $list));
        $plain = FootballBacktest::score(array_map(static fn (array $g): array => [$base, $g['actual']], $list));
        $priced = array_values(array_filter($list, static fn (array $g): bool => $g['closing'] !== null));
        $best = array_map(static fn (array $g): float => max($g['probabilities']), $list);
        return $model + [
            'hits' => count(array_filter($list, static fn (array $g): bool => $g['probabilities'][$g['actual']] === max($g['probabilities']))), 'expected' => array_sum($best),
            'base_brier' => $plain['brier'], 'base_log_loss' => $plain['log_loss'],
            // Artı fark modelin daha iyi olduğunu gösterir.
            'against_base' => Paired::test(array_map(static fn (array $g): float => $loss($base, $g['actual']) - $loss($g['probabilities'], $g['actual']), $list)),
            'priced' => count($priced),
            'priced_log_loss' => $priced === [] ? null : FootballBacktest::score(array_map(static fn (array $g): array => [$g['probabilities'], $g['actual']], $priced))['log_loss'],
            'market_log_loss' => $priced === [] ? null : FootballBacktest::score(array_map(static fn (array $g): array => [$g['closing'], $g['actual']], $priced))['log_loss'],
            'against_market' => Paired::test(array_map(static fn (array $g): float => $loss($g['closing'], $g['actual']) - $loss($g['probabilities'], $g['actual']), $priced)),
        ];
    }

    /** İlk değerlendirilen maçtan önceki sonuçların oranları: hep aynı olasılığı söyleyen kıyas. @return array<string, list<float>> */
    private function base(string $sport, string $before): array
    {
        if ($sport === 'basketball') {
            $r = $this->db->row("SELECT AVG(m.home_score > m.away_score) AS home FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id WHERE l.code = 'NBA' AND m.status = 'finished' AND m.match_date < ?", [$before]);
            $home = min(0.99, max(0.01, (float) ($r['home'] ?? 0.5)));
            return ['WINNER' => [$home, 1 - $home]];
        }
        $r = $this->db->row("SELECT COUNT(*) AS n, SUM(m.home_score_regular > m.away_score_regular) AS home, SUM(m.home_score_regular = m.away_score_regular) AS draw, SUM(m.home_score_regular + m.away_score_regular > 2) AS over_line, SUM(m.home_score_regular > 0 AND m.away_score_regular > 0) AS both_score
            FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id WHERE q.code = 'football' AND l.is_active = 1 AND m.status = 'finished' AND m.match_date < ?", [$before]);
        $n = $r['n'] + 3;
        $over = ($r['over_line'] + 1) / ($r['n'] + 2);
        $both = ($r['both_score'] + 1) / ($r['n'] + 2);
        return ['1X2' => [($r['home'] + 1) / $n, ($r['draw'] + 1) / $n, ($r['n'] - $r['home'] - $r['draw'] + 1) / $n], 'TOTAL' => [$over, 1 - $over], 'BTTS' => [$both, 1 - $both]];
    }

    /**
     * Kâğıt üzerinde bahis: her maç ve markette değeri en yüksek seçeneğe 1 birim.
     *
     * @param list<array<string, mixed>> $groups
     * @return array{value: array<string, mixed>, careful: array<string, mixed>, odds: list<array<string, mixed>>, values: list<array<string, mixed>>}
     */
    private static function paper(array $groups): array
    {
        $picks = [];
        foreach ($groups as $g) {
            foreach ($g['sides'] as $s) {
                if ($s['odds'] !== null && $s['ev'] > 0) {
                    $key = $g['match'] . '|' . $g['type'];
                    if (!isset($picks[$key]) || $picks[$key]['ev'] < $s['ev']) {
                        $safe = $s['market'] === null ? null : Value::expected(Value::blend($s['p'], $s['market'], $s['push']), $s['odds'], $s['push']);
                        $picks[$key] = ['odds' => $s['odds'], 'ev' => $s['ev'], 'careful' => $safe !== null && $safe > 0, 'profit' => match ($s['outcome']) { 'won' => $s['odds'] - 1, 'lost' => -1.0, default => 0.0 }];
                    }
                }
            }
        }
        $within = static fn (string $key, array $ranges): array => array_values(array_filter(array_map(static fn (array $r): array => ['from' => $r[0], 'to' => $r[1]]
            + self::roi(array_filter($picks, static fn (array $p): bool => $p[$key] >= $r[0] && $p[$key] < $r[1])), $ranges), static fn (array $r): bool => $r['count'] > 0));
        return ['value' => self::roi($picks), 'careful' => self::roi(array_filter($picks, static fn (array $p): bool => $p['careful'])), 'odds' => $within('odds', self::ODDS_RANGES), 'values' => $within('ev', self::VALUE_RANGES)];
    }

    /** @param array<array{profit: float}> $picks @return array{count: int, won: int, profit: float, roi: ?float, error: ?float} */
    private static function roi(array $picks): array
    {
        $profits = array_values(array_column($picks, 'profit'));
        $n = count($profits);
        return ['count' => $n, 'won' => count(array_filter($profits, static fn (float $p): bool => $p > 0)), 'profit' => array_sum($profits), 'roi' => $n === 0 ? null : array_sum($profits) / $n, 'error' => Paired::test($profits)['error'] ?? null];
    }
}
