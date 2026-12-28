<?php
$shown = array_filter($predictions, static function (array $p) use ($market, $minimum): bool {
    $keys = match ($market) { 'sonuc' => ['home', 'draw', 'away'], 'toplam' => ['over', 'under'], default => ['home', 'draw', 'away', 'over', 'under'] };
    return max(array_map(static fn (string $k): float => 100 * (float) $p['p_' . $k], $keys)) >= $minimum;
});
$confidence = ['low' => 'Güven düşük', 'medium' => 'Güven orta', 'high' => 'Güven yüksek'];
$result = $evaluations['1X2'] ?? null;
?>
<h1 class="page-title">Günlük Analiz</h1>
<?php $path = '/gunluk-analiz'; $sport = 'futbol'; require __DIR__ . '/sports.php'; ?>
<?php if ($waiting > 0): ?><div class="alert alert-warning">Oynanmış <?= (int) $waiting ?> maçın sonucu henüz inmemiş. Tahminlerin güncel olması için önce <a href="/veri-kaynaklari">verileri güncelleyin</a>.</div><?php endif; ?>
<?php if ($days !== []): ?>
<nav class="tabs days" aria-label="Maç günleri">
    <?php foreach ($days as $day => $count): $text = explode(' ', long_date($day)); ?><a href="/gunluk-analiz?tarih=<?= e($day) ?>"<?= $day === $date ? ' aria-current="page"' : '' ?>><b><?= e($text[0] . ' ' . $text[1]) ?></b><span><?= e($text[3]) ?>, <?= (int) $count ?> maç</span></a><?php endforeach; ?>
</nav>
<?php endif; ?>
<details class="panel fold mb-4"<?= $predictions === [] ? ' open' : '' ?>><summary>Başka gün seç ya da yeniden analiz et</summary>
    <form method="post" action="/gunluk-analiz" class="filters"><?= csrf_field() ?>
        <div><label for="tarih">Tarih</label><input class="form-control" type="date" id="tarih" name="tarih" value="<?= e($date) ?>" required></div>
        <fieldset><legend>Ligler</legend><?php foreach ($allLeagues as $code => $name): ?><label class="check"><input type="checkbox" name="lig_<?= e($code) ?>" value="1"<?= in_array($code, $leagues, true) ? ' checked' : '' ?>><?= e($name) ?></label><?php endforeach; ?></fieldset>
        <div><label for="pazar">Market</label><select class="form-select" id="pazar" name="pazar"><?php foreach ($markets as $key => $name): ?><option value="<?= e($key) ?>"<?= $key === $market ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></div>
        <div><label for="olasilik">En az olasılık</label><select class="form-select" id="olasilik" name="olasilik"><?php foreach ($minimums as $value): ?><option value="<?= $value ?>"<?= $value === $minimum ? ' selected' : '' ?>><?= $value === 0 ? 'Sınır yok' : '%' . $value ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-main">Analizi başlat</button>
    </form>
</details>
<section class="panel mb-4">
    <h2><?= icon('analiz', 44) ?><?= e(long_date($date)) ?></h2>
    <?php if ($matches === []): ?>
        <p class="muted">Seçtiğiniz liglerde bu gün maç yok.</p>
    <?php elseif ($predictions === []): ?>
        <p>Bu günde <?= count($matches) ?> maç var, henüz analiz edilmedi.</p>
        <?php $rows = $matches; require __DIR__ . '/../football/match_list.php'; ?>
    <?php elseif ($shown === []): ?>
        <p class="muted">Bu filtrelere uyan tahmin yok. En az olasılığı düşürüp analizi yeniden başlatabilirsiniz.</p>
    <?php else: ?>
        <p class="muted">Karar her maçın altında yazar. Yüzde, modele göre tutma ihtimalidir; en yüksek yüzde oynanacak bahis demek değildir, oranın da yeterli olması gerekir.</p>
        <?php foreach ($shown as $row): ?>
        <article class="pick">
            <a class="pick-match" href="/futbol/mac?id=<?= (int) $row['id'] ?>"><strong><?= e($row['home']) ?> - <?= e($row['away']) ?></strong>
                <span class="muted"><?= $row['kickoff_at'] !== null ? e(local_time($row['kickoff_at'], 'H:i')) . ', ' : '' ?><?= e($row['league']) ?><?= $row['status'] === 'finished' ? ', sonuç ' . (int) $row['home_score'] . ' - ' . (int) $row['away_score'] : '' ?></span><?php require __DIR__ . '/score.php'; ?></a>
            <?php if ($market !== 'toplam') { require __DIR__ . '/bar.php'; } ?>
            <?php require __DIR__ . '/options.php'; ?>
            <span class="confidence <?= e($row['confidence']) ?>"><?= $confidence[$row['confidence']] ?></span>
            <?php if (isset($decisions[(int) $row['id']])) { $decision = $decisions[(int) $row['id']]; require __DIR__ . '/decision.php'; } ?>
        </article>
        <?php endforeach; ?>
        <?php if (count($predictions) < count($matches)): ?><p class="muted mt-3 mb-0"><?= count($matches) - count($predictions) ?> maç analiz edilmemiş.</p><?php endif; ?>
    <?php endif; ?>
</section>
<?php if ($result !== null): ?>
<section class="panel">
    <h2><?= icon('performans', 44) ?>Bu tahminlere ne kadar güvenilir?</h2>
    <div class="row g-4">
        <div class="col-lg-6">
            <p>Model <?= e($version['version']) ?>, <?= e(date('d.m.Y', (int) strtotime($result['test_from']))) ?> - <?= e(date('d.m.Y', (int) strtotime($result['test_to']))) ?> arasındaki <?= number($result['sample_size'], 0) ?> maçta sınandı. Her maç yalnızca o günden önceki sonuçlarla tahmin edildi.</p>
            <p>Tabloda ilk iki sütun birbirine ne kadar yakınsa model o kadar dürüsttür.</p>
            <p>Bahis şirketlerinin maç öncesi oranları, ilk sürümün sınavında modelden daha isabetliydi. Model sakatlık, kadro ve cezalıları bilmiyor. Tek başına kazanç sağlaması beklenmemeli.</p>
            <p class="muted mb-0">2.5 Alt / Üst tahminleri daha zayıf: geçmiş ortalamayı kullanmaktan yalnızca biraz daha iyi.</p>
        </div>
        <div class="col-lg-6"><div class="table-responsive"><table class="table">
            <thead><tr><th>MS 1 / X / 2 için modelin dediği</th><th class="num">Gerçekleşen</th><th class="num">Tahmin sayısı</th></tr></thead>
            <tbody><?php foreach ($result['calibration']['bins'] as $bin): if ($bin['count'] >= 30): ?><tr><td>%<?= number($bin['predicted'] * 100, 0) ?></td><td class="num">%<?= number($bin['actual'] * 100, 0) ?></td><td class="num"><?= number($bin['count'], 0) ?></td></tr><?php endif; endforeach; ?></tbody>
        </table></div></div>
    </div>
</section>
<?php endif; ?>
