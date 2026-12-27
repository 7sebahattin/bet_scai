<?php
/** Beklenen: $rows (maçlar), isteğe bağlı $focus (sonucu renklendirilecek takım). */
$today = local_time(utc_now(), 'Y-m-d');
$day = null;
?>
<div class="matches">
<?php foreach ($rows as $m): ?>
    <?php if ($m['match_date'] !== $day): $day = $m['match_date']; ?><h3><?= e(long_date($day)) ?></h3><?php endif; ?>
    <?php
    $finished = $m['status'] === 'finished';
    $outcome = '';
    if ($finished && isset($focus)) {
        $sign = ($m['home_score'] <=> $m['away_score']) * ((int) $m['home_team_id'] === $focus ? 1 : -1);
        $outcome = [1 => ' won', 0 => '', -1 => ' lost'][$sign];
    }
    ?>
    <a class="match" href="/futbol/mac?id=<?= (int) $m['id'] ?>">
        <span class="when"><?= $m['kickoff_at'] !== null ? e(local_time($m['kickoff_at'], 'H:i')) : '' ?></span>
        <span class="home"><?= e($m['home']) ?></span>
        <?php if ($finished): ?><b class="result<?= $outcome ?>"><?= (int) $m['home_score'] ?> - <?= (int) $m['away_score'] ?></b><?php else: ?><b class="result none">-</b><?php endif; ?>
        <span class="away"><?= e($m['away']) ?></span>
        <span class="note"><?= $finished ? '' : ($m['match_date'] < $today ? 'Sonuç bekleniyor' : ($m['date_confirmed'] ? '' : 'Tarih kesin değil')) ?></span>
    </a>
<?php endforeach; ?>
</div>
