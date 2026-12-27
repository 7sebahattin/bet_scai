<?php
use App\Services\PerformanceService;

$percent = static fn (float $v): string => '<span class="text-nowrap">' . ($v < 0 ? '-' : '') . '%' . number(abs($v) * 100, 1) . '</span>';
$tone = static fn (?float $v): string => match (true) { $v === null || $v == 0 => '', $v > 0 => 'gain', default => 'loss' };
$verdict = static function (?array $test, int $count, string $than): string {
    if ($count < PerformanceService::ENOUGH || $test === null) {
        return '<strong>Henüz karar verilemez:</strong> en az ' . PerformanceService::ENOUGH . " maç gerekir, şu an $count.";
    }
    if (abs($test['mean']) <= $test['error']) {
        return "Aradaki fark şansla açıklanabilir; model $than kesin olarak iyi veya kötü değil.";
    }
    return $test['mean'] > 0 ? "<strong class=\"gain\">Model $than iyi.</strong> Fark şansla açıklanamayacak kadar büyük." : "<strong class=\"loss\">Model $than kötü.</strong> Fark şansla açıklanamayacak kadar büyük.";
};
$range = static fn (array $r, float $factor, int $decimals, string $sign): string => $r['to'] === INF ? $sign . number($r['from'] * $factor, $decimals) . ' ve üstü' : $sign . number($r['from'] * $factor, $decimals) . ' - ' . $sign . number($r['to'] * $factor, $decimals);
$paper = $report['paper'];
$currency = $bankroll['currency'] ?? 'TRY';
?>
<h1 class="page-title">Performans Analizi</h1>
<?php $path = '/performans'; require __DIR__ . '/../analysis/sports.php'; ?>
<form action="/performans" class="filters mb-4"><?php if ($sport === 'basketbol'): ?><input type="hidden" name="spor" value="basketbol"><?php endif; ?>
    <div><label for="donem">Maçların dönemi</label><select class="form-select" id="donem" name="donem" data-autosubmit><?php foreach ($periods as $value => $name): ?><option value="<?= $value ?>"<?= $value === $days ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></div><noscript><button class="btn btn-quiet">Göster</button></noscript>
</form>
<?php if ($report['markets'] === []): ?>
<section class="panel empty mb-4"><?= icon('performans', 120) ?><h2>Henüz sonuçlanan tahmin yok</h2><p>Yaklaşan maçlar kendiliğinden analiz edilir. Oynanıp sonuçları inince modelin başarısı burada ölçülür. Modelin geçmiş maçlardaki sınavı <a href="/modeller<?= $sport === 'basketbol' ? '?spor=basketbol' : '' ?>">Model Yönetimi</a>'nde.</p></section>
<?php else: ?>
<?php if ($report['matches'] < PerformanceService::ENOUGH): ?><div class="alert alert-warning">Sonuçlanan <?= $report['matches'] ?> maç var. En az <?= PerformanceService::ENOUGH ?> maç birikene kadar bu sayılar büyük ölçüde şanstır.</div><?php endif; ?>
<p>Log Loss ve Brier, söylenen yüzdelerin gerçeğe ne kadar uzak kaldığını ölçer. İkisinde de düşük olan iyidir. Her maçta, başlamadan önceki son tahmin sayılır.</p>
<?php foreach ($report['markets'] as $type => $m) { require __DIR__ . '/market.php'; } ?>
<?php require __DIR__ . '/score.php'; ?>
<?php if (count($report['leagues']) > 1): ?>
<section class="panel mb-4"><h2>Liglere göre maç sonucu</h2><div class="table-responsive"><table class="table compact"><thead><tr><th>Lig</th><th class="num">Maç</th><th class="num">Tuttu</th><th class="num">Log Loss</th><th class="num">Ortalama</th></tr></thead><tbody>
    <?php foreach ($report['leagues'] as $l): ?><tr><td><?= e($l['name']) ?></td><td class="num"><?= $l['count'] ?></td><td class="num"><?= $l['hits'] ?></td><td class="num"><?= number($l['log_loss'], 3) ?></td><td class="num"><?= number($l['base_log_loss'], 3) ?></td></tr><?php endforeach; ?></tbody></table></div>
    <p class="muted mb-0">"Ortalama", hep geçmiş ortalamayı söylemenin Log Loss değeridir. Modelinki bundan düşük olmalı.</p></section>
<?php endif; ?>
<section class="panel mb-4">
    <h2><?= icon('analiz', 44) ?>Değerli görünenler kazandırdı mı?</h2>
    <p class="muted">Kâğıt üzerinde bir denemedir, gerçek bahis değildir: her maç ve markette değeri en yüksek seçeneğe 1 birim yatırılmış sayılır.</p>
    <?php if ($paper['value']['count'] === 0): ?><p class="mb-0">Oranı bilinen ve değeri artıda olan sonuçlanmış tahmin yok. Maç sayfasından oran girince veya Veri Kaynakları'na oran anahtarı ekleyince burası dolar.</p>
    <?php else: ?>
    <div class="table-responsive"><table class="table compact"><thead><tr><th>Seçim</th><th class="num">Bahis</th><th class="num">Kazanan</th><th class="num">Net birim</th><th class="num">Getiri</th></tr></thead><tbody>
        <?php foreach (['value' => 'Değer artıda', 'careful' => 'Temkinli değer de artıda'] as $key => $name): $r = $paper[$key]; ?><tr><td><strong><?= $name ?></strong></td><td class="num"><?= $r['count'] ?></td><td class="num"><?= $r['won'] ?></td><td class="num <?= $tone($r['profit']) ?>"><?= number($r['profit'], 2) ?></td><td class="num"><?= $r['roi'] === null ? '-' : $percent($r['roi']) ?></td></tr><?php endforeach; ?>
        <?php foreach ($paper['odds'] as $r): ?><tr><td>Oran <?= $range($r, 1, 2, '') ?></td><td class="num"><?= $r['count'] ?></td><td class="num"><?= $r['won'] ?></td><td class="num <?= $tone($r['profit']) ?>"><?= number($r['profit'], 2) ?></td><td class="num"><?= $percent($r['roi']) ?></td></tr><?php endforeach; ?>
        <?php foreach ($paper['values'] as $r): ?><tr><td>Değer <?= $range($r, 100, 0, '%') ?></td><td class="num"><?= $r['count'] ?></td><td class="num"><?= $r['won'] ?></td><td class="num <?= $tone($r['profit']) ?>"><?= number($r['profit'], 2) ?></td><td class="num"><?= $percent($r['roi']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <p class="mb-0"><?php $r = $paper['value']; if ($r['count'] < PerformanceService::ENOUGH || $r['error'] === null): ?>Bu kadar az bahiste getiri neredeyse tamamen şanstır. Aralık satırlarına bakarak kural çıkarmayın.<?php else: ?>Şansın payı hesaba katılınca gerçek getiri büyük olasılıkla <?= $percent($r['roi'] - $r['error']) ?> ile <?= $percent($r['roi'] + $r['error']) ?> arasındadır.<?php endif; ?></p>
    <?php endif; ?>
</section>
<?php endif; ?>
<section class="panel">
    <h2><?= icon('bahisler', 44) ?>Gerçek bahisleriniz</h2>
    <p class="muted">Futbol ve NBA birlikte, bütün dönemler. Yukarıdaki tahmin sayılarına karışmaz.</p>
    <?php if ($bets['count'] === 0): ?><p class="mb-0">Sonuçlanan gerçek bahis yok. <a href="/bahisler">Gerçek Bahislerim'i aç</a></p>
    <?php else: ?>
    <p><?= $bets['count'] ?> bahsin <?= $bets['won'] ?> tanesi kazandı. Net <strong class="<?= $tone($bets['profit']) ?>"><?= e(money($bets['profit'], $currency)) ?></strong>, getiri (ROI) <strong class="<?= $tone($bets['roi']) ?>"><?= $percent($bets['roi']) ?></strong>.<?= $bets['count'] < 30 || $bets['error'] === null ? ' Bu kadar az bahiste sonuç neredeyse tamamen şanstır.' : ' Gerçek getiri büyük olasılıkla ' . $percent($bets['roi'] - $bets['error']) . ' ile ' . $percent($bets['roi'] + $bets['error']) . ' arasındadır.' ?></p>
    <?php endif; ?>
    <?php if ($closing['count'] > 0): ?><p class="mb-0"><strong>Aldığınız oranlar iyi miydi?</strong> Maç öncesi son piyasa oranına göre ortalama avantajınız (CLV) <strong class="<?= $tone($closing['mean']) ?>"><?= $percent($closing['mean']) ?></strong>, <?= $closing['count'] ?> bahiste. Sürekli artıda olması, kısa dönem kazancından daha güvenilir bir işarettir. Son oran, maçtan önce kaydedilen en son orandır.</p>
    <?php elseif ($bets['count'] > 0): ?><p class="muted mb-0">Bahislerinizin maç öncesi piyasa oranı kayıtlı olmadığı için aldığınız oranın iyi olup olmadığı ölçülemedi.</p><?php endif; ?>
</section>
