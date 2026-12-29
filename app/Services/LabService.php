<?php
declare(strict_types=1);

namespace App\Services;

use App\Analytics\Paired;
use App\Core\Database;
use App\Odds\OddsBook;
use App\Odds\OddsPapi;
use App\Odds\Value;

/**
 * Oran Laboratuvarı: biten maçların geçmiş oranlarıyla dört soruya bakar. Model piyasadan iyi mi, hangi şirket iyi oran veriyor,
 * belli bir kuralla oynansa ne olurdu, alınan oran kapanışta lehimize mi kalmış? Ayarlar seçim döneminde belirlenir, karar sınav dönemine göre verilir.
 */
final class LabService
{
    /** Adres => [market, spor, ad] */
    public const TABS = ['kg' => ['BTTS', 'football', 'Karşılıklı gol'], 'sonuc' => ['1X2', 'football', 'Maç sonucu'], 'toplam' => ['TOTAL', 'football', '2.5 Alt / Üst'], 'nba' => ['HANDICAP', 'basketball', 'NBA kazanan']];
    /** Sezon arası: öncesi seçim, sonrası sınav dönemi. */
    public const SPLIT = '2026-08-01 00:00:00';
    /** Almanya'da bahis tutarı üzerinden alınan vergi */
    public const TAX = 0.053;
    /** Bundan az maç ya da bahisle karar verilmez. */
    public const ENOUGH = 100;
    private const THRESHOLDS = [0.0, 0.01, 0.02, 0.03, 0.05];
    /** Eşik seçerken en az bu kadar bahis aranır. */
    private const MIN_BETS = 50;
    private const REFERENCE = 'pinnacle';

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array{linked: int, first: int, done: int, hours: int, last: ?string, message: string} Arşivin durumu */
    public function progress(): array
    {
        $steps = count(OddsPapi::ARCHIVE_SETS);
        $row = $this->db->row("SELECT COUNT(*) AS linked, COALESCE(SUM(a.step > 0), 0) AS first, COALESCE(SUM(a.step >= ?), 0) AS done, COALESCE(SUM(? - LEAST(a.step, ?)), 0) AS waiting FROM odds_archive a JOIN matches m ON m.id = a.match_id WHERE m.status = 'finished'", [$steps, $steps, $steps]);
        $file = $this->db->row("SELECT imported_at, message FROM data_files WHERE file_key = 'papi-arsiv'");
        // Zamanlayıcı saatte dört kez onar dakika çalışır, bir istek yaklaşık 6 saniye sürer.
        return ['linked' => (int) $row['linked'], 'first' => (int) $row['first'], 'done' => (int) $row['done'], 'hours' => (int) ceil((int) $row['waiting'] * 6 / 2400), 'last' => $file['imported_at'] ?? null, 'message' => $file['message'] ?? ''];
    }

    /** @return array<string, mixed> matches, exam, accuracy, books, rules, chart */
    public function report(string $tab): array
    {
        [$market, $sport] = self::TABS[$tab];
        $matches = $this->matches($market, $sport);
        return [
            'matches' => count($matches), 'from' => $matches === [] ? null : $matches[0]['start'], 'to' => $matches === [] ? null : end($matches)['start'],
            'accuracy' => self::accuracy($matches), 'books' => self::books($matches),
            'rules' => ['pinnacle' => self::rule($matches, 'pinnacle'), 'model' => self::rule($matches, 'model')],
            'all' => self::summary(self::bets(self::period($matches, true), 'hepsi', -1.0)),
        ];
    }

    /** @return list<array{start: string, actual: int, model: ?list<float>, day: array<string, list<float>>, closing: array<string, list<float>>, fair: ?list<float>, last: ?list<float>}> fair ve last: Pinnacle'ın 24 saat önceki ve kapanıştaki paysız olasılıkları */
    private function matches(string $market, string $sport): array
    {
        $matches = [];
        foreach ($this->db->rows("SELECT a.match_id, a.starts_at, a.model_probabilities, IF(q.code = 'football', m.home_score_regular, m.home_score) AS h, IF(q.code = 'football', m.away_score_regular, m.away_score) AS a, k.code AS market, x.line_value, x.day_odds, x.closing_odds, b.code AS book
            FROM odds_history x JOIN markets k ON k.id = x.market_id JOIN sports q ON q.id = k.sport_id JOIN bookmakers b ON b.id = x.bookmaker_id JOIN odds_archive a ON a.match_id = x.match_id JOIN matches m ON m.id = x.match_id
            WHERE k.code = ? AND q.code = ? AND m.status = 'finished' ORDER BY a.starts_at, a.match_id", [$market, $sport]) as $r) {
            if ($r['h'] === null || $r['a'] === null) {
                continue;
            }
            $m = &$matches[(int) $r['match_id']];
            $m ??= ['start' => $r['starts_at'], 'actual' => self::actual($market, (float) $r['line_value'], (int) $r['h'], (int) $r['a']), 'model' => json_decode((string) $r['model_probabilities'], true)[$market] ?? null, 'day' => [], 'closing' => [], 'fair' => null, 'last' => null];
            foreach (['day', 'closing'] as $time) {
                if ($r[$time . '_odds'] !== null) {
                    $m[$time][$r['book']] = array_map(floatval(...), explode('|', $r[$time . '_odds']));
                }
            }
            unset($m);
        }
        foreach ($matches as &$m) {
            foreach (['fair' => 'day', 'last' => 'closing'] as $key => $time) {
                $m[$key] = isset($m[$time][self::REFERENCE]) ? Value::market($m[$time][self::REFERENCE])['fair'] : null;
            }
        }
        unset($m);
        return array_values($matches);
    }

    /** Gerçekleşen seçeneğin sırası */
    private static function actual(string $market, float $line, int $home, int $away): int
    {
        return (int) array_find_key(OddsBook::MARKETS[$market], static fn (string $side): bool => Value::outcome("$market:$side", $side === 'AWAY' ? 0 - $line : $line, $home, $away) === 'won');
    }

    /** @param list<array<string, mixed>> $matches @return list<array<string, mixed>> */
    private static function period(array $matches, bool $exam): array
    {
        return array_values(array_filter($matches, static fn (array $m): bool => ($m['start'] >= self::SPLIT) === $exam));
    }

    /**
     * Model, Pinnacle ve ikisinin karışımı aynı maçlarda ne kadar isabetli? Karışımda modelin payı yalnızca seçim döneminde aranır.
     *
     * @param list<array<string, mixed>> $matches
     * @return array{count: int, chosen: int, weight: ?float, model: ?float, pinnacle: ?float, closing: ?float, mix: ?float, against: ?array<string, float>, gain: ?array<string, float>}
     *     Log Loss ortalamaları. against: model ile Pinnacle'ın farkı, gain: karışımın Pinnacle'a kattığı; artı değer Pinnacle'dan iyi demektir
     */
    private static function accuracy(array $matches): array
    {
        $usable = array_filter($matches, static fn (array $m): bool => $m['model'] !== null && $m['fair'] !== null);
        [$choice, $exam] = [self::period($usable, false), self::period($usable, true)];
        $loss = static fn (array $p, array $m): float => -log(max(1e-9, $p[$m['actual']]));
        $mix = static fn (array $m, float $w): array => array_map(static fn (float $a, float $b): float => $w * $a + (1 - $w) * $b, $m['model'], $m['fair']);
        $mean = static fn (array $list): ?float => $list === [] ? null : array_sum($list) / count($list);
        $weight = null;
        if (count($choice) >= self::ENOUGH) {
            $tried = [];
            for ($i = 0; $i <= 20; $i++) {
                $tried[$i] = $mean(array_map(static fn (array $m): float => $loss($mix($m, $i / 20), $m), $choice));
            }
            $weight = array_search(min($tried), $tried, true) / 20;
        }
        $of = static fn (callable $probabilities): array => array_map(static fn (array $m): float => $loss($probabilities($m), $m), $exam);
        [$model, $pinnacle] = [$of(static fn (array $m): array => $m['model']), $of(static fn (array $m): array => $m['fair'])];
        $mixed = $weight === null ? [] : $of(static fn (array $m): array => $mix($m, $weight));
        $minus = static fn (array $a, array $b): array => array_map(static fn (float $x, float $y): float => $x - $y, $a, $b);
        return [
            'count' => count($exam), 'chosen' => count($choice), 'weight' => $weight, 'model' => $mean($model), 'pinnacle' => $mean($pinnacle), 'mix' => $mean($mixed),
            'closing' => $mean(array_map(static fn (array $m): float => $loss($m['last'], $m), array_filter($exam, static fn (array $m): bool => $m['last'] !== null))),
            'against' => Paired::test($minus($pinnacle, $model)), 'gain' => $mixed === [] ? null : Paired::test($minus($pinnacle, $mixed)),
        ];
    }

    /**
     * Şirket karnesi, maçtan 24 saat önceki oranlarla.
     *
     * @param list<array<string, mixed>> $matches
     * @return array<string, array{count: int, margin: float, above: float, edge: ?float, taxed: float}> above ve taxed: Pinnacle'ın paysız oranını (vergiden sonra da) geçen seçeneklerin payı
     */
    private static function books(array $matches): array
    {
        $sum = [];
        foreach ($matches as $m) {
            if ($m['fair'] === null) {
                continue;
            }
            foreach ($m['day'] + (count($m['day']) > 1 ? ['best' => self::best($m)] : []) as $book => $odds) {
                $s = &$sum[$book];
                $s ??= ['count' => 0, 'margin' => 0.0, 'options' => 0, 'above' => 0, 'edge' => 0.0, 'taxed' => 0];
                $s['count']++;
                $s['margin'] += array_sum(array_map(static fn (float $o): float => 1 / $o, $odds)) - 1;
                foreach ($odds as $i => $o) {
                    $edge = Value::expected($m['fair'][$i], $o);
                    $s['options']++;
                    $s['above'] += (int) ($edge > 0);
                    $s['edge'] += max(0.0, $edge);
                    $s['taxed'] += (int) ($edge > self::TAX);
                }
                unset($s);
            }
        }
        $result = array_map(static fn (array $s): array => ['count' => $s['count'], 'margin' => $s['margin'] / $s['count'], 'above' => $s['above'] / $s['options'], 'edge' => $s['above'] === 0 ? null : $s['edge'] / $s['above'], 'taxed' => $s['taxed'] / $s['options']], $sum);
        uasort($result, static fn (array $a, array $b): int => $a['margin'] <=> $b['margin']);
        return $result;
    }

    /** Eşiği seçim döneminde belirler, sonucu iki dönem için ayrı verir. @param list<array<string, mixed>> $matches @return array<string, mixed> */
    private static function rule(array $matches, string $rule): array
    {
        [$choice, $exam] = [self::period($matches, false), self::period($matches, true)];
        $tried = [];
        foreach (self::THRESHOLDS as $threshold) {
            $tried[] = ['threshold' => $threshold] + self::summary(self::bets($choice, $rule, $threshold));
        }
        $best = $tried[0];
        foreach ($tried as $t) {
            if ($t['measured'] >= self::MIN_BETS && ($best['measured'] < self::MIN_BETS || $t['clv'] > $best['clv'])) {
                $best = $t;
            }
        }
        $bets = self::bets($exam, $rule, $best['threshold']);
        $profit = $expected = 0.0;
        $points = [];
        foreach ($bets as $b) {
            if ($b['clv'] !== null) {
                $profit += $b['profit'];
                $expected += $b['clv'];
                $points[] = [local_time($b['start'], 'd.m.Y'), round($profit, 2), round($expected, 2)];
            }
        }
        $result = self::summary($bets);
        return ['threshold' => $best['threshold'], 'tried' => $tried, 'choice' => $best, 'exam' => $result, 'points' => $points,
            'state' => match (true) { $result['measured'] < self::ENOUGH => 'few', $result['clv'] - $result['clv_error'] > self::TAX => 'taxed', $result['clv'] - $result['clv_error'] > 0 => 'good', $result['clv'] + $result['clv_error'] < 0 => 'bad', default => 'unclear' }];
    }

    /**
     * Kurala uyan bahisler: maçtan 24 saat önce, şirketlerin en iyi oranıyla, her seçeneğe 1 birim. "hepsi" dışında maç başına en çok bir bahis.
     *
     * @param list<array<string, mixed>> $matches
     * @return list<array{start: string, odds: float, profit: float, clv: ?float}> clv: alınan oranın Pinnacle'ın kapanıştaki paysız olasılığına göre değeri
     */
    private static function bets(array $matches, string $rule, float $threshold): array
    {
        $bets = [];
        foreach ($matches as $m) {
            if ($m['fair'] === null || count($m['day']) < 2 || ($rule === 'model' && $m['model'] === null)) {
                continue;
            }
            $best = self::best($m);
            $edges = [];
            foreach ($best as $i => $odds) {
                $market = Value::expected($m['fair'][$i], $odds);
                $edges[$i] = match ($rule) {
                    'pinnacle' => $market,
                    // Sanal kasadaki kuralın aynısı: hem modele hem model ile piyasanın ortasına göre artıda
                    'model' => min(Value::expected($m['model'][$i], $odds), Value::expected(Value::blend($m['model'][$i], $m['fair'][$i]), $odds)),
                    'hepsi' => 0.0,
                };
            }
            $chosen = $rule === 'hepsi' ? array_keys($best) : (max($edges) > $threshold ? [array_search(max($edges), $edges, true)] : []);
            foreach ($chosen as $i) {
                $bets[] = ['start' => $m['start'], 'odds' => $best[$i], 'profit' => $m['actual'] === $i ? $best[$i] - 1 : -1.0, 'clv' => $m['last'] === null ? null : Value::expected($m['last'][$i], $best[$i])];
            }
        }
        return $bets;
    }

    /** @param list<array{start: string, odds: float, profit: float, clv: ?float}> $bets @return array{count: int, won: int, profit: float, roi: ?float, roi_error: ?float, measured: int, clv: ?float, clv_error: ?float} */
    private static function summary(array $bets): array
    {
        $profit = array_column($bets, 'profit');
        $clv = array_values(array_filter(array_column($bets, 'clv'), static fn (?float $v): bool => $v !== null));
        [$a, $b] = [Paired::test($profit), Paired::test($clv)];
        return ['count' => count($bets), 'won' => count(array_filter($profit, static fn (float $p): bool => $p > 0)), 'profit' => array_sum($profit), 'roi' => $a['mean'] ?? null, 'roi_error' => $a['error'] ?? null, 'measured' => count($clv), 'clv' => $b['mean'] ?? null, 'clv_error' => $b['error'] ?? null];
    }

    /** Her seçenekte şirketlerin verdiği en yüksek oran. @param array<string, mixed> $match @return list<float> */
    private static function best(array $match): array
    {
        return array_map(max(...), ...array_values($match['day']));
    }
}
