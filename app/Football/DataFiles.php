<?php
declare(strict_types=1);

namespace App\Football;

use DateTimeImmutable;
use DateTimeZone;

/** İndirilecek dosyaların listesi. Lig kodları football-data.co.uk ile aynıdır. */
final class DataFiles
{
    /** Kod => [ad, yerel saat dilimi, openfootball yolu; %s sezon] */
    public const LEAGUES = [
        'T1' => ['Süper Lig', 'Europe/Istanbul', '/europe/master/turkey/%s_tr1.txt'],
        'E0' => ['Premier League', 'Europe/London', '/football.json/master/%s/en.1.json'],
        'SP1' => ['La Liga', 'Europe/Madrid', '/football.json/master/%s/es.1.json'],
        'D1' => ['Bundesliga', 'Europe/Berlin', '/football.json/master/%s/de.1.json'],
        'I1' => ['Serie A', 'Europe/Rome', '/football.json/master/%s/it.1.json'],
        'F1' => ['Ligue 1', 'Europe/Paris', '/football.json/master/%s/fr.1.json'],
    ];
    /** Bu sezonla birlikte kaç sezon indirilecek. */
    public const SEASON_COUNT = 4;

    /** Sezonun başladığı yıl; sezonlar temmuzda döner. */
    public static function seasonOf(DateTimeImmutable $date): int
    {
        return (int) $date->format('Y') - ((int) $date->format('n') < 7 ? 1 : 0);
    }

    public static function currentSeason(): int
    {
        return self::seasonOf(new DateTimeImmutable('now', new DateTimeZone('Europe/Istanbul')));
    }

    public static function label(int $season): string
    {
        return $season . '/' . substr((string) ($season + 1), 2);
    }

    public static function resultsKey(string $league, int $season): string
    {
        return "sonuc-$league-" . self::short($season);
    }

    /** 2026 => "2627" */
    private static function short(int $season): string
    {
        return sprintf('%02d%02d', $season % 100, ($season + 1) % 100);
    }

    /**
     * Sıra önemlidir: önce sonuçlar, en son sezon programı.
     *
     * @return array<string, array{source: string, path: string, title: string, season: int, league: ?string, history: bool}>
     */
    public static function all(?int $current = null): array
    {
        $current ??= self::currentSeason();
        $files = [];
        for ($season = $current - self::SEASON_COUNT + 1; $season <= $current; $season++) {
            foreach (self::LEAGUES as $code => [$name]) {
                $short = self::short($season);
                $files[self::resultsKey($code, $season)] = [
                    'source' => 'football_data_uk', 'path' => "/mmz4281/$short/$code.csv", 'league' => $code, 'season' => $season,
                    'title' => "$name " . self::label($season) . ' sonuçları', 'history' => $season < $current,
                ];
            }
        }
        $files['yaklasan'] = [
            'source' => 'football_data_uk', 'path' => '/fixtures.csv', 'league' => null, 'season' => $current,
            'title' => 'Yaklaşan maçlar ve oranlar', 'history' => false,
        ];
        foreach (self::LEAGUES as $code => [$name, , $path]) {
            $files["program-$code"] = [
                'source' => 'openfootball', 'path' => sprintf($path, $current . '-' . substr((string) ($current + 1), 2)),
                'league' => $code, 'season' => $current, 'title' => "$name sezon programı", 'history' => false,
            ];
        }
        return $files;
    }
}
