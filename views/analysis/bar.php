<?php
/** Beklenen: $row (p_home, p_draw, p_away). Üç olasılığı tek çubukta gösterir. */
$x = 100 * (float) $row['p_home'];
$y = 100 * (float) $row['p_draw'];
?>
<svg class="odds-bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect class="b-home" width="<?= round($x, 2) ?>" height="4"/><rect class="b-draw" x="<?= round($x, 2) ?>" width="<?= round($y, 2) ?>" height="4"/><rect class="b-away" x="<?= round($x + $y, 2) ?>" width="<?= round(100 - $x - $y, 2) ?>" height="4"/></svg>
