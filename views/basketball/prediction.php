<?php
use App\Prediction\NbaModel;

/** Beklenen: $prediction, $match, $lines (denenen çizgiler). */
$row = $prediction;
$fair = true;
$f = $prediction['features'];
$signed = static fn (float $v, int $d = 1): string => ($v > 0 ? '+' : '') . number($v, $d);
$form = static fn (?array $s): string => $s === null ? '-' : "{$s['won']} galibiyet, " . number($s['scored'], 0) . ' - ' . number($s['conceded'], 0);
$option = static function (array $p, string $key) use ($signed): string {
    $odds = NbaModel::fairOdds($p[$key], $p['push']);
    return '%' . number($p[$key] * 100, 0) . '<small>' . ($odds > 100 ? '100+' : number($odds)) . '</small>';
};
$plain = static fn (float $v): string => number($v, floor($v) === $v ? 0 : 1);
$low = $f['margin'] - $f['sd_margin'];
$high = $f['margin'] + $f['sd_margin'];
$name = static fn (float $m): string => $m >= 0 ? $match['home'] : $match['away'];
$warnings = [];
if ($f['missing_results'] > 0) {
    $warnings[] = 'Bu takımların ' . (int) $f['missing_results'] . ' maç sonucu tahmin anında eksikti.';
}
foreach (['home', 'away'] as $i => $side) {
    if ($f['teams'][$i]['season'] < 15) {
        $warnings[] = $match[$side] . ' bu sezon henüz ' . (int) $f['teams'][$i]['season'] . ' maç oynamış.';
    }
}
$warnings[] = 'Sakatlıklar ve oynamayacak oyuncular modele dahil değil. Bahisten önce kadro haberlerine bakın.';
?>
<section class="panel mb-4" id="tahmin">
    <h2><?= icon('tahminler', 44) ?>Model tahmini</h2>
    <?php require __DIR__ . '/pick.php'; ?>
    <?php if ($prediction['score'] !== null): $s = $prediction['score']; ?>
    <p class="guess-big"><?= e($match['home']) ?> <b><?= $s['home'] ?> - <?= $s['away'] ?></b> <?= e($match['away']) ?></p>
    <p class="muted text-center">Skor tahmini. İki takımın da bunun en çok 5 sayı uzağında kalma olasılığı %<?= number($s['probability'] * 100, 0) ?>.</p>
    <?php else: ?><p class="mt-3">Beklenen skor yaklaşık <strong><?= number($f['points'][0], 0) ?> - <?= number($f['points'][1], 0) ?></strong>.</p><?php endif; ?>
    <p class="mt-3">Böyle üç maçın ikisinde sonuç, <?= e($name($low)) ?> <?= number(abs($low), 0) ?> farkla kazanır ile <?= e($name($high)) ?> <?= number(abs($high), 0) ?> farkla kazanır arasında kalır.</p>
    <details class="more"<?= $custom ? ' open' : '' ?>><summary>Kendi çizginizi deneyin</summary>
    <p class="muted">Bahis sitesindeki handikap ve toplam sayı çizgisini yazın. Yüzdenin altındaki sayı, modele göre gereken en az orandır.</p>
    <form action="/basketbol/mac#tahmin" class="filters"><input type="hidden" name="id" value="<?= (int) $match['id'] ?>">
        <div><label for="handikap"><?= e($match['home']) ?> handikabı</label><input class="form-control" id="handikap" name="handikap" inputmode="text" value="<?= e(($lines['handicap'] > 0 ? '+' : '') . $plain($lines['handicap'])) ?>"></div>
        <div><label for="toplam">Toplam sayı</label><input class="form-control" id="toplam" name="toplam" inputmode="decimal" value="<?= e($plain($lines['total'])) ?>"></div>
        <button class="btn btn-main">Hesapla</button>
    </form>
    <dl class="options two mt-3">
        <div><dt><?= e($match['home']) ?> <?= e(($lines['handicap'] > 0 ? '+' : '') . $plain($lines['handicap'])) ?></dt><dd><?= $option($lines['spread'], 'win') ?></dd></div>
        <div><dt><?= e($match['away']) ?> <?= e(($lines['handicap'] < 0 ? '+' : '') . $plain($lines['handicap'] === 0.0 ? 0.0 : -$lines['handicap'])) ?></dt><dd><?= $option($lines['spread'], 'lose') ?></dd></div>
        <div><dt><?= e($plain($lines['total'])) ?> Üst</dt><dd><?= $option($lines['points'], 'win') ?></dd></div>
        <div><dt><?= e($plain($lines['total'])) ?> Alt</dt><dd><?= $option($lines['points'], 'lose') ?></dd></div>
    </dl>
    <?php if ($lines['spread']['push'] > 0 || $lines['points']['push'] > 0): ?><p class="muted mt-2">Tam sayı çizgide sonuç tam üstüne gelirse bahis iade edilir: <?= e(implode(', ', array_filter([$lines['spread']['push'] > 0 ? 'handikapta %' . number($lines['spread']['push'] * 100, 1) : '', $lines['points']['push'] > 0 ? 'toplamda %' . number($lines['points']['push'] * 100, 1) : '']))) ?>.</p><?php endif; ?>
    </details>
    <details class="more"><summary>Neden bu tahmin?</summary>
    <div class="row g-4 mt-1">
        <div class="col-xl-7"><h3 class="mt-0">Takımların durumu</h3>
            <div class="table-responsive"><table class="table">
                <thead><tr><th></th><th class="num"><?= e($match['home']) ?></th><th class="num"><?= e($match['away']) ?></th></tr></thead>
                <tbody><?php foreach ([
                    'Güç puanı (Elo)' => array_map(static fn (float|int $v): string => number($v, 0), $f['elo']),
                    'Hücum, ortalamaya göre attığı' => array_map($signed, $f['attack']),
                    'Savunma, ortalamaya göre yediği' => array_map($signed, $f['defence']),
                    'Bir gece önce de maçı var' => array_map(static fn (bool $t): string => $t ? 'Evet' : 'Hayır', $f['tired']),
                    'Son 10 maç' => [$form($f['teams'][0]['last10']), $form($f['teams'][1]['last10'])],
                ] as $label => $values): ?><tr><td><?= e($label) ?></td><td class="num"><?= e($values[0]) ?></td><td class="num"><?= e($values[1]) ?></td></tr><?php endforeach; ?></tbody></table></div>
            <p class="muted mt-2 mb-0">Olasılıklar ilk dört satırdan hesaplanır. Son 10 maç bilgi içindir.</p>
        </div>
        <div class="col-xl-5"><h3 class="mt-0">Modeller ne diyor?</h3>
            <dl class="pairs">
                <?php foreach (['Hücum / savunma puanı' => $f['margins']['points'], 'Elo' => $f['margins']['elo'], 'Birleşik' => $f['margin']] as $label => $m): ?><div><dt><?= $label ?></dt><dd><?= e($name((float) $m)) ?> <?= number(abs($m), 1) ?> farkla</dd></div><?php endforeach; ?>
                <?php if (abs($f['rest']) > 0): ?><div><dt>Bunun yorgunluk payı</dt><dd><?= e($name((float) $f['rest'])) ?> lehine <?= number(abs($f['rest']), 1) ?></dd></div><?php endif; ?>
            </dl>
            <p class="muted mb-0"><?= e(local_time($prediction['created_at'])) ?> itibarıyla bilinen <?= number($f['league_matches'], 0) ?> NBA maçıyla hesaplandı. Model <?= e($prediction['version']) ?>, kaynak: <?= e($prediction['source']['sources']) ?>.</p>
        </div>
    </div>
    </details>
    <ul class="files"><?php foreach ($warnings as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul>
</section>
