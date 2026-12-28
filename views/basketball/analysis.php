<?php
$shown = array_filter($predictions, static fn (array $p): bool => 100 * max($p['features']['home_win'], 1 - $p['features']['home_win']) >= $minimum);
$confidence = ['low' => 'Güven düşük', 'medium' => 'Güven orta', 'high' => 'Güven yüksek'];
$test = $evaluations['HANDICAP'] ?? null;
$totals = $evaluations['TOTAL'] ?? null;
?>
<h1 class="page-title">Günlük Analiz</h1>
<?php $path = '/gunluk-analiz'; $sport = 'basketbol'; require __DIR__ . '/../analysis/sports.php'; ?>
<?php if (!$hasKey): ?><div class="alert alert-warning">NBA verileri için ücretsiz bir anahtar gerekiyor. <a href="/veri-kaynaklari#nba">Anahtarı Veri Kaynakları'na girin</a>, maçlar kendiliğinden iner.</div>
<?php elseif ($waiting > 0): ?><div class="alert alert-warning">Oynanmış <?= (int) $waiting ?> NBA maçının sonucu henüz inmemiş. İnince analizi yeniden başlatın.</div><?php endif; ?>
<?php if ($days !== []): ?>
<nav class="tabs days" aria-label="Maç günleri">
    <?php foreach ($days as $day => $count): $text = explode(' ', long_date($day)); ?><a href="/gunluk-analiz?spor=basketbol&amp;tarih=<?= e($day) ?>"<?= $day === $date ? ' aria-current="page"' : '' ?>><b><?= e($text[0] . ' ' . $text[1]) ?></b><span><?= e($text[3]) ?>, <?= (int) $count ?> maç</span></a><?php endforeach; ?>
</nav>
<?php endif; ?>
<details class="panel fold mb-4"<?= $predictions === [] ? ' open' : '' ?>><summary>Başka gün seç ya da yeniden analiz et</summary>
    <form method="post" action="/gunluk-analiz" class="filters"><?= csrf_field() ?><input type="hidden" name="spor" value="basketbol">
        <div><label for="tarih">Maç gecesi</label><input class="form-control" type="date" id="tarih" name="tarih" value="<?= e($date) ?>" required></div>
        <div><label for="olasilik">Favorinin en az olasılığı</label><select class="form-select" id="olasilik" name="olasilik"><?php foreach ($minimums as $value): ?><option value="<?= $value ?>"<?= $value === $minimum ? ' selected' : '' ?>><?= $value === 0 ? 'Sınır yok' : '%' . $value ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-main">Analizi başlat</button>
    </form>
    <p class="muted mt-3 mb-0">Tarih ABD'ye göredir; maçların çoğu Türkiye saatiyle ertesi sabaha karşı oynanır.</p>
</details>
<section class="panel mb-4">
    <h2><?= icon('basketbol', 44) ?><?= e(long_date($date)) ?> gecesi</h2>
    <?php if ($matches === []): ?>
        <p class="muted">Bu gece NBA maçı yok.</p>
    <?php elseif ($predictions === []): ?>
        <p>Bu gece <?= count($matches) ?> maç var, henüz analiz edilmedi.</p>
        <?php $rows = $matches; require __DIR__ . '/match_list.php'; ?>
    <?php elseif ($shown === []): ?>
        <p class="muted">Bu filtreye uyan tahmin yok. En az olasılığı düşürün.</p>
    <?php else: ?>
        <p class="muted">Karar her maçın altında yazar. Yüzde, modele göre kazanma ihtimalidir; en yüksek yüzde oynanacak bahis demek değildir, oranın da yeterli olması gerekir.</p>
        <?php foreach ($shown as $row): $f = $row['features']; ?>
        <article class="pick">
            <a class="pick-match" href="/basketbol/mac?id=<?= (int) $row['id'] ?>"><strong><?= e($row['home']) ?> - <?= e($row['away']) ?></strong>
                <span class="muted"><?= $row['kickoff_at'] !== null ? e(local_time($row['kickoff_at'], 'd.m H:i')) : '' ?><?= $row['status'] === 'finished' ? ', sonuç ' . (int) $row['home_score'] . ' - ' . (int) $row['away_score'] : '' ?></span><?php require __DIR__ . '/../analysis/score.php'; ?></a>
            <?php require __DIR__ . '/pick.php'; ?>
            <span class="confidence <?= e($row['confidence']) ?>"><?= $confidence[$row['confidence']] ?></span>
            <?php if (isset($decisions[(int) $row['id']])) { $decision = $decisions[(int) $row['id']]; require __DIR__ . '/../analysis/decision.php'; } ?>
        </article>
        <?php endforeach; ?>
        <?php if (count($predictions) < count($matches)): ?><p class="muted mt-3 mb-0"><?= count($matches) - count($predictions) ?> maç analiz edilmemiş.</p><?php endif; ?>
    <?php endif; ?>
</section>
<?php if ($test !== null && $totals !== null): ?>
<section class="panel">
    <h2><?= icon('performans', 44) ?>Bu tahminlere ne kadar güvenilir?</h2>
    <div class="row g-4">
        <div class="col-lg-6">
            <p>Model <?= e($version['version']) ?>, <?= e(date('d.m.Y', (int) strtotime($test['test_from']))) ?> - <?= e(date('d.m.Y', (int) strtotime($test['test_to']))) ?> arasındaki <?= number($test['sample_size'], 0) ?> maçta sınandı. Her maç yalnızca o günden önceki sonuçlarla tahmin edildi.</p>
            <p>Tabloda ilk iki sütun birbirine ne kadar yakınsa kazanma yüzdeleri o kadar doğrudur. Tek maçta sapma büyüktür: beklenen farkın tipik hatası <?= number($test['calibration']['error'], 1) ?> sayı.</p>
            <p>Toplam sayı tahminleri zayıf: lig ortalamasını kullanmaktan yalnızca biraz daha iyi.</p>
            <p class="muted mb-0">Model sakatlıkları ve oynamayacak yıldızları bilmiyor. NBA'de bu bilgi maçı değiştirir; bahis şirketleri bunu oranlara yansıtır.</p>
        </div>
        <div class="col-lg-6"><div class="table-responsive"><table class="table">
            <thead><tr><th>Kazanma için modelin dediği</th><th class="num">Gerçekleşen</th><th class="num">Tahmin sayısı</th></tr></thead>
            <tbody><?php foreach ($test['calibration']['bins'] as $bin): if ($bin['count'] >= 30): ?><tr><td>%<?= number($bin['predicted'] * 100, 0) ?></td><td class="num">%<?= number($bin['actual'] * 100, 0) ?></td><td class="num"><?= number($bin['count'], 0) ?></td></tr><?php endif; endforeach; ?></tbody>
        </table></div></div>
    </div>
</section>
<?php endif; ?>
