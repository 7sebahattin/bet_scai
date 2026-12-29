<?php
declare(strict_types=1);

namespace App\Odds;

use App\Core\Database;
use App\Prediction\NbaModel;
use App\Services\BasketballService;
use App\Services\PredictionService;

/** Oran kayıtları ve modelin bu oranlara göre gördüğü değer. Oranlar silinmez; her maçta son kayıt geçerlidir. */
final class OddsBook
{
    /** Market => seçenekler */
    public const MARKETS = ['1X2' => ['HOME', 'DRAW', 'AWAY'], 'TOTAL' => ['OVER', 'UNDER'], 'BTTS' => ['YES', 'NO'], 'HANDICAP' => ['HOME', 'AWAY']];
    /** Piyasa olasılığının alındığı şirketler, öncelik sırasıyla */
    private const REFERENCES = ['pinnacle', 'AVG'];
    /** Yabancı oranlar 8 saatte bir yenilenir; karşılaştırılan orandan bundan daha eski olan piyasa sayılmaz. */
    private const REFERENCE_HOURS = 12;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Bir şirketin bir marketteki karşılıklı oranlarını kaydeder.
     *
     * @param float $line HANDICAP için ev sahibinin çizgisi
     * @param array<string, float> $odds Seçenek => oran
     */
    public function save(int $matchId, string $bookmaker, string $market, float $line, array $odds, string $source): void
    {
        $group = bin2hex(random_bytes(16));
        foreach ($odds as $side => $value) {
            $this->db->run('INSERT INTO odds_snapshots (match_id, bookmaker_id, market_selection_id, line_value, decimal_odds, snapshot_group, captured_at, data_source_id)
                SELECT m.id, b.id, x.id, ?, ?, ?, ?, d.id FROM matches m JOIN teams t ON t.id = m.home_team_id JOIN markets k ON k.sport_id = t.sport_id AND k.code = ? JOIN market_selections x ON x.market_id = k.id AND x.code = ?
                JOIN bookmakers b ON b.code = ? JOIN data_sources d ON d.code = ? WHERE m.id = ?',
                [$market === 'HANDICAP' && $side === 'AWAY' ? 0 - $line : $line, number_format($value, 3, '.', ''), $group, utc_now(), $market, $side, $bookmaker, $source, $matchId]);
        }
    }

    /** Elle yazılan bahis sitesinin kodu; yoksa oluşturulur. */
    public function manualBookmaker(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return 'manual';
        }
        $code = 'elle-' . substr(hash('sha256', mb_strtolower($name)), 0, 16);
        $this->db->run('INSERT IGNORE INTO bookmakers (code, name, is_manual) VALUES (?, ?, 1)', [$code, mb_substr($name, 0, 80)]);
        return $code;
    }

    /** @return list<string> Daha önce yazılan bahis siteleri */
    public function manualNames(): array
    {
        return array_column($this->db->rows("SELECT name FROM bookmakers WHERE is_manual = 1 AND code <> 'manual' ORDER BY id DESC LIMIT 20"), 'name');
    }

    /**
     * Maçların geçerli oranları ve her seçeneğin değeri.
     *
     * @param array<int, array<string, mixed>|null> $predictions Maç => kayıtlı tahmin
     * @return array<int, list<array<string, mixed>>> Maç => oran takımları: bookmaker, code, is_manual, market, line, captured_at, margin, options.
     *     Seçeneğin "market" değeri bağımsız piyasa olasılığıdır; güncel yabancı oran yoksa null, bu durumda safe_ev de yoktur
     */
    public function read(array $predictions): array
    {
        if ($predictions === []) {
            return [];
        }
        $latest = [];
        foreach ($this->db->rows('SELECT o.id, o.match_id, o.line_value, o.decimal_odds, o.snapshot_group, o.captured_at, b.code AS bookmaker_code, b.name AS bookmaker, b.is_manual, k.code AS market, x.code AS side
            FROM odds_snapshots o JOIN bookmakers b ON b.id = o.bookmaker_id JOIN market_selections x ON x.id = o.market_selection_id JOIN markets k ON k.id = x.market_id
            WHERE o.match_id IN (' . implode(', ', array_fill(0, count($predictions), '?')) . ') ORDER BY o.captured_at, o.id', array_keys($predictions)) as $row) {
            $line = $row['side'] === 'AWAY' ? 0 - (float) $row['line_value'] : (float) $row['line_value'];
            // Maçı kazanan (0 çizgisi) ile handikap ayrı marketlerdir. Elle girilen her çizgi ayrı durur.
            $key = $row['bookmaker_code'] . '|' . $row['market'] . '|' . ($row['is_manual'] ? $line : (int) ($line !== 0.0));
            $group = &$latest[(int) $row['match_id']][$key];
            if (($group['group'] ?? null) !== $row['snapshot_group']) {
                $group = ['group' => $row['snapshot_group'], 'bookmaker' => $row['bookmaker'], 'code' => $row['bookmaker_code'], 'is_manual' => (bool) $row['is_manual'], 'market' => $row['market'], 'line' => $line, 'captured_at' => $row['captured_at'], 'odds' => [], 'ids' => []];
            }
            $group['odds'][$row['side']] = (float) $row['decimal_odds'];
            $group['ids'][$row['side']] = (int) $row['id'];
            unset($group);
        }
        $result = [];
        foreach ($latest as $matchId => $groups) {
            $result[$matchId] = $this->evaluate(array_values($groups), $predictions[$matchId]);
        }
        return $result;
    }

    /**
     * Modelin bir seçeneğe verdiği olasılık. Futbolda yalnızca maç sonucu ve 2.5 çizgisi vardır.
     *
     * @param array<string, mixed>|null $prediction
     * @param float $line Seçeneğin kendi çizgisi
     * @return array{win: float, push: float}|null
     */
    public static function model(?array $prediction, string $market, string $side, float $line): ?array
    {
        if ($prediction === null) {
            return null;
        }
        if (isset($prediction['p_home'])) {
            // KG, göç 018'den önceki tahminlerde yoktur.
            return in_array($market, ['1X2', 'BTTS'], true) || ($market === 'TOTAL' && $line === 2.5) ? (($prediction['p_' . strtolower($side)] ?? null) === null ? null : ['win' => (float) $prediction['p_' . strtolower($side)], 'push' => 0.0]) : null;
        }
        $f = $prediction['features'];
        $p = $market === 'TOTAL' ? NbaModel::total($f['total'], $f['sd_total'], $line) : NbaModel::handicap($f['margin'], $f['sd_margin'], $side === 'AWAY' ? 0 - $line : $line);
        return ['win' => $p[in_array($side, ['HOME', 'OVER'], true) ? 'win' : 'lose'], 'push' => $p['push']];
    }

    /** Seçeneğin ekrandaki adı. */
    public static function label(string $market, string $side, float $line, string $home, string $away): string
    {
        $plain = number(abs($line), floor($line) === $line ? 0 : 1);
        return match ($market) {
            '1X2' => ['HOME' => 'MS 1', 'DRAW' => 'MS X', 'AWAY' => 'MS 2'][$side],
            'TOTAL' => $plain . ($side === 'OVER' ? ' Üst' : ' Alt'),
            'BTTS' => $side === 'YES' ? 'KG Var' : 'KG Yok',
            'HANDICAP' => ($side === 'HOME' ? $home : $away) . ($line === 0.0 ? ' kazanır' : ($line > 0 ? ' +' : ' -') . $plain),
        };
    }

    /**
     * Maç öncesi kaydedilen son piyasa oranları: önce Pinnacle, yoksa piyasa ortalaması.
     *
     * @param list<int> $matchIds
     * @return array<int, array<string, array{odds: float, probability: float}>> Maç => "market:seçenek|çizgi" => oran ve marjsız olasılık
     */
    public function closing(array $matchIds): array
    {
        $result = [];
        foreach ($this->read(array_fill_keys($matchIds, null)) as $id => $groups) {
            foreach (array_reverse(self::REFERENCES) as $code) {
                foreach ($groups as $group) {
                    foreach ($group['code'] === $code ? $group['options'] : [] as $side => $o) {
                        if ($o['fair'] !== null) {
                            $result[$id][$group['market'] . ':' . $side . '|' . $o['line']] = ['odds' => $o['odds'], 'probability' => $o['fair']];
                        }
                    }
                }
            }
        }
        return $result;
    }

    /** @return array<string, mixed>|null Maçın son tahmini */
    public function prediction(int $matchId): ?array
    {
        return (new PredictionService($this->db))->match($matchId) ?? (new BasketballService($this->db))->prediction($matchId);
    }

    /** Maç başlamadıysa, oranı henüz olmayan tahmin kayıtlarına oynanabilen oranı (elle yazılan, yoksa iddaa) yazar. Olasılıklar değişmez, yazılan oran sonradan değiştirilmez. */
    public function attach(int $matchId): void
    {
        $match = $this->db->row('SELECT status, kickoff_at FROM matches WHERE id = ?', [$matchId]);
        $prediction = $this->prediction($matchId);
        if ($prediction === null || $match['status'] !== 'scheduled' || ($match['kickoff_at'] !== null && $match['kickoff_at'] <= utc_now())) {
            return;
        }
        $groups = array_filter($this->read([$matchId => $prediction])[$matchId] ?? [], static fn (array $g): bool => !in_array($g['market'], Decision::WATCHED, true) && ($g['is_manual'] || $g['code'] === IddaaBulletin::SOURCE));
        usort($groups, static fn (array $a, array $b): int => $b['is_manual'] <=> $a['is_manual'] ?: strcmp($b['captured_at'], $a['captured_at']));
        $session = $this->db->value('SELECT MAX(analysis_session_id) FROM predictions WHERE match_id = ?', [$matchId]);
        foreach ($groups as $group) {
            foreach ($group['options'] as $side => $option) {
                if ($option['p'] === null) {
                    continue;
                }
                $this->db->run('UPDATE predictions p JOIN market_selections x ON x.id = p.market_selection_id JOIN markets k ON k.id = x.market_id
                    SET p.odds_snapshot_id = ?, p.offered_odds = ?, p.implied_probability = ?, p.fair_market_probability = ?, p.bookmaker_margin = ?, p.expected_value = ?
                    WHERE p.match_id = ? AND p.analysis_session_id = ? AND k.code = ? AND x.code = ? AND p.line_value = ? AND p.odds_snapshot_id IS NULL',
                    [$option['id'], $option['odds'], round(1 / $option['odds'], 8), $option['fair'] === null ? null : round($option['fair'], 8), $group['margin'] === null ? null : round($group['margin'], 8), round($option['ev'], 6),
                        $matchId, $session, $group['market'], $side, $option['line']]);
            }
        }
    }

    /** @param list<array<string, mixed>> $groups @param array<string, mixed>|null $prediction @return list<array<string, mixed>> */
    private function evaluate(array $groups, ?array $prediction): array
    {
        // Marj yalnızca bütün seçenekleri olan takımda hesaplanır.
        foreach ($groups as &$group) {
            $complete = count($group['odds']) === count(self::MARKETS[$group['market']]);
            ['margin' => $group['margin'], 'fair' => $group['fair']] = $complete ? Value::market($group['odds']) : ['margin' => null, 'fair' => []];
        }
        unset($group);
        foreach ($groups as &$group) {
            $oldest = gmdate('Y-m-d H:i:s', strtotime($group['captured_at'] . ' UTC') - self::REFERENCE_HOURS * 3600);
            $same = array_filter($groups, static fn (array $g): bool => $g['market'] === $group['market'] && $g['line'] === $group['line'] && $g['fair'] !== [] && $g['captured_at'] >= $oldest);
            $reference = array_find(self::REFERENCES, static fn (string $code): bool => array_any($same, static fn (array $g): bool => $g['code'] === $code));
            // Şirketin kendi oranı kendisini doğrulayamaz: yabancı oran yoksa piyasa olasılığı da yoktur.
            $market = $reference === null ? [] : array_find($same, static fn (array $g): bool => $g['code'] === $reference)['fair'];
            $group['options'] = [];
            foreach (self::MARKETS[$group['market']] as $side) {
                if (!isset($group['odds'][$side])) {
                    continue;
                }
                $line = $side === 'AWAY' ? 0 - $group['line'] : $group['line'];
                $odds = $group['odds'][$side];
                $model = self::model($prediction, $group['market'], $side, $line);
                $group['options'][$side] = [
                    'id' => $group['ids'][$side], 'line' => $line, 'odds' => $odds, 'fair' => $group['fair'][$side] ?? null, 'market' => $market[$side] ?? null,
                    'p' => $model['win'] ?? null, 'push' => $model['push'] ?? 0.0,
                    'ev' => $model === null ? null : Value::expected($model['win'], $odds, $model['push']),
                    'safe_ev' => $model === null || !isset($market[$side]) ? null : Value::expected(Value::blend($model['win'], $market[$side], $model['push']), $odds, $model['push']),
                ];
            }
        }
        unset($group);
        $groups = array_map(static fn (array $g): array => array_diff_key($g, ['odds' => 0, 'ids' => 0, 'fair' => 0, 'group' => 0]), $groups);
        usort($groups, static fn (array $a, array $b): int => [array_search($a['market'], array_keys(self::MARKETS), true), $a['line'] !== 0.0, !$a['is_manual'], $a['code'] !== IddaaBulletin::SOURCE, $a['code']] <=> [array_search($b['market'], array_keys(self::MARKETS), true), $b['line'] !== 0.0, !$b['is_manual'], $b['code'] !== IddaaBulletin::SOURCE, $b['code']]);
        return $groups;
    }
}
