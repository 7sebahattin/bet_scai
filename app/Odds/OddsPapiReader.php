<?php
declare(strict_types=1);

namespace App\Odds;

use App\Football\FormatError;

/** OddsPapi yanıtlarını okur. Beklenmeyen yapı FormatError verir, eksik oran sessizce atlanır. */
final class OddsPapiReader
{
    /** Eksik ya da yanlış satırdan gelen oran takımları bu marj aralığının dışında kalır. */
    private const MARGIN = [-0.03, 0.25];
    /** Maça bu kadar dakikadan fazla kala kapanan marketin son oranı kapanış sayılmaz. */
    private const CLOSED_MINUTES = 30;

    /** @return array{limit: int, used: int, bookmakers: list<string>} */
    public static function account(string $content): array
    {
        $data = self::decode($content);
        $active = array_values(array_filter((array) ($data['subscriptions'] ?? []), static fn (mixed $s): bool => is_array($s) && ($s['is_active'] ?? false) === true && is_int($s['request_limit'] ?? null)));
        $plan = array_find($active, static fn (array $s): bool => ($s['subscription_id'] ?? '') === ($data['current_subscription_id'] ?? null)) ?? $active[0] ?? throw new FormatError('OddsPapi hesabında etkin plan bulunamadı.');
        return ['limit' => $plan['request_limit'], 'used' => (int) ($plan['request_count'] ?? 0), 'bookmakers' => array_map(strval(...), array_keys((array) ($plan['bookmakers'] ?? [])))];
    }

    /**
     * Maç sonu toplam golün 2.5 çizgisi. Liste onlarca bin market içerir; aranan görülür görülmez indirme durur, bu yüzden yarım metinde de arar.
     *
     * @return array{int, int}|null Üst ve alt seçeneklerinin numaraları
     */
    public static function total(string $content): ?array
    {
        preg_match_all('/\{[^{}\[\]]*"outcomes"\s*:\s*\[[^\[\]]*\][^{}\[\]]*\}/', $content, $found);
        foreach ($found[0] as $text) {
            $m = json_decode($text, true);
            if (($m['sportId'] ?? 0) === 10 && ($m['marketName'] ?? '') === 'Over Under Full Time' && (float) ($m['handicap'] ?? 0) === 2.5 && ($m['period'] ?? '') === 'fulltime' && ($m['playerProp'] ?? false) === false) {
                $ids = array_column($m['outcomes'], 'outcomeId', 'outcomeName');
                if (is_int($ids['Over'] ?? null) && is_int($ids['Under'] ?? null)) {
                    return [$ids['Over'], $ids['Under']];
                }
            }
        }
        return null;
    }

    /** @return list<array{id: string, home: list<string>, away: list<string>, start: int}> İptal edilmeyen maçlar */
    public static function fixtures(string $content): array
    {
        $fixtures = [];
        foreach (self::decode($content) as $f) {
            if (!is_array($f) || !self::isId($f['fixtureId'] ?? null) || ($start = self::time($f['startTime'] ?? null)) === null) {
                throw new FormatError('OddsPapi maç listesi beklenen yapıda değil.');
            }
            $names = static fn (int $side): array => array_values(array_unique(array_filter([$f["participant{$side}Name"] ?? null, $f["participant{$side}ShortName"] ?? null], static fn (mixed $n): bool => is_string($n) && $n !== '')));
            if (!in_array($f['statusId'] ?? null, [3, 4], true) && $names(1) !== [] && $names(2) !== []) {
                $fixtures[] = ['id' => $f['fixtureId'], 'home' => $names(1), 'away' => $names(2), 'start' => $start];
            }
        }
        return $fixtures;
    }

    /**
     * Bir şirketin yaklaşan maçlardaki oranları.
     *
     * @param array<string, array{market: string, line: float, outcomes: array<string, int>}> $markets
     * @return array<string, list<array{market: string, line: float, odds: array<string, float>}>> Kaynaktaki maç numarası => oran takımları
     */
    public static function odds(string $content, array $markets): array
    {
        $result = [];
        foreach (self::decode($content) as $f) {
            if (!is_array($f) || !self::isId($f['fixtureId'] ?? null)) {
                throw new FormatError('OddsPapi oranları beklenen yapıda değil.');
            }
            $start = self::time($f['startTime'] ?? null);
            $book = array_first((array) ($f['bookmakerOdds'] ?? []));
            if ($start === null || $start <= time() || !is_array($book) || ($book['bookmakerIsActive'] ?? false) !== true || ($book['suspended'] ?? true) !== false) {
                continue;
            }
            foreach ($markets as $m) {
                $odds = [];
                foreach ($m['outcomes'] as $side => $id) {
                    $market = self::market($book, $id);
                    $price = $market['outcomes'][$id]['players'][0] ?? null;
                    if (($market['marketActive'] ?? false) === true && ($price['active'] ?? false) === true && self::isPrice($price['price'] ?? null)) {
                        $odds[$side] = (float) $price['price'];
                    }
                }
                if (self::complete($odds, $m['outcomes'])) {
                    $result[$f['fixtureId']][] = ['market' => $m['market'], 'line' => $m['line'], 'odds' => $odds];
                }
            }
        }
        return $result;
    }

    /**
     * Biten maçın oran geçmişinden üç an: açılış, maçtan 24 saat önce ve kapanış. Bir andaki oranlar, bütün seçenekler o an açıksa alınır.
     *
     * @param array<string, array{market: string, line: float, outcomes: array<string, int>}> $markets
     * @return array<string, list<array{market: string, line: float, first: ?array<string, float>, first_at: ?int, day: ?array<string, float>, closing: ?array<string, float>}>> Şirketin kaynaktaki kodu => marketler
     */
    public static function history(string $content, array $markets, int $start): array
    {
        $data = self::decode($content);
        if (!is_array($data['bookmakers'] ?? null)) {
            throw new FormatError('OddsPapi oran geçmişi beklenen yapıda değil.');
        }
        $result = [];
        foreach ($data['bookmakers'] as $slug => $book) {
            foreach ($markets as $m) {
                $series = [];
                foreach ($m['outcomes'] as $side => $id) {
                    foreach ((array) (self::market($book, $id)['outcomes'][$id]['players'][0] ?? []) as $row) {
                        $at = self::time($row['createdAt'] ?? null);
                        if ($at !== null && $at < $start && self::isPrice($row['price'] ?? null)) {
                            $series[$side][] = [$at, (string) $row['createdAt'], (float) $row['price'], ($row['active'] ?? false) === true];
                        }
                    }
                }
                if (count($series) < count($m['outcomes'])) {
                    continue;
                }
                foreach ($series as &$rows) {
                    usort($rows, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
                }
                unset($rows);
                $opened = array_map(static fn (array $rows): ?int => array_find($rows, static fn (array $r): bool => $r[3])[0] ?? null, $series);
                if (in_array(null, $opened, true)) {
                    continue;
                }
                $first = self::at($series, max($opened), $m['outcomes']);
                $market = ['market' => $m['market'], 'line' => $m['line'], 'first' => $first, 'first_at' => $first === null ? null : max($opened),
                    'day' => self::at($series, $start - 86400, $m['outcomes']), 'closing' => self::closing($series, $start, $m['outcomes'])];
                if ($market['first'] !== null || $market['day'] !== null || $market['closing'] !== null) {
                    $result[(string) $slug][] = $market;
                }
            }
        }
        return $result;
    }

    /** Seçeneğin bulunduğu market. @return array<string, mixed> */
    private static function market(mixed $book, int $outcome): array
    {
        return array_find(is_array($book) ? (array) ($book['markets'] ?? []) : [], static fn (mixed $m): bool => isset($m['outcomes'][$outcome])) ?? [];
    }

    /** O anda geçerli olan oranlar. @param array<string, list<array{int, string, float, bool}>> $series @param array<string, int> $outcomes @return array<string, float>|null */
    private static function at(array $series, int $time, array $outcomes): ?array
    {
        $odds = [];
        foreach ($outcomes as $side => $id) {
            $last = array_last(array_filter($series[$side], static fn (array $r): bool => $r[0] <= $time));
            if ($last !== null && $last[3]) {
                $odds[$side] = $last[2];
            }
        }
        return self::complete($odds, $outcomes) ? $odds : null;
    }

    /** Şirketler marketi maça dakikalar kala kapatır; o yüzden son açık oran alınır. @param array<string, list<array{int, string, float, bool}>> $series @param array<string, int> $outcomes @return array<string, float>|null */
    private static function closing(array $series, int $start, array $outcomes): ?array
    {
        $odds = [];
        foreach ($outcomes as $side => $id) {
            $rows = $series[$side];
            $last = array_find_key(array_reverse($rows, true), static fn (array $r): bool => $r[3]);
            $closed = $last === null ? null : ($rows[$last + 1][0] ?? null);
            if ($last !== null && ($closed === null || $closed >= $start - self::CLOSED_MINUTES * 60)) {
                $odds[$side] = $rows[$last][2];
            }
        }
        return self::complete($odds, $outcomes) ? $odds : null;
    }

    /** @param array<string, float> $odds @param array<string, int> $outcomes */
    private static function complete(array $odds, array $outcomes): bool
    {
        $margin = count($odds) === count($outcomes) ? array_sum(array_map(static fn (float $o): float => 1 / $o, $odds)) - 1 : INF;
        return $margin >= self::MARGIN[0] && $margin <= self::MARGIN[1];
    }

    /** @return array<mixed> */
    private static function decode(string $content): array
    {
        $data = json_decode($content, true);
        return is_array($data) ? $data : throw new FormatError('OddsPapi okunamayan bir yanıt verdi.');
    }

    private static function isId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,60}$/D', $id) === 1;
    }

    private static function isPrice(mixed $price): bool
    {
        return (is_float($price) || is_int($price)) && $price > 1 && $price < 10_000;
    }

    private static function time(mixed $text): ?int
    {
        $time = is_string($text) ? strtotime($text) : false;
        return $time === false ? null : $time;
    }
}
