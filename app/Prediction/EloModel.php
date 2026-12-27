<?php
declare(strict_types=1);

namespace App\Prediction;

/** Elo güç puanı. Puan farkı, geçmiş maçlardan bulunan sabitlerle 1/X/2 olasılığına çevrilir. */
final class EloModel
{
    private const AVERAGE = 1500.0;

    /** @var array<int, float> */
    private array $ratings = [];

    /**
     * @param list<array{day: int, season: int, home: int, away: int, h: int, a: int}> $matches Eskiden yeniye
     * @param array<string, float> $p
     */
    public function __construct(array $matches, private readonly array $p)
    {
        $first = $matches[0]['season'] ?? 0;
        foreach ($matches as $m) {
            // İlk sezonda herkes ortalamadan başlar, sonradan çıkan takım daha aşağıdan.
            $start = $m['season'] === $first ? self::AVERAGE : self::AVERAGE - $p['elo_new'];
            $home = $this->ratings[$m['home']] ?? $start;
            $away = $this->ratings[$m['away']] ?? $start;
            $expected = 1 / (1 + 10 ** (($away - $home - $p['elo_home']) / 400));
            $actual = (($m['h'] <=> $m['a']) + 1) / 2;
            $change = $p['elo_k'] * sqrt(max(1, abs($m['h'] - $m['a']))) * ($actual - $expected);
            $this->ratings[$m['home']] = $home + $change;
            $this->ratings[$m['away']] = $away - $change;
        }
    }

    public function rating(int $team): float
    {
        return $this->ratings[$team] ?? self::AVERAGE - ($this->ratings === [] ? 0.0 : $this->p['elo_new']);
    }

    /** @return array{float, float, float} Ev sahibi, beraberlik, deplasman */
    public function outcomes(int $home, int $away): array
    {
        $x = $this->p['elo_slope'] * ($this->rating($home) - $this->rating($away)) / 400;
        $win = 1 / (1 + exp(-$x - $this->p['elo_win']));
        $notLose = 1 / (1 + exp(-$x - $this->p['elo_draw']));
        return [$win, $notLose - $win, 1 - $notLose];
    }
}
