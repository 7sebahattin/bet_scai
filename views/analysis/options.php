<?php
use App\Services\PredictionService;

/** Beklenen: $row, $market ('' | sonuc | toplam), $minimum (yüzde). Seçenekler, istenirse ($fair) adil oranları ve bittiyse gerçekleşen. */
$groups = ['sonuc' => ['home' => 'MS 1', 'draw' => 'MS X', 'away' => 'MS 2'], 'toplam' => ['over' => '2.5 Üst', 'under' => '2.5 Alt'], 'kg' => ($row['p_yes'] ?? null) === null ? [] : ['yes' => 'KG Var', 'no' => 'KG Yok']];
$outcome = PredictionService::outcome($row);
?>
<dl class="options">
<?php foreach ($groups as $key => $options): if ($market === '' || $market === $key): foreach ($options as $code => $name): $p = (float) $row['p_' . $code]; ?>
    <div class="<?= 100 * $p < $minimum ? 'dim' : '' ?><?= in_array($code, $outcome, true) ? ' hit' : '' ?>"><dt><?= $name ?><?= in_array($code, $outcome, true) ? '<span class="visually-hidden"> gerçekleşti</span>' : '' ?></dt><dd>%<?= number($p * 100, 0) ?><?php if (isset($fair)): ?><small>adil <?= number(1 / $p) ?></small><?php endif; ?></dd></div>
<?php endforeach; endif; endforeach; ?>
</dl>
