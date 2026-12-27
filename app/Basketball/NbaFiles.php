<?php
declare(strict_types=1);

namespace App\Basketball;

use App\Football\DataFiles;
use DateTimeImmutable;
use DateTimeZone;

/** NBA maçları balldontlie'dan 10 günlük parçalarla indirilir; bir parça genellikle tek isteğe sığar. */
final class NbaFiles
{
    public const SOURCE = 'balldontlie';
    private const DAYS = 10;

    /** ABD'nin doğusundaki bugün; NBA maç günleri bu takvime göredir. */
    public static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->format('Y-m-d');
    }

    /** @return array<string, array{source: string, path: string, title: string, league: string, season: int, from: string, to: string}> */
    public static function season(int $season): array
    {
        $files = [];
        $end = new DateTimeImmutable(($season + 1) . '-06-30');
        for ($from = new DateTimeImmutable("$season-10-15"); $from <= $end; $from = $from->modify('+' . self::DAYS . ' days')) {
            $to = min($from->modify('+' . (self::DAYS - 1) . ' days'), $end);
            $files['nba-' . $from->format('Y-m-d')] = [
                'source' => self::SOURCE, 'path' => '/v1/games?per_page=100&start_date=' . $from->format('Y-m-d') . '&end_date=' . $to->format('Y-m-d'),
                'title' => 'NBA ' . DataFiles::label($season) . ', ' . $from->format('d.m') . ' - ' . $to->format('d.m'),
                'league' => 'NBA', 'season' => $season, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'),
            ];
        }
        return $files;
    }
}
