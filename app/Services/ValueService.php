<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Odds\OddsBook;

/** Tahmini ve oranı olan, başlamamış maçların seçenekleri. */
final class ValueService
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Elle girilen oran varsa o, yoksa iddaa, o da yoksa piyasa ortalaması kullanılır.
     *
     * @param array{spor: string, en_az: ?float, en_cok: ?float, olasilik: int, deger: int} $filters
     * @param bool $local iddaa oranı kullanılsın mı? Sanal kasa modeli piyasa oranıyla sınar.
     * @return array{rows: list<array<string, mixed>>, matches: int, priced: int} Değeri yüksekten düşüğe
     */
    public function find(array $filters, bool $local = true): array
    {
        $predictions = ($filters['spor'] !== 'basketbol' ? (new PredictionService($this->db))->upcoming() : []) + ($filters['spor'] !== 'futbol' ? (new BasketballService($this->db))->upcoming() : []);
        $odds = (new OddsBook($this->db))->read($predictions);
        $rows = [];
        foreach ($odds as $id => $groups) {
            $football = isset($predictions[$id]['p_home']);
            foreach ($groups as $group) {
                $rank = static fn (array $g): int => match (true) { $g['is_manual'] => 3, $g['code'] === 'iddaa' => $local ? 2 : 0, $g['code'] === 'AVG' => 1, default => 0 };
                $same = array_filter($groups, static fn (array $g): bool => $g['market'] === $group['market'] && ($g['line'] === 0.0) === ($group['line'] === 0.0));
                if ($rank($group) === 0 || $rank($group) < max(array_map($rank, $same))) {
                    continue;
                }
                foreach ($group['options'] as $side => $o) {
                    if ($o['p'] === null || $o['odds'] < ($filters['en_az'] ?? 0) || $o['odds'] > ($filters['en_cok'] ?? INF) || 100 * $o['p'] < $filters['olasilik'] || 100 * $o['ev'] < $filters['deger']) {
                        continue;
                    }
                    $m = $predictions[$id];
                    $rows[] = $o + ['side' => $side, 'match_id' => $id, 'football' => $football, 'home' => $m['home'], 'away' => $m['away'], 'kickoff_at' => $m['kickoff_at'], 'match_date' => $m['match_date'], 'league' => $m['league'] ?? 'NBA',
                        'market_code' => $group['market'], 'bookmaker' => $group['bookmaker'], 'is_manual' => $group['is_manual'], 'captured_at' => $group['captured_at'], 'confidence' => $m['confidence']];
                }
            }
        }
        usort($rows, static fn (array $a, array $b): int => $b['ev'] <=> $a['ev']);
        return ['rows' => $rows, 'matches' => count($predictions), 'priced' => count($odds)];
    }
}
