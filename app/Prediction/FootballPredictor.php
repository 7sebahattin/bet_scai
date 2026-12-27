<?php
declare(strict_types=1);

namespace App\Prediction;

/** Bir ligin Poisson, Dixon-Coles ve Elo modellerini kurar, sonuçlarını ağırlıklı ortalamayla birleştirir. */
final class FootballPredictor
{
    public const LINE = 2.5;

    /** 1.0 sürümünün sabitleri; seçimi docs/FUTBOL_MODELI.md içinde. */
    public const DEFAULTS = [
        'half_life' => 420.0, 'shrink' => 8.0, 'new_attack' => 0.8, 'new_defence' => 1.2, 'total_spread' => 0.6,
        'elo_k' => 20.0, 'elo_home' => 60.0, 'elo_new' => 100.0, 'elo_slope' => 2.1, 'elo_win' => -0.33, 'elo_draw' => 0.87,
        'weight_poisson' => 0.0, 'weight_dixon_coles' => 0.5, 'weight_elo' => 0.5,
    ];

    private readonly GoalModel $goals;
    private readonly EloModel $elo;

    /**
     * @param list<array{day: int, season: int, home: int, away: int, h: int, a: int}> $matches Eskiden yeniye, yalnızca tahmin anında bilinen sonuçlar
     * @param int $day Tahmin günü (1970'ten beri gün)
     * @param array<string, float> $params
     */
    public function __construct(array $matches, int $day, int $season, private readonly array $params = self::DEFAULTS)
    {
        $this->goals = new GoalModel($matches, $day, $params, self::previousTeams($matches, $season));
        $this->elo = new EloModel($matches, $params);
    }

    /** @return array<string, mixed> */
    public function predict(int $home, int $away): array
    {
        [$h, $a] = $this->goals->goals($home, $away);
        // Toplam golde takım farkları sonuç tahminindekinden daha az tekrar eder; beklenti lig ortalamasına yaklaştırılır.
        $scale = ($this->goals->average() / ($h + $a)) ** (1 - $this->params['total_spread']);
        $rho = $this->goals->rho();
        $poisson = new ScoreMatrix($h, $a);
        $dixonColes = new ScoreMatrix($h, $a, $rho);
        $models = [
            'poisson' => ['result' => $poisson->outcomes(), 'over' => (new ScoreMatrix($h * $scale, $a * $scale))->over(self::LINE)],
            'dixon_coles' => ['result' => $dixonColes->outcomes(), 'over' => (new ScoreMatrix($h * $scale, $a * $scale, $rho))->over(self::LINE)],
            'elo' => ['result' => $this->elo->outcomes($home, $away), 'over' => null],
        ];
        return [
            'result' => $this->blend($models, 'result'),
            'over' => $this->blend($models, 'over')[0],
            'models' => $models,
            'goals' => [$h, $a],
            'scores' => $dixonColes->top(3),
            'attack' => [$this->goals->attack($home), $this->goals->attack($away)],
            'defence' => [$this->goals->defence($home), $this->goals->defence($away)],
            'elo' => [$this->elo->rating($home), $this->elo->rating($away)],
        ];
    }

    /**
     * Skor olasılıkları. Birleşik tahminin 1/X/2 ve Alt/Üst olasılıklarına uydurulur; yoksa Elo'nun payı skora yansımazdı.
     *
     * @param array{result: array{float, float, float}, over: float} $prediction predict() sonucu
     */
    public function scores(int $home, int $away, array $prediction): ScoreMatrix
    {
        return (new ScoreMatrix(...$this->goals->goals($home, $away), rho: $this->goals->rho()))->fitted($prediction['result'], $prediction['over'], self::LINE);
    }

    /** Elo toplam gol tahmini vermez; o markette ağırlığı diğer modellere dağılır. @param array<string, array<string, mixed>> $models @return list<float> */
    private function blend(array $models, string $key): array
    {
        $sum = [];
        $total = 0.0;
        foreach ($models as $name => $model) {
            if ($model[$key] !== null) {
                $total += $weight = $this->params['weight_' . $name];
                foreach ((array) $model[$key] as $i => $value) {
                    $sum[$i] = ($sum[$i] ?? 0.0) + $weight * $value;
                }
            }
        }
        return array_map(static fn (float $v): float => $v / $total, $sum);
    }

    /** Geçen sezon ligde olan takımlar. @param list<array<string, int>> $matches @return array<int, true> */
    private static function previousTeams(array $matches, int $season): array
    {
        $teams = [];
        foreach ($matches as $m) {
            if ($m['season'] === $season - 1) {
                $teams[$m['home']] = $teams[$m['away']] = true;
            }
        }
        return $teams;
    }
}
