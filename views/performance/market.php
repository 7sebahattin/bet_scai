<?php
/** Beklenen: $type, $m (PerformanceService::market), $verdict, $few */
$chart = array_map(static fn (array $b): array => [round($b['predicted'] * 100, 1), round($b['actual'] * 100, 1), $b['count']], $m['calibration']);
?>
<section class="panel mb-4">
    <h2><?= e($m['name']) ?></h2>
    <p><?= $m['count'] ?> maçın <?= $m['hits'] ?> tanesinde modelin en olası gördüğü sonuç çıktı. Modelin kendi beklentisi <?= number($m['expected'], 1) ?> idi.</p>
    <div class="row g-4">
        <div class="col-lg-6">
            <h3 class="mt-0">Model neye göre iyi?</h3>
            <table class="table compact">
                <thead><tr><th>Yöntem</th><th class="num">Log Loss</th><th class="num">Brier</th></tr></thead>
                <tbody>
                    <tr><td><strong>Model</strong></td><td class="num"><strong><?= number($m['log_loss'], 3) ?></strong></td><td class="num"><strong><?= number($m['brier'], 3) ?></strong></td></tr>
                    <tr><td>Hep geçmiş ortalamayı söylemek</td><td class="num"><?= number($m['base_log_loss'], 3) ?></td><td class="num"><?= number($m['base_brier'], 3) ?></td></tr>
                </tbody>
            </table>
            <p><?= $verdict($m['against_base'], $m['count'], 'geçmiş ortalamadan') ?></p>
            <?php if ($m['priced'] > 0): ?>
            <h3>Bahis piyasasına karşı</h3>
            <p>Maç öncesi oranı bilinen <?= $m['priced'] ?> maçta Log Loss: model <strong><?= number($m['priced_log_loss'], 3) ?></strong>, piyasa <strong><?= number($m['market_log_loss'], 3) ?></strong>. <?= $verdict($m['against_market'], $m['priced'], 'piyasadan') ?></p>
            <?php else: ?><p class="muted mb-0">Bu maçların maç öncesi piyasa oranı kayıtlı olmadığı için piyasayla karşılaştırılamadı.</p><?php endif; ?>
        </div>
        <div class="col-lg-6">
            <h3 class="mt-0">Yüzdeler gerçekleşenle uyuşuyor mu?</h3>
            <div class="chart"><canvas data-calibration="<?= e(json_encode($chart)) ?>" role="img" aria-label="Modelin söylediği yüzde ile gerçekleşen yüzde, değerler aşağıdaki tabloda"></canvas></div>
            <p class="muted small mt-2 mb-2">Noktalar kesikli çizgiye ne kadar yakınsa yüzdeler o kadar doğrudur. Büyük nokta daha çok tahmin demektir.</p>
            <details><summary>Tablo olarak göster</summary><table class="table compact"><thead><tr><th>Modelin dediği</th><th class="num">Gerçekleşen</th><th class="num">Tahmin sayısı</th></tr></thead><tbody>
                <?php foreach ($m['calibration'] as $b): ?><tr><td>%<?= number($b['predicted'] * 100, 0) ?></td><td class="num">%<?= number($b['actual'] * 100, 0) ?></td><td class="num"><?= $b['count'] ?></td></tr><?php endforeach; ?></tbody></table></details>
        </div>
    </div>
</section>
