<?php
/** Beklenen: $prediction, $match. Maçın kayıtlı tahmini ve dayanağı. */
$row = $prediction;
$market = '';
$minimum = 0;
$fair = true;
$f = $prediction['features'];
$percent = static fn (?float $p): string => $p === null ? '-' : '%' . number($p * 100, 0);
$difference = static fn (float $v): string => ($v >= 1 ? '%' . number(($v - 1) * 100, 0) . ' fazla' : '%' . number((1 - $v) * 100, 0) . ' az');
$form = static fn (?array $s): string => $s === null ? '-' : number($s['points']) . ' puan, ' . number($s['scored'], 1) . ' - ' . number($s['conceded'], 1) . ' gol';
$rest = static fn (?int $d): string => $d === null ? '-' : ($d > 30 ? '30 günden çok' : $d . ' gün');
$warnings = [];
if ($f['missing_results'] > 0) {
    $warnings[] = 'Bu takımların ' . (int) $f['missing_results'] . ' maç sonucu tahmin anında eksikti.';
}
foreach (['home', 'away'] as $i => $side) {
    if ($f['teams'][$i]['known'] < 10) {
        $warnings[] = $match[$side] . ' için yalnızca ' . (int) $f['teams'][$i]['known'] . ' geçmiş maç var.';
    }
}
$warnings[] = 'Sakatlık, kadro, xG ve kupa maçları modele dahil değil.';
?>
<section class="panel mb-4">
    <h2><?= icon('tahminler', 44) ?>Model tahmini</h2>
    <?php require __DIR__ . '/../analysis/bar.php'; require __DIR__ . '/../analysis/options.php'; ?>
    <?php if ($prediction['score'] !== null): $s = $prediction['score']; ?>
    <p class="guess-big"><?= e($match['home']) ?> <b><?= $s['home'] ?> - <?= $s['away'] ?></b> <?= e($match['away']) ?></p>
    <p class="muted text-center">Skor tahmini, en olası maç sonucunun içinden seçilir. Tam tutma olasılığı yalnızca <?= $percent($s['probability']) ?>.</p>
    <?php $top = array_slice($s['scores'], 0, 5); else: $top = $f['scores']; endif; ?>
    <p class="mt-3">Gol beklentisi <strong><?= number($f['goals'][0]) ?> - <?= number($f['goals'][1]) ?></strong>. Bütün skorların en olasıları: <?= e(implode(', ', array_map(static fn (string $score, float $p): string => str_replace('-', "\u{a0}-\u{a0}", $score) . "\u{a0}(" . $percent($p) . ')', array_keys($top), $top))) ?>.</p>
    <details class="more"><summary>Neden bu tahmin?</summary>
    <div class="row g-4 mt-1">
        <div class="col-xl-7"><h3 class="mt-0">Takımların durumu</h3>
            <div class="table-responsive"><table class="table">
                <thead><tr><th></th><th class="num"><?= e($match['home']) ?></th><th class="num"><?= e($match['away']) ?></th></tr></thead>
                <tbody>
                <?php foreach ([
                    'Güç puanı (Elo)' => array_map(static fn (float|int $v): string => number($v, 0), $f['elo']),
                    'Lig ortalamasına göre attığı' => array_map($difference, $f['attack']),
                    'Lig ortalamasına göre yediği' => array_map($difference, $f['defence']),
                    'Son 5 maç ortalaması' => [$form($f['teams'][0]['last5']), $form($f['teams'][1]['last5'])],
                    'Son 10 maç ortalaması' => [$form($f['teams'][0]['last10']), $form($f['teams'][1]['last10'])],
                    'İç saha / deplasman, son 10' => [$form($f['teams'][0]['venue']), $form($f['teams'][1]['venue'])],
                    'Son lig maçından bu yana' => [$rest($f['teams'][0]['rest_days']), $rest($f['teams'][1]['rest_days'])],
                    'Aralarındaki ' . (int) $f['meetings']['played'] . ' maçta kazandığı' => [(int) $f['meetings']['home'], (int) $f['meetings']['away']],
                ] as $name => $values): ?><tr><td><?= e($name) ?></td><td class="num"><?= e($values[0]) ?></td><td class="num"><?= e($values[1]) ?></td></tr><?php endforeach; ?>
                </tbody></table></div>
            <p class="muted mt-2 mb-0">Olasılıklar ilk üç satırdan hesaplanır. Form, dinlenme ve aralarındaki maçlar bilgi içindir.</p>
        </div>
        <div class="col-xl-5"><h3 class="mt-0">Modeller ne diyor?</h3>
            <div class="table-responsive"><table class="table">
                <thead><tr><th></th><th class="num">1</th><th class="num">X</th><th class="num">2</th><th class="num">2.5 Üst</th></tr></thead>
                <tbody><?php foreach (['poisson' => 'Poisson', 'dixon_coles' => 'Dixon-Coles', 'elo' => 'Elo'] as $key => $name): $m = $f['models'][$key]; ?><tr><td><?= $name ?></td><?php foreach ($m['result'] as $p): ?><td class="num"><?= $percent($p) ?></td><?php endforeach; ?><td class="num"><?= $percent($m['over']) ?></td></tr><?php endforeach; ?>
                <tr><td><strong>Birleşik</strong></td><?php foreach (['p_home', 'p_draw', 'p_away', 'p_over'] as $key): ?><td class="num"><strong><?= $percent((float) $prediction[$key]) ?></strong></td><?php endforeach; ?></tr></tbody></table></div>
            <p class="muted mt-2">Birleşik tahmin Dixon-Coles ve Elo'nun ortalamasıdır. Poisson karşılaştırma için gösterilir. Elo toplam gol tahmini vermez.</p>
            <p class="muted mb-0"><?= e(local_time($prediction['created_at'])) ?> itibarıyla bilinen <?= number($f['league_matches'], 0) ?> lig maçıyla hesaplandı. Model <?= e($prediction['version']) ?>, kaynak: <?= e($prediction['source']['sources']) ?>.</p>
        </div>
    </div>
    </details>
    <ul class="files"><?php foreach ($warnings as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul>
</section>
