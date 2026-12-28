<?php
/** Beklenen: $row (tahmin), $f (dayanağı). Kazanma olasılıkları, beklenen fark ve toplam. */
$won = $row['status'] === 'finished' ? ($row['home_score'] > $row['away_score'] ? 0 : 1) : null;
$chances = [$f['home_win'], 1 - $f['home_win']];
$bar = ['p_home' => $chances[0], 'p_draw' => 0];
(static function (array $row): void { require __DIR__ . '/../analysis/bar.php'; })($bar);
?>
<dl class="options two">
    <?php foreach (['home', 'away'] as $i => $side): ?><div class="<?= $won === $i ? 'hit' : '' ?>"><dt><?= e($row[$side]) ?><?= $won === $i ? '<span class="visually-hidden"> kazandı</span>' : '' ?></dt><dd>%<?= number($chances[$i] * 100, 0) ?><?php if (isset($fair)): ?><small>adil <?= number(1 / max($chances[$i], 1e-6)) ?></small><?php endif; ?></dd></div><?php endforeach; ?>
    <div><dt>Beklenen fark</dt><dd><?= number(abs($f['margin']), 1) ?><small><?= $f['margin'] >= 0 ? 'ev sahibi' : 'deplasman' ?></small></dd></div>
    <div><dt>Beklenen toplam</dt><dd><?= number($f['total'], 1) ?><small>± <?= number($f['sd_total'], 0) ?></small></dd></div>
</dl>
