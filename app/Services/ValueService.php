<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Odds\Decision;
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
     *     rows: süzgece uyanlar, değeri yüksekten düşüğe; karşılaştırılacak piyasa oranı olmayanlar (alone) sonda. above: iddaa oranı piyasa ortalamasının üstünde olanlar, piyasaya göre değeri (market_ev) yüksekten düşüğe, yalnızca spor süzgeciyle. compared: piyasayla karşılaştırılabilen seçenek sayısı
     */
    public function find(array $filters): array
    {
        $predictions = ($filters['spor'] !== 'basketbol' ? (new PredictionService($this->db))->upcoming() : []) + ($filters['spor'] !== 'futbol' ? (new BasketballService($this->db))->upcoming() : []);
        $fresh = gmdate('Y-m-d H:i:s', time() - self::COMPARE_HOURS * 3600);
        $rows = $above = $priced = [];
        $compared = 0;
        foreach ((new OddsBook($this->db))->read($predictions) as $id => $groups) {
            $m = $predictions[$id];
            $playable = Decision::groups($groups, 'iddaa');
            foreach ($groups as $group) {
                $iddaa = $group['code'] === IddaaBulletin::SOURCE;
                if (!$iddaa && !$group['is_manual']) {
                    continue;
                }
                $priced[$id] = true;
                $covered = !in_array($group, $playable, true);
                $average = array_find($groups, static fn (array $g): bool => $g['code'] === 'AVG' && $g['market'] === $group['market'] && $g['line'] === $group['line']);
                foreach ($group['options'] as $side => $o) {
                    $row = $o + ['value' => Decision::value($o) ?? $o['ev'], 'needed' => Decision::needed($o), 'plays' => Decision::plays($o, $m['confidence']), 'alone' => $o['market'] === null, 'average' => $average['options'][$side]['odds'] ?? null, 'side' => $side, 'match_id' => $id, 'football' => isset($m['p_home']), 'home' => $m['home'], 'away' => $m['away'], 'kickoff_at' => $m['kickoff_at'], 'match_date' => $m['match_date'],
                        'league' => $m['league'] ?? 'NBA', 'market_code' => $group['market'], 'bookmaker' => $group['bookmaker'], 'is_manual' => $group['is_manual'], 'captured_at' => $group['captured_at'], 'confidence' => $m['confidence']];
                    if ($iddaa && $row['average'] !== null && min($group['captured_at'], $average['captured_at']) >= $fresh) {
                        $compared++;
                        if ($o['odds'] > $row['average']) {
                            // Ortalamanın üstü tek başına kazanç değildir; marjsız piyasa olasılığına göre de bakılır.
                            $above[] = $row + ['market_ev' => $o['odds'] * ($o['market'] ?? $average['options'][$side]['fair']) - 1];
                        }
                    }
                    if (!$covered && $o['p'] !== null && $o['odds'] >= ($filters['en_az'] ?? 0) && $o['odds'] <= ($filters['en_cok'] ?? INF) && 100 * $o['p'] >= $filters['olasilik'] && 100 * $row['value'] >= $filters['deger']) {
                        $rows[] = $row;
                    }
                }
            }
        }
        usort($rows, static fn (array $a, array $b): int => $a['alone'] <=> $b['alone'] ?: $b['value'] <=> $a['value']); // Kıyası olmayan sonda
        usort($above, static fn (array $a, array $b): int => $b['market_ev'] <=> $a['market_ev']);
        return ['rows' => $rows, 'above' => $above, 'compared' => $compared, 'matches' => count($predictions), 'priced' => count($priced)];
    }

    /** Bizim modele bakmadan, yalnızca yabancı piyasaya göre artıda olan iddaa oranı sayısı. */
    public function strong(): int
    {
        $above = $this->find(['spor' => '', 'en_az' => null, 'en_cok' => null, 'olasilik' => 0, 'deger' => 0])['above'];
        return count(array_filter($above, static fn (array $r): bool => $r['market_ev'] > 0));
    }

    /**
     * Başlamamış maçların iddaa oranına göre kararı.
     *
     * @param array<int, array<string, mixed>> $predictions Maç => tahmin
     * @return array<int, array<string, mixed>> Maç => Decision::make çıktısı; başlamış maçlar yoktur
     */
    public function decisions(array $predictions): array
    {
        $now = utc_now();
        $open = array_filter($predictions, static fn (array $m): bool => $m['status'] === 'scheduled' && ($m['kickoff_at'] === null || $m['kickoff_at'] > $now));
        $odds = (new OddsBook($this->db))->read($open);
        return array_map(static fn (array $m): array => Decision::make($odds[(int) $m['id']] ?? [], $m['confidence'], 'iddaa'), $open);
    }

    /** @return list<array<string, mixed>> Önümüzdeki 24 saatin tahminli maçları, kararlarıyla: önce oynanabilenler, sonra saat sırasıyla */
    public function today(): array
    {
        $until = gmdate('Y-m-d H:i:s', time() + 86400);
        $matches = array_filter((new PredictionService($this->db))->upcoming() + (new BasketballService($this->db))->upcoming(), static fn (array $m): bool => $m['kickoff_at'] !== null && $m['kickoff_at'] <= $until);
        $rows = [];
        foreach ($this->decisions($matches) as $id => $decision) {
            $rows[] = $matches[$id] + ['decision' => $decision];
        }
        usort($rows, static fn (array $a, array $b): int => [$a['decision']['state'] !== 'play', $a['kickoff_at'], $a['id']] <=> [$b['decision']['state'] !== 'play', $b['kickoff_at'], $b['id']]);
        return $rows;
    }
}
