<?php
declare(strict_types=1);

namespace App\Odds;

use App\Football\FormatError;

/**
 * The Odds API yanıtından her maç için üç oran takımı çıkarır: Pinnacle, 1xBet ve piyasa ortalaması.
 * Öteki şirketler tek tek saklanmaz; bu oranlar karşılaştırma içindir. Borsaların oranı komisyonsuz olduğu için alınmaz.
 */
final class OddsReader
{
    private const EXCHANGES = ['betfair_ex_eu', 'betfair_ex_uk', 'betfair_ex_au', 'matchbook', 'smarkets'];
    private const KEPT = ['pinnacle', 'onexbet'];
    private const MIN_BOOKMAKERS = 3;
    private const FOOTBALL_LINE = 2.5;

    /** @return list<array{home: string, away: string, start: int, quotes: list<array{bookmaker: string, market: string, line: float, odds: array<string, float>}>}> */
    public static function events(string $content, bool $football): array
    {
        $data = json_decode($content, true);
        if (!is_array($data) || !array_is_list($data)) {
            throw new FormatError('Oran kaynağının yanıtı beklenen biçimde değil.');
        }
        $events = [];
        foreach ($data as $event) {
            $start = strtotime((string) ($event['commence_time'] ?? ''));
            if (!is_string($event['home_team'] ?? null) || !is_string($event['away_team'] ?? null) || $start === false || !is_array($event['bookmakers'] ?? null)) {
                throw new FormatError('Oran kaynağının yanıtı beklenen biçimde değil.');
            }
            $all = [];
            foreach ($event['bookmakers'] as $bookmaker) {
                foreach (in_array($bookmaker['key'] ?? '', self::EXCHANGES, true) ? [] : $bookmaker['markets'] ?? [] as $market) {
                    $quote = self::quote($market, $event['home_team'], $event['away_team'], $football);
                    if ($quote !== null) {
                        $all[$quote['market'] . ($market['key'] === 'h2h' ? '' : ':cizgi')][$bookmaker['key']] = $quote;
                    }
                }
            }
            $quotes = [];
            foreach ($all as $offers) {
                foreach (self::KEPT as $code) {
                    if (isset($offers[$code])) {
                        $quotes[] = ['bookmaker' => $code] + $offers[$code];
                    }
                }
                $average = self::average($offers);
                if ($average !== null) {
                    $quotes[] = ['bookmaker' => 'AVG'] + $average;
                }
            }
            $events[] = ['home' => $event['home_team'], 'away' => $event['away_team'], 'start' => $start, 'quotes' => $quotes];
        }
        return $events;
    }

    /** @param array<string, mixed> $market @return array{market: string, line: float, odds: array<string, float>}|null */
    private static function quote(array $market, string $home, string $away, bool $football): ?array
    {
        [$code, $names] = match ($market['key'] ?? '') {
            'h2h' => $football ? ['1X2', [$home => 'HOME', 'Draw' => 'DRAW', $away => 'AWAY']] : ['HANDICAP', [$home => 'HOME', $away => 'AWAY']],
            'spreads' => ['HANDICAP', [$home => 'HOME', $away => 'AWAY']],
            'totals' => ['TOTAL', ['Over' => 'OVER', 'Under' => 'UNDER']],
            default => [null, []],
        };
        if ($code === null) {
            return null;
        }
        $odds = $lines = [];
        foreach ($market['outcomes'] ?? [] as $outcome) {
            $side = $names[$outcome['name'] ?? ''] ?? null;
            $price = $outcome['price'] ?? null;
            if ($side === null || isset($odds[$side]) || !is_numeric($price) || $price <= 1 || $price > 1000) {
                return null;
            }
            $odds[$side] = (float) $price;
            $lines[$side] = (float) ($outcome['point'] ?? 0);
        }
        if (count($odds) !== count($names)) {
            return null;
        }
        $line = $lines[array_values($names)[0]];
        $consistent = $market['key'] === 'h2h' || ($code === 'TOTAL' ? $lines['UNDER'] === $line : $lines['AWAY'] === -$line);
        // Çeyrek çizgi (2,25 gibi) ve futbolda 2,5 dışındaki çizgi modelde yok.
        if (!$consistent || floor($line * 2) !== $line * 2 || ($code === 'TOTAL' && $football && $line !== self::FOOTBALL_LINE)) {
            return null;
        }
        return ['market' => $code, 'line' => $line, 'odds' => $odds];
    }

    /** En çok şirketin verdiği çizgide oranların ortalaması. @param array<string, array{market: string, line: float, odds: array<string, float>}> $offers */
    private static function average(array $offers): ?array
    {
        $groups = [];
        foreach ($offers as $offer) {
            $groups[(string) $offer['line']][] = $offer;
        }
        usort($groups, static fn (array $a, array $b): int => count($b) <=> count($a) ?: abs($a[0]['line']) <=> abs($b[0]['line']));
        $same = $groups[0];
        if (count($same) < self::MIN_BOOKMAKERS) {
            return null;
        }
        $odds = [];
        foreach (array_keys($same[0]['odds']) as $side) {
            $odds[$side] = round(array_sum(array_map(static fn (array $o): float => $o['odds'][$side], $same)) / count($same), 3);
        }
        return ['odds' => $odds] + $same[0];
    }
}
