<?php
use App\Odds\Decision;
use App\Odds\OddsBook;

/** Beklenen: $row, $played (PaperService::played), $favourite (adı), $hit (tuttu mu), $finished. Biten maçta favori ve iki sanal kasanın ne oynadığı. */
?>
<p class="record"><?php if ($finished): ?><span>Modelin favorisi <b><?= e($favourite) ?></b>: <b class="<?= $hit ? 'gain' : 'loss' ?>"><?= $hit ? 'tuttu' : 'tutmadı' ?></b></span><?php endif; ?>
<?php if (!isset($played[(int) $row['id']])): ?><span>Sanal kasalar bu maça oynama<?= $finished ? 'dı' : 'mış' ?></span><?php else: foreach (Decision::SOURCES as $code => $name): $b = $played[(int) $row['id']][$code] ?? null; ?><span><?= $name ?> sanal kasası: <?php if ($b === null): ?>bahis yok<?php else: $profit = $b['payout'] - $b['stake']; ?><b><?= e(OddsBook::label($b['market'], $b['side'], (float) $b['line_value'], $row['home'], $row['away'])) ?></b>, oran <?= number($b['odds']) ?>, <?= $b['status'] === 'pending' ? 'bekliyor' : ($b['status'] === 'void' ? 'iade' : '<b class="' . ($profit > 0 ? 'gain' : 'loss') . '">' . ($profit > 0 ? '+' : '') . e(money($profit)) . '</b>') ?><?php endif; ?></span><?php endforeach; endif; ?></p>
