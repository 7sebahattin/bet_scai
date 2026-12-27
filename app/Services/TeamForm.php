<?php
declare(strict_types=1);

namespace App\Services;

/** Maç öncesi form özeti. Tahminle birlikte saklanır, sonradan değişmez. */
final class TeamForm
{
    /**
     * @param list<array{day: int, season: int, home: int, away: int, h: int, a: int}> $matches Eskiden yeniye
     * @return array{known: int, rest_days: ?int, last5: ?array<string, float|int>, last10: ?array<string, float|int>, venue: ?array<string, float|int>}
     */
    public static function of(array $matches, int $team, bool $atHome, int $day): array
    {
        $all = $venue = [];
        for ($i = count($matches) - 1; $i >= 0; $i--) {
            $m = $matches[$i];
            if ($m['home'] === $team || $m['away'] === $team) {
                $isHome = $m['home'] === $team;
                $game = [$isHome ? $m['h'] : $m['a'], $isHome ? $m['a'] : $m['h'], $m['day']];
                $all[] = $game;
                if ($isHome === $atHome) {
                    $venue[] = $game;
                }
            }
        }
        return [
            'known' => count($all), 'rest_days' => $all === [] ? null : $day - $all[0][2],
            'last5' => self::summary(array_slice($all, 0, 5)), 'last10' => self::summary(array_slice($all, 0, 10)), 'venue' => self::summary(array_slice($venue, 0, 10)),
        ];
    }

    /** @param list<array<string, int>> $matches @return array{played: int, home: int, draw: int, away: int} İlk takım açısından aralarındaki maçlar */
    public static function meetings(array $matches, int $home, int $away): array
    {
        $count = ['played' => 0, 'home' => 0, 'draw' => 0, 'away' => 0];
        foreach ($matches as $m) {
            if (($m['home'] === $home && $m['away'] === $away) || ($m['home'] === $away && $m['away'] === $home)) {
                $sign = ($m['h'] <=> $m['a']) * ($m['home'] === $home ? 1 : -1);
                $count['played']++;
                $count[[1 => 'home', 0 => 'draw', -1 => 'away'][$sign]]++;
            }
        }
        return $count;
    }

    /** @param list<array{int, int, int}> $games @return array<string, float|int>|null */
    private static function summary(array $games): ?array
    {
        if ($games === []) {
            return null;
        }
        $n = count($games);
        return [
            'played' => $n,
            'points' => round(array_sum(array_map(static fn (array $g): int => [-1 => 0, 0 => 1, 1 => 3][$g[0] <=> $g[1]], $games)) / $n, 2),
            'scored' => round(array_sum(array_column($games, 0)) / $n, 2),
            'conceded' => round(array_sum(array_column($games, 1)) / $n, 2),
        ];
    }
}
