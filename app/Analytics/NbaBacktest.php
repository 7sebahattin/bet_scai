<?php
declare(strict_types=1);

namespace App\Analytics;

use App\Prediction\NbaModel;

/** Geçmişe dönük sınav: her günün maçları yalnızca o günden önceki sonuçlarla tahmin edilir. */
final class NbaBacktest
{
    /**
     * @param list<array{day: int, season: int, home: int, away: int, h: int, a: int}> $matches Eskiden yeniye
     * @param array<string, float> $params
     * @return list<array<string, float|int>> $from gününden sonraki maçların tahmini ve sonucu
     */
    public static function run(array $matches, int $from, array $params = []): array
    {
        $model = new NbaModel($params);
        $rows = $last = $waiting = [];
        $day = null;
        foreach ($matches as $m) {
            if ($m['day'] !== $day) {
                array_walk($waiting, static fn (array $w) => $model->learn($w));
                $waiting = [];
                $day = $m['day'];
            }
            if ($day >= $from) {
                $p = $model->predict($m['home'], $m['away'], $m['season'], ($last[$m['home']] ?? 0) === $day - 1, ($last[$m['away']] ?? 0) === $day - 1);
                $rows[] = ['margin' => $p['margin'], 'total' => $p['total'], 'home_win' => $p['home_win'], 'average' => $p['average'], 'actual_margin' => $m['h'] - $m['a'], 'actual_total' => $m['h'] + $m['a']];
            }
            $last[$m['home']] = $last[$m['away']] = $day;
            $waiting[] = $m;
        }
        return $rows;
    }

    /** @param list<array{0: float, 1: int}> $pairs Olasılık ve gerçekleşti mi @return array{n: int, brier: float, log_loss: float, bins: list<array<string, float|int>>} */
    public static function score(array $pairs): array
    {
        $brier = $loss = 0.0;
        $bins = [];
        foreach ($pairs as [$p, $won]) {
            $brier += ($p - $won) ** 2;
            $loss -= log($won === 1 ? $p : 1 - $p);
            foreach ([[$p, $won], [1 - $p, 1 - $won]] as [$q, $hit]) {
                $bin = (int) min(9, floor($q * 10));
                $bins[$bin] ??= ['from' => $bin / 10, 'count' => 0, 'predicted' => 0.0, 'actual' => 0];
                $bins[$bin]['count']++;
                $bins[$bin]['predicted'] += $q;
                $bins[$bin]['actual'] += $hit;
            }
        }
        ksort($bins);
        $n = max(1, count($pairs));
        return ['n' => count($pairs), 'brier' => $brier / $n, 'log_loss' => $loss / $n, 'bins' => array_values(array_map(static fn (array $b): array => [
            'from' => $b['from'], 'count' => $b['count'], 'predicted' => round($b['predicted'] / $b['count'], 4), 'actual' => round($b['actual'] / $b['count'], 4),
        ], $bins))];
    }
}
