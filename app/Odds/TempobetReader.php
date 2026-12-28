<?php
declare(strict_types=1);

namespace App\Odds;

use App\Football\FormatError;

/**
 * Tempobet futbol lig sayfası: kullanıcının verdiği adresten ya da yapıştırdığı kaynaktan. Veri, sayfadaki "var d = {...};" nesnesindedir.
 * Yalnızca maç sonucu (m5) okunur; başka marketlerin yapısı görülmedi.
 */
final class TempobetReader implements OddsProvider
{
    private const FOOTBALL = 1;
    private const RESULT = 'm5';
    private const SIDES = ['1' => 'HOME', 'X' => 'DRAW', '2' => 'AWAY'];
    /** Sayfadaki ülke adı => lig. Aynı ülkenin başka ligleri takım adından eşleşmez. */
    private const COUNTRIES = ['İngiltere' => 'E0', 'İspanya' => 'SP1', 'Almanya' => 'D1', 'İtalya' => 'I1', 'Fransa' => 'F1'];
    private const MONTHS = ['Ocak' => 1, 'Şubat' => 2, 'Mart' => 3, 'Nisan' => 4, 'Mayıs' => 5, 'Haziran' => 6, 'Temmuz' => 7, 'Ağustos' => 8, 'Eylül' => 9, 'Ekim' => 10, 'Kasım' => 11, 'Aralık' => 12];
    /** Oran, kaydedildiği andaki oran sayılır; daha eski sayfa alınmaz. */
    private const MAX_AGE_MINUTES = 60;
    /** 1/oran toplamı bu aralıkta değilse sayfa ondalık oran göstermiyordur. */
    private const TOTAL_RANGE = [0.97, 1.3];

    public static function code(): string
    {
        return 'tempobet';
    }

    public static function events(string $content, int $now): array
    {
        $data = self::data($content);
        if (($data['sport_id'] ?? null) !== self::FOOTBALL) {
            throw new FormatError('Bu sayfa futbol sayfası değil. Şimdilik yalnızca futbol lig sayfaları okunur.');
        }
        $offset = self::offset($data['t'] ?? null, $now);
        $leagues = $data['markets'][self::RESULT]['leagues'] ?? null;
        if (!is_array($leagues)) {
            throw new FormatError('Sayfada Maç Sonucu oranları yok.');
        }
        $result = [];
        foreach ($leagues as $league) {
            if (!is_string($league['mn'] ?? null) || !is_array($league['e'] ?? null)) {
                throw self::broken();
            }
            $code = self::COUNTRIES[$league['mn']] ?? null;
            foreach ($code === null ? [] : $league['e'] as $day => $events) {
                foreach (is_array($events) ? $events : throw self::broken() as $event) {
                    $teams = is_string($event['n'] ?? null) ? explode(' - ', $event['n']) : [];
                    if (count($teams) !== 2 || !is_string($event['t'] ?? null) || !is_array($event['o'] ?? null)) {
                        throw self::broken();
                    }
                    $odds = self::odds($event['o']);
                    $result[$code][] = ['home' => trim($teams[0]), 'away' => trim($teams[1]), 'start' => self::start((string) $day, $event['t'], $offset, $now),
                        'quotes' => $odds === null ? [] : [['bookmaker' => self::code(), 'market' => '1X2', 'line' => 0.0, 'odds' => $odds]]];
                }
            }
        }
        return $result === [] ? throw new FormatError('Sayfada takip ettiğimiz liglerden maç yok.') : $result;
    }

    /** @param array<mixed> $options @return array<string, float>|null Eksik ya da oynanışa kapalı markette null */
    private static function odds(array $options): ?array
    {
        $odds = [];
        foreach (self::SIDES as $name => $side) {
            $price = $options[$name]['v'] ?? null;
            if ((!is_int($price) && !is_float($price)) || $price <= 1 || $price > 1000) {
                return null;
            }
            $odds[$side] = (float) $price;
        }
        $total = array_sum(array_map(static fn (float $o): float => 1 / $o, $odds));
        return $total < self::TOTAL_RANGE[0] || $total > self::TOTAL_RANGE[1] ? throw new FormatError('Oranlar ondalık görünmüyor. Sitede oran türünü "Ondalık (2.50)" yapıp sayfayı yeniden kopyalayın.') : $odds;
    }

    /** Sayfanın saati: "20:54 (GMT+3)". @return int Saat farkı, saniye */
    private static function offset(mixed $clock, int $now): int
    {
        if (!is_string($clock) || preg_match('/^(\d{1,2}):(\d{2}) \(GMT([+-]\d{1,2})\)$/D', $clock, $m) !== 1) {
            throw self::broken();
        }
        $offset = (int) $m[3] * 3600;
        $age = (intdiv($now + $offset, 60) - (int) $m[1] * 60 - (int) $m[2]) % 1440;
        // Saatler birkaç dakika farklı olabilir.
        if ($age > self::MAX_AGE_MINUTES && $age < 1440 - 5) {
            throw new FormatError("Bu sayfa saat $m[1].$m[2]'de açılmış, oranlar değişmiş olabilir. Sayfayı yenileyip yeniden kopyalayın.");
        }
        return $offset;
    }

    /** "Salı 29 Aralık" ve "22:30". Yıl yazmaz; bugüne en yakın yıl alınır. */
    private static function start(string $day, string $time, int $offset, int $now): int
    {
        if (preg_match('/^\S+ (\d{1,2}) (\S+)$/uD', $day, $d) !== 1 || !isset(self::MONTHS[$d[2]]) || preg_match('/^(\d{1,2}):(\d{2})$/D', $time, $t) !== 1) {
            throw self::broken();
        }
        $year = (int) gmdate('Y', $now);
        $starts = array_map(static fn (int $y): int => (int) gmmktime((int) $t[1], (int) $t[2], 0, self::MONTHS[$d[2]], (int) $d[1], $y) - $offset, [$year - 1, $year, $year + 1]);
        usort($starts, static fn (int $a, int $b): int => abs($a - $now) <=> abs($b - $now));
        return $starts[0];
    }

    /** @return array<string, mixed> */
    private static function data(string $content): array
    {
        if (preg_match('/\bvar\s+d\s*=\s*(?=\{)/', $content, $m, PREG_OFFSET_CAPTURE) !== 1) {
            throw new FormatError('Sayfada oran verisi bulunamadı. Ekrandaki yazıyı değil, sayfanın kaynağını kopyalayın.');
        }
        $from = $m[0][1] + strlen($m[0][0]);
        $depth = 0;
        $length = strlen($content);
        for ($i = $from; $i < $length; $i++) {
            $i += strcspn($content, '{}"', $i);
            $char = $content[$i] ?? '';
            if ($char === '"') {
                // Yazının içindeki ayraçlar sayılmaz.
                for ($i++; $i < $length && $content[$i] !== '"'; $i++) {
                    $i += $content[$i] === '\\' ? 1 : 0;
                }
            } elseif ($char !== '') {
                $depth += $char === '{' ? 1 : -1;
                if ($depth === 0) {
                    $data = json_decode(substr($content, $from, $i - $from + 1), true);
                    return is_array($data) ? $data : throw self::broken();
                }
            }
        }
        throw new FormatError('Sayfanın kaynağı yarım kopyalanmış. Tamamını seçip yeniden kopyalayın.');
    }

    private static function broken(): FormatError
    {
        return new FormatError('Sayfanın yapısı beklenen biçimde değil, hiçbir oran kaydedilmedi.');
    }
}
