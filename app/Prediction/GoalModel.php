<?php
declare(strict_types=1);

namespace App\Prediction;

/**
 * Hücum ve savunma güçleri. Gol beklentisi = lig ortalaması x hücum x rakip savunma; 1 lig ortalamasıdır.
 * Eski maçların ağırlığı zamanla azalır. Az maçı olan takımın gücü ortalamaya (yeni çıkan takımda çıkanların ortalamasına) çekilir.
 */
final class GoalModel
{
    /** @var array<int, float> */
    private array $attack = [];
    /** @var array<int, float> Yüksek değer = daha çok gol yer */
    private array $defence = [];
    private float $homeBase = 1.0;
    private float $awayBase = 1.0;
    private float $rho = 0.0;

    /**
     * @param list<array{day: int, season: int, home: int, away: int, h: int, a: int}> $matches Yalnızca tahmin anında bilinen sonuçlar
     * @param array<string, float> $p
     * @param array<int, true> $previous Geçen sezon ligde olan takımlar; boşsa bilinmiyor
     */
    public function __construct(array $matches, int $day, private readonly array $p, private readonly array $previous)
    {
        $rows = [];
        foreach ($matches as $m) {
            $weight = 0.5 ** (($day - $m['day']) / $p['half_life']);
            if ($weight > 0.01) {
                $rows[] = [$m['home'], $m['away'], $m['h'], $m['a'], $weight];
                $this->attack[$m['home']] = $this->attack[$m['away']] = $this->defence[$m['home']] = $this->defence[$m['away']] = 1.0;
            }
        }
        $this->fit($rows);
        $this->fitRho($rows);
    }

    /** @return array{float, float} Ev sahibi ve deplasman gol beklentisi */
    public function goals(int $home, int $away): array
    {
        return [
            $this->homeBase * $this->attack($home) * $this->defence($away),
            $this->awayBase * $this->attack($away) * $this->defence($home),
        ];
    }

    /** Ligde maç başına ortalama gol */
    public function average(): float
    {
        return $this->homeBase + $this->awayBase;
    }

    public function rho(): float
    {
        return $this->rho;
    }

    public function attack(int $team): float
    {
        return $this->attack[$team] ?? $this->prior($team, 'new_attack');
    }

    public function defence(int $team): float
    {
        return $this->defence[$team] ?? $this->prior($team, 'new_defence');
    }

    private function prior(int $team, string $key): float
    {
        return $this->previous !== [] && !isset($this->previous[$team]) ? $this->p[$key] : 1.0;
    }

    /** @param list<array{int, int, int, int, float}> $rows */
    private function fit(array $rows): void
    {
        $scored = $conceded = array_fill_keys(array_keys($this->attack), 0.0);
        $homeGoals = $awayGoals = 0.0;
        foreach ($rows as [$home, $away, $h, $a, $w]) {
            $scored[$home] += $w * $h;
            $conceded[$home] += $w * $a;
            $scored[$away] += $w * $a;
            $conceded[$away] += $w * $h;
            $homeGoals += $w * $h;
            $awayGoals += $w * $a;
        }
        $k = $this->p['shrink'];
        for ($step = 0; $step < 60 && $rows !== []; $step++) {
            $homeExpected = $awayExpected = 0.0;
            foreach ($rows as [$home, $away, , , $w]) {
                $homeExpected += $w * $this->attack[$home] * $this->defence[$away];
                $awayExpected += $w * $this->attack[$away] * $this->defence[$home];
            }
            $this->homeBase = max(0.1, $homeGoals) / $homeExpected;
            $this->awayBase = max(0.1, $awayGoals) / $awayExpected;
            $change = $this->update($rows, $scored, $k, true) + $this->update($rows, $conceded, $k, false);
            if ($change < 1e-5) {
                break;
            }
        }
    }

    /** @param list<array{int, int, int, int, float}> $rows @param array<int, float> $goals */
    private function update(array $rows, array $goals, float $k, bool $attack): float
    {
        $expected = array_fill_keys(array_keys($goals), 0.0);
        $other = $attack ? $this->defence : $this->attack;
        foreach ($rows as [$home, $away, , , $w]) {
            $expected[$home] += $w * ($attack ? $this->homeBase : $this->awayBase) * $other[$away];
            $expected[$away] += $w * ($attack ? $this->awayBase : $this->homeBase) * $other[$home];
        }
        $change = 0.0;
        foreach ($goals as $team => $sum) {
            $value = ($sum + $k * $this->prior($team, $attack ? 'new_attack' : 'new_defence')) / ($expected[$team] + $k);
            if ($attack) {
                $change += abs($value - $this->attack[$team]);
                $this->attack[$team] = $value;
            } else {
                $change += abs($value - $this->defence[$team]);
                $this->defence[$team] = $value;
            }
        }
        return $change;
    }

    /** Düşük skor düzeltmesini en yüksek olabilirlikle bulur. @param list<array{int, int, int, int, float}> $rows */
    private function fitRho(array $rows): void
    {
        $low = [];
        foreach ($rows as [$home, $away, $h, $a, $w]) {
            if ($h < 2 && $a < 2) {
                $low[] = [$h, $a, ...$this->goals($home, $away), $w];
            }
        }
        $score = static function (float $rho) use ($low): float {
            $sum = 0.0;
            foreach ($low as [$h, $a, $home, $away, $w]) {
                $sum += $w * log(ScoreMatrix::correction($h, $a, $home, $away, $rho));
            }
            return $sum;
        };
        [$left, $right] = [-0.2, 0.2];
        for ($i = 0; $i < 25 && $low !== []; $i++) {
            $third = ($right - $left) / 3;
            if ($score($left + $third) < $score($right - $third)) {
                $left += $third;
            } else {
                $right -= $third;
            }
        }
        $this->rho = $low === [] ? 0.0 : ($left + $right) / 2;
    }
}
