<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Odds\IddaaBulletin;
use App\Odds\OddsBook;

/** Tahmini ve oranı olan, başlamamış maçların seçenekleri. Hesaplar oynanabilen orana (iddaa ya da elle yazılan) göredir; piyasa kıyas içindir. */
final class ValueService
{
    /** Piyasayla kıyasta iki oran da en çok bu kadar saatlik olabilir. */
    private const COMPARE_HOURS = 24;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Elle girilen oran varsa o, yoksa iddaa oranı kullanılır. İkisi de yoksa maç listeye girmez.
     *
     * @param array{spor: string, en_az: ?float, en_cok: ?float, olasilik: int, deger: int} $filters
     * @return array{rows: list<array<string, mixed>>, above: list<array<string, mixed>>, compared: int, matches: int, priced: int}
     *     rows: süzgece uyanlar, değeri yüksekten düşüğe. above: iddaa oranı piyasa ortalamasının üstünde olanlar, yalnızca spor süzgeciyle. compared: piyasayla karşılaştırılabilen seçenek sayısı
     */
    public function find(array $filters): array
    {
        $predictions = ($filters['spor'] !== 'basketbol' ? (new PredictionService($this->db))->upcoming() : []) + ($filters['spor'] !== 'futbol' ? (new BasketballService($this->db))->upcoming() : []);
        $fresh = gmdate('Y-m-d H:i:s', time() - self::COMPARE_HOURS * 3600);
        $rows = $above = $priced = [];
        $compared = 0;
        foreach ((new OddsBook($this->db))->read($predictions) as $id => $groups) {
            $m = $predictions[$id];
            foreach ($groups as $group) {
                $iddaa = $group['code'] === IddaaBulletin::SOURCE;
                if (!$iddaa && !$group['is_manual']) {
                    continue;
                }
                $priced[$id] = true;
                // Kazanan (0 çizgisi) ile handikap ayrı marketlerdir.
                $covered = $iddaa && array_any($groups, static fn (array $g): bool => $g['is_manual'] && $g['market'] === $group['market'] && ($g['line'] === 0.0) === ($group['line'] === 0.0));
                $average = array_find($groups, static fn (array $g): bool => $g['code'] === 'AVG' && $g['market'] === $group['market'] && $g['line'] === $group['line']);
                foreach ($group['options'] as $side => $o) {
                    $row = $o + ['average' => $average['options'][$side]['odds'] ?? null, 'side' => $side, 'match_id' => $id, 'football' => isset($m['p_home']), 'home' => $m['home'], 'away' => $m['away'], 'kickoff_at' => $m['kickoff_at'], 'match_date' => $m['match_date'],
                        'league' => $m['league'] ?? 'NBA', 'market_code' => $group['market'], 'bookmaker' => $group['bookmaker'], 'is_manual' => $group['is_manual'], 'captured_at' => $group['captured_at'], 'confidence' => $m['confidence']];
                    if ($iddaa && $row['average'] !== null && min($group['captured_at'], $average['captured_at']) >= $fresh) {
                        $compared++;
                        if ($o['odds'] > $row['average']) {
                            // Ortalamanın üstü tek başına kazanç değildir; marjsız piyasa olasılığına göre de bakılır.
                            $above[] = $row + ['market_ev' => $o['odds'] * $o['market'] - 1];
                        }
                    }
                    if (!$covered && $o['p'] !== null && $o['odds'] >= ($filters['en_az'] ?? 0) && $o['odds'] <= ($filters['en_cok'] ?? INF) && 100 * $o['p'] >= $filters['olasilik'] && 100 * $o['ev'] >= $filters['deger']) {
                        $rows[] = $row;
                    }
                }
            }
        }
        usort($rows, static fn (array $a, array $b): int => $b['ev'] <=> $a['ev']);
        usort($above, static fn (array $a, array $b): int => $b['market_ev'] <=> $a['market_ev']);
        return ['rows' => $rows, 'above' => $above, 'compared' => $compared, 'matches' => count($predictions), 'priced' => count($priced)];
    }
}
