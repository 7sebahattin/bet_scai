<?php
declare(strict_types=1);

namespace App\Analytics;

use App\Prediction\NbaModel;

final class NbaSearch implements SearchSpace
{
    public function trials(): array
    {
        return [
            ['elo_k', 1.3, true], ['elo_k', 0.75, true], ['learn', 1.4, true], ['learn', 0.7, true], ['weight_elo', 0.2, false], ['weight_elo', -0.2, false], ['elo_home', 15, false], ['elo_home', -15, false],
            ['elo_carry', 0.1, false], ['elo_carry', -0.1, false], ['carry', 0.15, false], ['carry', -0.15, false], ['elo_per_point', 3, false], ['elo_per_point', -3, false], ['total_spread', 0.15, false], ['total_spread', -0.15, false],
        ];
    }

    public function change(array $params, string $key, float $amount, bool $factor): ?array
    {
        $value = round($factor ? $params[$key] * $amount : $params[$key] + $amount, 4);
        $limit = ['elo_k' => 60, 'learn' => 0.3, 'weight_elo' => 1, 'elo_home' => 150, 'elo_carry' => 1, 'carry' => 1, 'elo_per_point' => 50, 'total_spread' => 1.2][$key];
        return $value < ($key === 'elo_per_point' ? 10 : 0) || $value > $limit ? null : [$key => $value] + $params;
    }

    public function score(array $matches, array $params, int $from, int $to): array
    {
        [$margin, $total, $n] = self::errors($matches, $params, $from, $to);
        // Normal dağılımda ortalama Log Loss, tipik hatanın logaritmasıyla değişir.
        return ['sum' => $n === 0 ? 0.0 : $n * (log($margin) + log($total)), 'count' => $n];
    }

    public function finish(array $matches, array $params, int $from, int $to): array
    {
        [$margin, $total] = self::errors($matches, $params, $from, $to);
        return ['sd_margin' => round($margin, 1), 'sd_total' => round($total, 1)] + $params;
    }

    public function compare(array $matches, array $old, array $new, int $from, int $to): array
    {
        $past = array_filter($matches, static fn (array $m): bool => $m['day'] < $from);
        $n = max(1, count($past));
        $home = max(0.01, count(array_filter($past, static fn (array $m): bool => $m['h'] > $m['a'])) / $n);
        $lead = array_sum(array_map(static fn (array $m): int => $m['h'] - $m['a'], $past)) / $n;
        $after = NbaBacktest::run(self::until($matches, $to), $from, $new);
        $rows = [];
        foreach (NbaBacktest::run(self::until($matches, $to), $from, $old) as $i => $p) {
            $q = $after[$i];
            // Lig ortalamasındaki çizgi iki sürümde de aynıdır.
            $line = floor(2 * $p['average']) + 0.5;
            $over = static fn (array $x, array $params): float => NbaModel::total($x['total'], $params['sd_total'], $line)['win'];
            $rows[] = [
                'HANDICAP' => ['old' => [$p['home_win'], 1 - $p['home_win']], 'new' => [$q['home_win'], 1 - $q['home_win']], 'plain' => [$home, 1 - $home], 'actual' => $p['actual_margin'] > 0 ? 0 : 1,
                    'errors' => [($p['margin'] - $p['actual_margin']) ** 2, ($q['margin'] - $p['actual_margin']) ** 2, ($lead - $p['actual_margin']) ** 2]],
                'TOTAL' => ['old' => [$over($p, $old), 1 - $over($p, $old)], 'new' => [$over($q, $new), 1 - $over($q, $new)], 'plain' => [0.5, 0.5], 'actual' => $p['actual_total'] > $line ? 0 : 1,
                    'errors' => [($p['total'] - $p['actual_total']) ** 2, ($q['total'] - $p['actual_total']) ** 2, (2 * $p['average'] - $p['actual_total']) ** 2]],
            ];
        }
        return $rows;
    }

    /** @param list<array<string, int>> $matches @param array<string, float> $params @return array{float, float, int} Fark ve toplamın tipik hatası, maç sayısı */
    private static function errors(array $matches, array $params, int $from, int $to): array
    {
        $rows = NbaBacktest::run(self::until($matches, $to), $from, $params);
        $n = count($rows);
        $typical = static fn (string $key): float => $n === 0 ? 1.0 : sqrt(array_sum(array_map(static fn (array $r): float => ($r[$key] - $r['actual_' . $key]) ** 2, $rows)) / $n);
        return [$typical('margin'), $typical('total'), $n];
    }

    /** @param list<array<string, int>> $matches @return list<array<string, int>> */
    private static function until(array $matches, int $to): array
    {
        return array_values(array_filter($matches, static fn (array $m): bool => $m['day'] < $to));
    }
}
