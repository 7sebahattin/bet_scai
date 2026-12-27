<?php
declare(strict_types=1);

namespace App\Football;

use DateTimeImmutable;
use DateTimeZone;

/** Ligler ve sezonlar. */
final class DataFiles
{
    /** Kod => [ad, yerel saat dilimi, openfootball dosyası, TheSportsDB numarası] */
    public const LEAGUES = [
        'E0' => ['Premier League', 'Europe/London', 'en.1', 4328],
        'SP1' => ['La Liga', 'Europe/Madrid', 'es.1', 4335],
        'D1' => ['Bundesliga', 'Europe/Berlin', 'de.1', 4331],
        'I1' => ['Serie A', 'Europe/Rome', 'it.1', 4332],
        'F1' => ['Ligue 1', 'Europe/Paris', 'fr.1', 4334],
    ];
    /** Bu sezonla birlikte kaç sezon indirilecek. */
    public const SEASON_COUNT = 4;

    /** Sezonun başladığı yıl; sezonlar temmuzda döner. */
    public static function currentSeason(): int
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Istanbul'));
        return (int) $now->format('Y') - ((int) $now->format('n') < 7 ? 1 : 0);
    }

    /** 2026 => "2026/27" */
    public static function label(int $season): string
    {
        return $season . '/' . substr((string) ($season + 1), 2);
    }

    /**
     * Sezon dosyaları (openfootball): bu sezon önce, sonra geçmiş sezonlar.
     *
     * @return array<string, array{source: string, path: string, title: string, league: string, season: int}>
     */
    public static function seasons(int $current): array
    {
        $files = [];
        for ($season = $current; $season > $current - self::SEASON_COUNT; $season--) {
            foreach (self::LEAGUES as $code => [$name, , $file]) {
                $files["sezon-$code-$season"] = [
                    'source' => 'openfootball', 'path' => '/football.json/master/' . str_replace('/', '-', self::label($season)) . "/$file.json",
                    'title' => $name . ' ' . self::label($season), 'league' => $code, 'season' => $season,
                ];
            }
        }
        return $files;
    }

    /** Tek haftanın maçları (TheSportsDB). @return array{source: string, path: string, title: string, league: string, season: int} */
    public static function round(string $league, int $season, int $round): array
    {
        [$name, , , $id] = self::LEAGUES[$league];
        return [
            'source' => 'thesportsdb', 'path' => "/eventsround.php?id=$id&r=$round&s=$season-" . ($season + 1),
            'title' => $name . ' ' . self::label($season) . ", $round. hafta", 'league' => $league, 'season' => $season,
        ];
    }
}
