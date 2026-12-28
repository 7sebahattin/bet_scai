<?php
declare(strict_types=1);

namespace App\Odds;

use App\Core\Database;
use App\Football\FormatError;
use DateTimeImmutable;
use DateTimeZone;

/**
 * iddaa.com bülteni. Sayfanın kendisinin okuduğu açık veriden, yalnızca yakında maç varken alınır; giriş yapılmaz, engel aşılmaz.
 * Site isteği reddederse 24 saat bir daha sorulmaz.
 */
final class IddaaBulletin
{
    public const SOURCE = 'iddaa';
    public const KEY = 'iddaa-bulteni';
    public const COMPETITIONS = '/sportsbook/competitions';
    /** Spor => bülten adresi */
    public const EVENTS = ['football' => '/sportsbook/events?st=1&type=0&version=0', 'basketball' => '/sportsbook/events?st=2&type=0&version=0'];
    /** Lig => [bültendeki numarası, bültendeki adı] */
    private const LEAGUES = [
        'E0' => [null, 'İngiltere Premier Lig'], 'SP1' => [129, 'İspanya La Liga'], 'D1' => [45, 'Almanya Bundesliga'],
        'I1' => [143, 'İtalya Serie A'], 'F1' => [381, 'Fransa Ligue 1'], 'NBA' => [138, 'ABD Amerika Basketbol Ligi'],
    ];
    /** Türkiye saatiyle günün okuma saatleri. Hiç okunmadıysa saat beklenmez. */
    public const TIMES = ['12:20', '15:20', '16:50', '18:20', '21:21', '22:22'];
    /** Maça bu kadar dakika kala bir kez daha okunur... */
    public const BEFORE_MINUTES = 30;
    /** ...son okuma maçtan en çok bu kadar dakika önceyse gerek kalmaz. */
    private const RECENT_MINUTES = 45;
    /** Sabit saatte 24 saat, maç öncesinde 3 saat içinde maçı olan ligler okunur. */
    private const HOURS_AHEAD = 24;
    private const BEFORE_HOURS_AHEAD = 3;
    private const RETRY_HOURS = 1;
    private const FOOTBALL_LINE = 2.5;

    /** @param array<string, array<string, mixed>> $records data_files kayıtları @return array<string, array<string, mixed>> */
    public static function due(Database $db, array $records, ?int $now = null): array
    {
        $now ??= time();
        $at = static fn (int $time): string => gmdate('Y-m-d H:i:s', $time);
        $record = $records[self::KEY] ?? [];
        $read = $record['imported_at'] ?? null;
        $scheduled = $read === null || $read < $at(self::lastTime($now));
        if ((!$scheduled && !self::beforeMatch($db, $now, strtotime($read . ' UTC')))
            || (isset($record['failed_at']) && $record['failed_at'] > $at($now - self::RETRY_HOURS * 3600))
            || (int) $db->value('SELECT COUNT(*) FROM data_sources WHERE code = ? AND is_active = 1', [self::SOURCE]) === 0
            || (int) $db->value('SELECT COUNT(*) FROM api_request_logs r JOIN data_sources d ON d.id = r.data_source_id WHERE d.code = ? AND r.http_status IN (401, 403, 429) AND r.requested_at > ?', [self::SOURCE, $at($now - 86400)]) > 0) {
            return [];
        }
        $leagues = self::leagues($db, $now, $scheduled ? self::HOURS_AHEAD : self::BEFORE_HOURS_AHEAD);
        return $leagues === [] ? [] : [self::KEY => ['source' => self::SOURCE, 'leagues' => $leagues, 'title' => 'iddaa oranları']];
    }

    /** Ekranda okuma saatleri: "12.20, 15.20 ve 22.22" */
    public static function timesText(): string
    {
        $times = str_replace(':', '.', self::TIMES);
        $last = array_pop($times);
        return implode(', ', $times) . ' ve ' . $last;
    }

    /** Geçmiş son okuma saati; günün ilk saatinden önce dünün son saatidir. */
    private static function lastTime(int $now): int
    {
        $today = (new DateTimeImmutable("@$now"))->setTimezone(new DateTimeZone('Europe/Istanbul'));
        $times = [$today->modify('-1 day ' . self::TIMES[array_key_last(self::TIMES)])->getTimestamp()];
        foreach (self::TIMES as $time) {
            $times[] = $today->modify($time)->getTimestamp();
        }
        return max(array_filter($times, static fn (int $t): bool => $t <= $now));
    }

    /** Yarım saat içinde başlayacak ve oranı yakın zamanda okunmamış maç var mı? */
    private static function beforeMatch(Database $db, int $now, int $read): bool
    {
        $codes = array_keys(self::LEAGUES);
        return (int) $db->value("SELECT COUNT(*) FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id
            WHERE m.status = 'scheduled' AND m.kickoff_at > ? AND m.kickoff_at <= ? AND l.code IN (" . implode(', ', array_fill(0, count($codes), '?')) . ')',
            [gmdate('Y-m-d H:i:s', max($now, $read + self::RECENT_MINUTES * 60)), gmdate('Y-m-d H:i:s', $now + self::BEFORE_MINUTES * 60), ...$codes]) > 0;
    }

    /** @return list<string> Verilen saat içinde maçı olan ligler */
    public static function leagues(Database $db, int $now, int $hours): array
    {
        return array_values(array_intersect(array_keys(self::LEAGUES), array_column($db->rows("SELECT DISTINCT l.code FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id
            WHERE m.status = 'scheduled' AND m.kickoff_at > ? AND m.kickoff_at < ?", [gmdate('Y-m-d H:i:s', $now), gmdate('Y-m-d H:i:s', $now + $hours * 3600)]), 'code')));
    }

    /** @return array<int, string> Bültendeki lig numarası => bizim lig kodumuz */
    public static function competitions(string $content): array
    {
        $result = [];
        foreach (self::data($content) as $c) {
            if (!is_int($c['i'] ?? null) || !is_string($c['n'] ?? null)) {
                throw new FormatError('iddaa lig listesi beklenen biçimde değil.');
            }
            $code = array_find_key(self::LEAGUES, static fn (array $l): bool => $l[0] === $c['i'] || $l[1] === trim($c['n']));
            if ($code !== null) {
                $result[$c['i']] = $code;
            }
        }
        return $result;
    }

    /**
     * @param array<int, string> $competitions competitions() çıktısı
     * @return array<string, list<array{home: string, away: string, start: int, quotes: list<array{bookmaker: string, market: string, line: float, odds: array<string, float>}>}>> Lig => maçlar
     */
    public static function events(string $content, array $competitions, bool $football): array
    {
        $events = self::data($content)['events'] ?? null;
        if (!is_array($events)) {
            throw new FormatError('iddaa bülteni beklenen biçimde değil.');
        }
        $result = [];
        foreach ($events as $event) {
            if (!is_int($event['ci'] ?? null) || !is_int($event['d'] ?? null) || !is_string($event['hn'] ?? null) || !is_string($event['an'] ?? null) || !is_array($event['m'] ?? null)) {
                throw new FormatError('iddaa bülteni beklenen biçimde değil.');
            }
            if (isset($competitions[$event['ci']])) {
                $quotes = array_values(array_filter(array_map(static fn (array $m): ?array => self::quote($m, $football), $event['m'])));
                $result[$competitions[$event['ci']]][] = ['home' => $event['hn'], 'away' => $event['an'], 'start' => $event['d'], 'quotes' => $quotes];
            }
        }
        return $result;
    }

    /** @param array<string, mixed> $market @return array{bookmaker: string, market: string, line: float, odds: array<string, float>}|null */
    private static function quote(array $market, bool $football): ?array
    {
        [$code, $names] = match (($football ? 'f' : 'b') . ($market['t'] ?? '') . '_' . ($market['st'] ?? '')) {
            'f1_1' => ['1X2', ['1' => 'HOME', '0' => 'DRAW', '2' => 'AWAY']],
            'f2_101', 'b2_114' => ['TOTAL', ['Üst' => 'OVER', 'Alt' => 'UNDER']],
            'f2_89' => ['BTTS', ['Var' => 'YES', 'Yok' => 'NO']],
            'b1_2', 'b2_113' => ['HANDICAP', ['1' => 'HOME', '2' => 'AWAY']],
            default => [null, []],
        };
        $winner = $code === 'BTTS' || ($market['t'] ?? null) === 1; // Çizgisi olmayan market
        if ($code === null || ($market['s'] ?? null) !== 1 || (!$winner && !is_numeric($market['sov'] ?? null))) {
            return null; // Modelde olmayan ya da oynanışa kapalı oyun
        }
        $line = $winner ? 0.0 : (float) $market['sov'];
        if (floor($line * 2) !== $line * 2 || (!$winner && $line === 0.0) || ($football && !$winner && $line !== self::FOOTBALL_LINE)) {
            return null;
        }
        $odds = [];
        foreach ($market['o'] ?? [] as $o) {
            $side = $names[$o['n'] ?? ''] ?? null;
            // "wodd" standart orandır; "odd" yalnızca iddaa.com üyelerine verilen yükseltilmiş orandır (Kral Oran). 1.00 oynanamaz.
            $price = $o['wodd'] ?? null;
            if ($side === null || isset($odds[$side]) || !is_numeric($price) || $price <= 1 || $price > 1000) {
                return null;
            }
            $odds[$side] = (float) $price;
        }
        return count($odds) === count($names) ? ['bookmaker' => self::SOURCE, 'market' => $code, 'line' => $line, 'odds' => $odds] : null;
    }

    /** @return array<mixed> */
    private static function data(string $content): array
    {
        $json = json_decode($content, true);
        if (!is_array($json) || ($json['isSuccess'] ?? false) !== true || !is_array($json['data'] ?? null)) {
            throw new FormatError('iddaa yanıtı beklenen biçimde değil.');
        }
        return $json['data'];
    }
}
