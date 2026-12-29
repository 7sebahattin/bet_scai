<?php
declare(strict_types=1);

namespace App\Analytics;

use App\Prediction\FootballPredictor;

/** Geçmişi gün gün yeniden oynatır: her günün tahmini yalnızca o günden önceki sonuçlarla yapılır. */
final class FootballBacktest
{
    /**
     * @param list<array{day: int, season: int, home: int, away: int, h: int, a: int}> $matches Tek lig, eskiden yeniye
     * @param array<string, float> $params
     * @return list<array{match: array<string, int>, prediction: array<string, mixed>}>
     */
    public static function run(array $matches, int $fromSeason, int $toSeason, array $params = FootballPredictor::DEFAULTS): array
    {
        return self::walk($matches, static fn (array $m): bool => $m['season'] >= $fromSeason && $m['season'] <= $toSeason, $params);
    }

    /**
     * Belirli günlerin sınavı; $toDay dahil değildir. $both ise tahmine karşılıklı gol olasılığı ("both") da eklenir.
     *
     * @param list<array{day: int, season: int, home: int, away: int, h: int, a: int}> $matches
     * @param array<string, float> $params
     * @return list<array{match: array<string, int>, prediction: array<string, mixed>}>
     */
    public static function days(array $matches, int $fromDay, int $toDay, array $params, bool $both = false): array
    {
        return self::walk($matches, static fn (array $m): bool => $m['day'] >= $fromDay && $m['day'] < $toDay, $params, $both);
    }

    /** @param list<array<string, int>> $matches @param callable(array<string, int>): bool $wanted @param array<string, float> $params @return list<array{match: array<string, int>, prediction: array<string, mixed>}> */
    private static function walk(array $matches, callable $wanted, array $params, bool $both = false): array
    {
        $results = [];
        $predictor = null;
        $day = null;
        foreach ($matches as $i => $m) {
            if (!$wanted($m)) {
                continue;
            }
            if ($m['day'] !== $day) {
                $day = $m['day'];
                $known = array_slice($matches, 0, $i);
                while ($known !== [] && end($known)['day'] >= $day) {
                    array_pop($known);
                }
                $predictor = new FootballPredictor($known, $day, $m['season'], $params);
            }
            $prediction = $predictor->predict($m['home'], $m['away']);
            $results[] = ['match' => $m, 'prediction' => $both ? $prediction + ['both' => $predictor->scores($m['home'], $m['away'], $prediction)->bothScore()] : $prediction];
        }
        return $results;
    }

    /**
     * @param list<array{0: list<float>, 1: int}> $rows [seçenek olasılıkları, gerçekleşen seçenek]
     * @return array{count: int, brier: float, log_loss: float, calibration: list<array{from: float, count: int, predicted: float, actual: float}>}
     */
    public static function score(array $rows): array
    {
        $brier = $logLoss = 0.0;
        $bins = [];
        foreach ($rows as [$probabilities, $actual]) {
            $logLoss -= log(max(1e-12, $probabilities[$actual]));
            foreach ($probabilities as $i => $p) {
                $hit = (int) ($i === $actual);
                $brier += ($p - $hit) ** 2;
                $bin = min(9, (int) ($p * 10));
                $bins[$bin] ??= [0, 0.0, 0];
                $bins[$bin][0]++;
                $bins[$bin][1] += $p;
                $bins[$bin][2] += $hit;
            }
        }
        ksort($bins);
        $n = max(1, count($rows));
        return [
            'count' => count($rows), 'brier' => $brier / $n, 'log_loss' => $logLoss / $n,
            'calibration' => array_map(static fn (int $bin, array $b): array => ['from' => $bin / 10, 'count' => $b[0], 'predicted' => round($b[1] / $b[0], 4), 'actual' => round($b[2] / $b[0], 4)], array_keys($bins), $bins),
        ];
    }
}
