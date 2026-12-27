<?php
declare(strict_types=1);

namespace App\Prediction;

/** İki takımın gol beklentisinden skor olasılıkları. $rho = 0 ise düz Poisson, değilse Dixon-Coles düzeltmesi. */
final class ScoreMatrix
{
    private const MAX_GOALS = 12;

    /** @var list<list<float>> [ev golü][deplasman golü] */
    private array $cells = [];

    public function __construct(float $home, float $away, float $rho = 0.0)
    {
        $h = self::poisson($home);
        $a = self::poisson($away);
        $total = 0.0;
        for ($i = 0; $i <= self::MAX_GOALS; $i++) {
            for ($j = 0; $j <= self::MAX_GOALS; $j++) {
                $total += $this->cells[$i][$j] = $h[$i] * $a[$j] * self::correction($i, $j, $home, $away, $rho);
            }
        }
        foreach ($this->cells as &$row) {
            foreach ($row as &$cell) {
                $cell /= $total;
            }
        }
    }

    /** Dixon-Coles (1997) düşük skor düzeltmesi. */
    public static function correction(int $h, int $a, float $home, float $away, float $rho): float
    {
        return match (true) {
            $h === 0 && $a === 0 => max(1e-6, 1 - $home * $away * $rho),
            $h === 0 && $a === 1 => max(1e-6, 1 + $home * $rho),
            $h === 1 && $a === 0 => max(1e-6, 1 + $away * $rho),
            $h === 1 && $a === 1 => max(1e-6, 1 - $rho),
            default => 1.0,
        };
    }

    /** @return array{float, float, float} Ev sahibi, beraberlik, deplasman */
    public function outcomes(): array
    {
        $p = [0.0, 0.0, 0.0];
        foreach ($this->cells as $h => $row) {
            foreach ($row as $a => $value) {
                $p[1 - ($h <=> $a)] += $value;
            }
        }
        return $p;
    }

    /** Toplam gol çizginin üstünde kalır mı? Çizgi buçuklu olmalı (2.5 gibi). */
    public function over(float $line): float
    {
        $p = 0.0;
        foreach ($this->cells as $h => $row) {
            foreach ($row as $a => $value) {
                $p += $h + $a > $line ? $value : 0.0;
            }
        }
        return $p;
    }

    /** @return array<string, float> En olası skorlar: "1-0" => olasılık */
    public function top(int $count): array
    {
        $scores = [];
        foreach ($this->cells as $h => $row) {
            foreach ($row as $a => $value) {
                $scores["$h-$a"] = $value;
            }
        }
        arsort($scores);
        return array_slice($scores, 0, $count);
    }

    /** @return list<float> */
    private static function poisson(float $mean): array
    {
        $p = [exp(-$mean)];
        for ($k = 1; $k <= self::MAX_GOALS; $k++) {
            $p[$k] = $p[$k - 1] * $mean / $k;
        }
        return $p;
    }
}
