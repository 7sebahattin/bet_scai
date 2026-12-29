<?php
use App\Odds\OddsBook;

/** Beklenen: $decision (Decision::make çıktısı), $row (home, away). Maçın iddaa oranına göre kararı ve düz cümleyle nedeni. */
$o = $decision['option'];
$manual = $o['is_manual'] ?? false;
$name = $o === null ? '' : OddsBook::label($o['market_code'], $o['side'], $o['line'], $row['home'], $row['away']);
$state = $decision['state'];
?>
<div class="decision <?= $state ?>"><span class="verdict"><?= ['play' => 'Oynanabilir', 'skip' => 'Oynama', 'weak' => 'Oynama', 'alone' => 'Kıyas yok', 'none' => 'Oran yok'][$state] ?></span>
<p><?php if ($state === 'play'): ?><strong><?= e($name) ?></strong>. <?= $manual ? 'Yazdığınız oran' : 'iddaa oranı' ?> <strong><?= number($o['odds']) ?></strong>, <?= number($o['needed']) ?> altına düşerse oynamayın.<?= $o['value'] > 0.1 ? ' Fark alışılmadık büyük: önce sakatlık ve kadro haberlerine bakın.' : '' ?>
<?php elseif ($state === 'skip'): ?>Oranlar düşük. Sınıra en yakın seçenek <?= e($name) ?>: <?= $manual ? 'yazdığınız oran' : 'iddaa' ?> <strong><?= number($o['odds']) ?></strong>, gereken en az <strong><?= number($o['needed']) ?></strong>.
<?php elseif ($state === 'weak'): ?>Takımların verisi az, bu maçta tahmine güvenilmez.
<?php elseif ($state === 'alone'): ?>Oran var ama karşılaştırılacak güncel yabancı oran yok. Tek başına modele güvenip oynamayın.
<?php else: ?>iddaa oranı henüz gelmedi ya da eskidi, karar verilemiyor.<?php endif; ?></p></div>
