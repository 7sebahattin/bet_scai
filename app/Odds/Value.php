<?php
declare(strict_types=1);

namespace App\Odds;

/** Oran, marj ve beklenen değer hesapları. */
final class Value
{
    /**
     * Aynı şirketin aynı anda verdiği karşılıklı oranlardan marj ve marjsız olasılık (üs yöntemi): (1/oran)^k, toplamları 1 olacak k ile.
     * Şirketler düşük ihtimalli seçeneğe daha çok marj koyar; orantılı bölmek o seçenekleri olduğundan olası gösterirdi.
     *
     * @param array<string, float> $odds
     * @return array{margin: float, fair: array<string, float>}
     */
    public static function market(array $odds): array
    {
        $implied = array_map(static fn (float $o): float => 1 / $o, $odds);
        $sum = array_sum($implied);
        $powers = static fn (float $k): array => array_map(static fn (float $p): float => $p ** $k, $implied);
        // Toplam, k büyüdükçe azalır; 1 olduğu yer ikiye bölerek bulunur.
        for ($low = 0.0, $high = 1.0; $high < 1e6 && array_sum($powers($high)) > 1; $high *= 2) {
            $low = $high;
        }
        for ($step = 0; $step < 60; $step++) {
            $middle = ($low + $high) / 2;
            array_sum($powers($middle)) > 1 ? $low = $middle : $high = $middle;
        }
        $fair = $powers($high);
        $total = array_sum($fair);
        return ['margin' => $sum - 1, 'fair' => array_map(static fn (float $p): float => $p / $total, $fair)];
    }

    /** 1 birimlik bahsin ortalama getirisi. İade olasılığı yoksa p x oran - 1. */
    public static function expected(float $probability, float $odds, float $push = 0.0): float
    {
        return $probability * $odds + $push - 1;
    }

    /** Model ile piyasanın ortalaması. Piyasa olasılığı iadeyi saymaz; modelin iade payı kadar küçültülür. */
    public static function blend(float $model, float $market, float $push = 0.0): float
    {
        return ($model + $market * (1 - $push)) / 2;
    }

    /** @return string won, lost veya void */
    public static function outcome(string $code, float $line, int $home, int $away): string
    {
        $difference = match ($code) {
            '1X2:HOME' => $home > $away ? 1 : -1,
            '1X2:DRAW' => $home === $away ? 1 : -1,
            '1X2:AWAY' => $away > $home ? 1 : -1,
            'BTTS:YES' => $home > 0 && $away > 0 ? 1 : -1,
            'BTTS:NO' => $home > 0 && $away > 0 ? -1 : 1,
            'HANDICAP:HOME' => $home + $line - $away,
            'HANDICAP:AWAY' => $away + $line - $home,
            'TOTAL:OVER' => $home + $away - $line,
            'TOTAL:UNDER' => $line - $home - $away,
        };
        return match ($difference <=> 0) { 1 => 'won', -1 => 'lost', default => 'void' };
    }
}
