<?php
declare(strict_types=1);

namespace App\Analytics;

/** Aynı maçlarda ölçülen iki yöntemin farkı şans mı, gerçek mi? */
final class Paired
{
    /** @param list<float> $differences @return array{mean: float, error: float, p: float}|null error: %95 aralığın yarısı, p: farkın şansla çıkma olasılığı (iki yönlü) */
    public static function test(array $differences): ?array
    {
        $n = count($differences);
        if ($n < 2) {
            return null;
        }
        $mean = array_sum($differences) / $n;
        $deviation = sqrt(array_sum(array_map(static fn (float $d): float => ($d - $mean) ** 2, $differences)) / ($n - 1) / $n);
        return ['mean' => $mean, 'error' => 1.96 * $deviation, 'p' => $deviation < 1e-15 ? (abs($mean) < 1e-15 ? 1.0 : 0.0) : self::tail(abs($mean) / $deviation)];
    }

    /** Standart normalde |z| veya daha uçta olma olasılığı (Abramowitz-Stegun 26.2.17). */
    private static function tail(float $z): float
    {
        $t = 1 / (1 + 0.2316419 * $z);
        return min(1.0, 2 * exp(-$z * $z / 2) / sqrt(2 * M_PI) * $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429)))));
    }
}
