<?php
declare(strict_types=1);

namespace App\Football;

use DateTimeImmutable;
use DateTimeZone;

/** Kaynakların JSON biçimlerini MatchData listesine çevirir. */
final class SourceReader
{
    /** @return list<MatchData> */
    public static function openfootball(string $content, string $league): array
    {
        $zone = new DateTimeZone(DataFiles::LEAGUES[$league][1]);
        $matches = [];
        foreach (self::decode($content, 'matches') as $m) {
            $date = (string) ($m['date'] ?? '');
            if (!preg_match('/^\d{4}-\d\d-\d\d$/', $date) || !preg_match('/(\d+)$/', (string) ($m['round'] ?? ''), $round) || !isset($m['team1'], $m['team2'])) {
                continue;
            }
            $time = (string) ($m['time'] ?? '');
            // Golsüz biten maçlarda skor doğrudan [0, 0] olarak yazılıyor.
            $score = $m['score'] ?? [];
            $score = is_array($score) && array_is_list($score) ? $score : ($score['ft'] ?? []);
            [$home, $away] = count($score) === 2 && is_int($score[0]) && is_int($score[1]) ? $score : [null, null];
            $kickoff = preg_match('/^\d\d:\d\d$/', $time) ? (new DateTimeImmutable("$date $time", $zone))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null;
            $matches[] = new MatchData((int) $round[1], (string) $m['team1'], (string) $m['team2'], $date, $kickoff, $home !== null, $home, $away);
        }
        return $matches;
    }

    /** @return list<MatchData> */
    public static function theSportsDb(string $content, string $league, int $season): array
    {
        $zone = new DateTimeZone(DataFiles::LEAGUES[$league][1]);
        $matches = [];
        foreach (self::decode($content, 'events') as $e) {
            $time = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', substr((string) ($e['strTimestamp'] ?? ''), 0, 19), new DateTimeZone('UTC'));
            if ($time === false || !isset($e['strHomeTeam'], $e['strAwayTeam'], $e['intRound'])
                || (string) ($e['idLeague'] ?? '') !== (string) DataFiles::LEAGUES[$league][3] || ($e['strSeason'] ?? '') !== $season . '-' . ($season + 1)) {
                continue;
            }
            $finished = in_array($e['strStatus'] ?? '', ['FT', 'Match Finished'], true)
                && ctype_digit((string) ($e['intHomeScore'] ?? '')) && ctype_digit((string) ($e['intAwayScore'] ?? ''));
            $matches[] = new MatchData((int) $e['intRound'], (string) $e['strHomeTeam'], (string) $e['strAwayTeam'], $time->setTimezone($zone)->format('Y-m-d'),
                $time->format('Y-m-d H:i:s'), ($e['strPostponed'] ?? 'no') !== 'yes', $finished ? (int) $e['intHomeScore'] : null, $finished ? (int) $e['intAwayScore'] : null);
        }
        return $matches;
    }

    /** @return list<array<string, mixed>> */
    private static function decode(string $content, string $key): array
    {
        $data = json_decode($content, true);
        if (!is_array($data) || !is_array($data[$key] ?? null)) {
            throw new FormatError('Kaynaktan beklenen maç listesi gelmedi.');
        }
        return array_values(array_filter($data[$key], is_array(...)));
    }
}
