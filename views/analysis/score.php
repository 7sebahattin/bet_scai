<?php
/** Beklenen: $row (ScoreService::attach). Listede tek satır skor tahmini. */
if (($row['score'] ?? null) !== null): $s = $row['score']; $exact = $row['status'] === 'finished' && $s['home'] === (int) $row['home_score'] && $s['away'] === (int) $row['away_score'];
?><span class="guess">Skor tahmini <b<?= $exact ? ' class="gain"' : '' ?>><?= $s['home'] ?> - <?= $s['away'] ?></b><?= $exact ? ' tam tuttu' : '' ?></span><?php endif; ?>
