<?php
use App\Odds\Decision;
use App\Odds\OddsBook;

/** Beklenen: $match, $prediction, $odds. Başlamamış maçın kararı, sayfanın en üstünde. */
if ($prediction !== null && $match['status'] === 'scheduled' && ($match['kickoff_at'] === null || $match['kickoff_at'] > utc_now())): $row = $match; ?>
<section class="panel mb-4" id="karar">
    <h2><?= icon('bahisler', 44) ?>Bu maçta ne yapmalıyım?</h2>
    <?php $decision = Decision::make($odds, $prediction['confidence'], 'iddaa'); require __DIR__ . '/../analysis/decision.php'; ?>
    <?php ['state' => $abroad, 'option' => $o] = Decision::make($odds, $prediction['confidence'], 'piyasa'); if ($abroad === 'play' || $abroad === 'skip'): ?>
    <p class="muted mt-3 mb-0">Kıyas için: <?= $abroad === 'skip' ? 'yurt dışı oranları da yetersiz.' : 'yurt dışı sitelerde ' . e(OddsBook::label($o['market_code'], $o['side'], $o['line'], $row['home'], $row['away'])) . ' oranı ' . number($o['odds']) . ' ve gereken en az ' . number($o['needed']) . ' sınırını geçiyor. Bunu yalnızca yurt dışı sanal kasası oynar.' ?></p><?php endif; ?>
</section>
<?php endif; ?>
