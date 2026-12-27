<?php
declare(strict_types=1);

namespace App\Analytics;

final class FootballSearch implements SearchSpace
{
    public function trials(): array
    {
        return [
            ['half_life', 1.4, true], ['half_life', 0.7, true], ['shrink', 1.6, true], ['shrink', 0.6, true], ['weight_elo', 0.2, false], ['weight_elo', -0.2, false],
            ['total_spread', 0.15, false], ['total_spread', -0.15, false], ['elo_k', 1.3, true], ['elo_k', 0.75, true], ['elo_slope', 0.2, false], ['elo_slope', -0.2, false],
        ];
    }

    public function change(array $params, string $key, float $amount, bool $factor): ?array
    {
        $value = round($factor ? $params[$key] * $amount : $params[$key] + $amount, 4);
        $limit = ['half_life' => 1500, 'shrink' => 60, 'weight_elo' => 1, 'total_spread' => 1.2, 'elo_k' => 60, 'elo_slope' => 4][$key];
        if ($value < 0 || $value > $limit) {
            return null;
        }
        // Dixon-Coles ile Elo'nun payı birlikte 1 eder.
        return ($key === 'weight_elo' ? ['weight_elo' => $value, 'weight_dixon_coles' => round(1 - $value, 4)] : [$key => $value]) + $params;
    }

    public function score(array $matches, array $params, int $from, int $to): array
    {
        $rows = FootballBacktest::days($matches, $from, $to, $params);
        $sum = 0.0;
        foreach ($rows as ['match' => $m, 'prediction' => $p]) {
            $sum -= log($p['result'][self::result($m)]) + log(self::over($p)[self::total($m)]);
        }
        return ['sum' => $sum, 'count' => count($rows)];
    }

    public function finish(array $matches, array $params, int $from, int $to): array
    {
        return $params;
    }

    public function compare(array $matches, array $old, array $new, int $from, int $to): array
    {
        $result = [1, 1, 1];
        $total = [1, 1];
        foreach ($matches as $m) {
            if ($m['day'] < $from) {
                $result[self::result($m)]++;
                $total[self::total($m)]++;
            }
        }
        $share = static fn (array $counts): array => array_map(static fn (int $c): float => $c / array_sum($counts), $counts);
        $after = FootballBacktest::days($matches, $from, $to, $new);
        $rows = [];
        foreach (FootballBacktest::days($matches, $from, $to, $old) as $i => ['match' => $m, 'prediction' => $p]) {
            $q = $after[$i]['prediction'];
            $rows[] = [
                '1X2' => ['old' => $p['result'], 'new' => $q['result'], 'plain' => $share($result), 'actual' => self::result($m)],
                'TOTAL' => ['old' => self::over($p), 'new' => self::over($q), 'plain' => $share($total), 'actual' => self::total($m)],
            ];
        }
        return $rows;
    }

    /** @param array<string, int> $m */
    private static function result(array $m): int
    {
        return 1 - ($m['h'] <=> $m['a']);
    }

    /** @param array<string, int> $m */
    private static function total(array $m): int
    {
        return $m['h'] + $m['a'] > 2.5 ? 0 : 1;
    }

    /** @param array<string, mixed> $prediction @return list<float> */
    private static function over(array $prediction): array
    {
        return [$prediction['over'], 1 - $prediction['over']];
    }
}
