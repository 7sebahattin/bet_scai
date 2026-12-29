<?php
declare(strict_types=1);

namespace App\Odds;

/** Bir maç için tek ve açık karar: oynanabilir mi, değilse neden. Bütün ekranlar ve sanal kasalar bu kuralı kullanır. */
final class Decision
{
    /** Oran kaynakları. "iddaa" elle yazılan oranı da kapsar, "piyasa" yabancı sitelerin ortalamasıdır. */
    public const SOURCES = ['iddaa' => 'iddaa', 'piyasa' => 'Yurt dışı'];
    /** Yalnızca izlenen marketler: oranı ve tahmini kaydedilir, bahis önerilmez. KG sınavı docs/FUTBOL_MODELI.md içinde. */
    public const WATCHED = ['BTTS'];
    /** İki iddaa okuması arasında en çok 14 saat geçer (gece 22.22, öğlen 12.20); bundan eski oranla karar verilmez. */
    private const FRESH_HOURS = 16;

    /** Seçenek hem modele hem model ile piyasanın ortasına göre artıda olmalı. Verisi az olan maçta modele güvenilmez. */
    public static function plays(array $option, string $confidence): bool
    {
        return $confidence !== 'low' && (self::value($option) ?? 0) > 0;
    }

    /** İki hesabın düşük olanı: 1 birimlik bahsin ortalama getirisi. Model ya da bağımsız piyasa olasılığı yoksa null. */
    public static function value(array $option): ?float
    {
        return $option['ev'] === null || $option['safe_ev'] === null ? null : min($option['ev'], $option['safe_ev']);
    }

    /** Bahsin değerli olması için gereken en düşük oran, yukarı yuvarlanmış. */
    public static function needed(array $option): ?float
    {
        if ($option['p'] === null || $option['market'] === null) {
            return null;
        }
        $probability = min($option['p'], Value::blend($option['p'], $option['market'], $option['push']));
        return $probability <= 0 ? null : ceil(round(100 * (1 - $option['push']) / $probability, 6)) / 100;
    }

    /**
     * Kaynağın geçerli oran takımları. Elle yazılan oran, aynı marketteki iddaa oranının yerine geçer; kazanan (0 çizgisi) ile handikap ayrı marketlerdir.
     *
     * @param list<array<string, mixed>> $groups OddsBook::read çıktısından bir maç
     * @return list<array<string, mixed>>
     */
    public static function groups(array $groups, string $source, string $since = ''): array
    {
        $groups = array_values(array_filter($groups, static fn (array $g): bool => $g['captured_at'] >= $since && !in_array($g['market'], self::WATCHED, true)));
        if ($source === 'piyasa') {
            return array_values(array_filter($groups, static fn (array $g): bool => $g['code'] === 'AVG'));
        }
        return array_values(array_filter($groups, static fn (array $g): bool => $g['is_manual'] || ($g['code'] === IddaaBulletin::SOURCE
            && !array_any($groups, static fn (array $m): bool => $m['is_manual'] && $m['market'] === $g['market'] && ($m['line'] === 0.0) === ($g['line'] === 0.0)))));
    }

    /**
     * @param list<array<string, mixed>> $groups OddsBook::read çıktısından bir maç
     * @return array{state: string, source: string, option: ?array<string, mixed>} state: play (oynanabilir), skip (oran yetersiz), weak (verisi az), alone (oran var, karşılaştırılacak güncel yabancı oran yok), none (oran ya da tahmin yok).
     *     option: oynanacak seçenek; oynanmıyorsa sınıra en yakın olan
     */
    public static function make(array $groups, string $confidence, string $source, ?int $freshHours = null): array
    {
        $best = null;
        $priced = false;
        foreach (self::groups($groups, $source, gmdate('Y-m-d H:i:s', time() - ($freshHours ?? self::FRESH_HOURS) * 3600)) as $group) {
            foreach ($group['options'] as $side => $o) {
                $priced = $priced || $o['ev'] !== null;
                $value = self::value($o);
                if ($value !== null && ($best === null || $value > $best['value'])) {
                    $best = $o + ['value' => $value, 'needed' => self::needed($o), 'side' => $side, 'market_code' => $group['market'], 'is_manual' => $group['is_manual'], 'captured_at' => $group['captured_at']];
                }
            }
        }
        $state = match (true) { !$priced => 'none', $confidence === 'low' => 'weak', $best === null => 'alone', $best['value'] > 0 => 'play', default => 'skip' };
        return ['state' => $state, 'source' => $source, 'option' => $best];
    }
}
