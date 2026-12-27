<?php
declare(strict_types=1);

namespace App\Basketball;

use App\Football\FormatError;
use DateTimeImmutable;
use DateTimeZone;

/** balldontlie /v1/games yanıtını okur. */
final class NbaReader
{
    /** Bugünkü takımların numaraları 1-30'dur; tarihe karışmış takımlar ve karma takımlar alınmaz. */
    private const TEAMS = 30;

    /** @return array{0: list<NbaGame>, 1: ?int} Maçlar ve varsa sonraki sayfanın işareti */
    public static function games(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data) || !is_array($data['data'] ?? null)) {
            throw new FormatError('Kaynağın yanıtı beklenen biçimde değil.');
        }
        $games = [];
        foreach ($data['data'] as $g) {
            [$home, $away] = [$g['home_team'] ?? null, $g['visitor_team'] ?? null];
            if (!is_int($g['id'] ?? null) || preg_match('/^\d{4}-\d{2}-\d{2}/', (string) ($g['date'] ?? ''), $date) !== 1 || !is_int($home['id'] ?? null) || !is_int($away['id'] ?? null)
                || !is_string($home['full_name'] ?? null) || !is_string($away['full_name'] ?? null)) {
                throw new FormatError('Kaynağın yanıtında eksik maç bilgisi var.');
            }
            if (max($home['id'], $away['id']) > self::TEAMS || $home['id'] === $away['id']) {
                continue;
            }
            $scores = [(int) ($g['home_team_score'] ?? 0), (int) ($g['visitor_team_score'] ?? 0)];
            $status = self::status($g);
            if ($status === 'finished' && ($scores[0] === $scores[1] || min($scores) < 40)) {
                $status = 'scheduled'; // Sonuç henüz tam işlenmemiş.
            }
            $finished = $status === 'finished';
            $games[] = new NbaGame(
                $g['id'], $date[0], self::kickoff($g['datetime'] ?? null), self::team($home), self::team($away), $status, ($g['postseason'] ?? false) === true,
                $finished ? $scores[0] : null, $finished ? $scores[1] : null, $finished ? self::regular($g, 'home') : null, $finished ? self::regular($g, 'visitor') : null,
            );
        }
        $next = $data['meta']['next_cursor'] ?? null;
        return [$games, is_int($next) ? $next : null];
    }

    /** @param array<string, mixed> $g */
    private static function status(array $g): string
    {
        $state = $g['status_state'] ?? null;
        return match (true) {
            ($g['postponed'] ?? false) === true, in_array($state, ['postponed', 'canceled', 'abandoned'], true) => 'postponed',
            $state === 'final', !is_string($state) && ($g['status'] ?? '') === 'Final' => 'finished',
            default => 'scheduled',
        };
    }

    private static function kickoff(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value) !== 1) {
            return null;
        }
        return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** @param array<string, mixed> $team @return array{id: int, name: string, conference: string} */
    private static function team(array $team): array
    {
        return ['id' => $team['id'], 'name' => $team['full_name'], 'conference' => trim((string) ($team['conference'] ?? ''))];
    }

    /** @param array<string, mixed> $g */
    private static function regular(array $g, string $side): ?int
    {
        $quarters = array_map(static fn (int $n): mixed => $g["{$side}_q$n"] ?? null, [1, 2, 3, 4]);
        return count(array_filter($quarters, is_int(...))) === 4 ? array_sum($quarters) : null;
    }
}
