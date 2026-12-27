<?php
/** Beklenen: $rows (maçlar), isteğe bağlı $focus (sonucu renklendirilecek takım). Günler ABD takvimine, saatler Türkiye'ye göredir. */
$day = null;
?>
<div class="matches">
<?php foreach ($rows as $m): ?>
    <?php if ($m['match_date'] !== $day): $day = $m['match_date']; ?><h3><?= e(long_date($day)) ?> gecesi</h3><?php endif; ?>
    <?php
    $finished = $m['status'] === 'finished';
    $outcome = $finished && isset($focus) ? (($m['home_score'] > $m['away_score']) === ((int) $m['home_team_id'] === $focus) ? ' won' : ' lost') : '';
    ?>
    <a class="match" href="/basketbol/mac?id=<?= (int) $m['id'] ?>">
        <span class="when"><?= $m['kickoff_at'] !== null ? e(local_time($m['kickoff_at'], 'H:i')) : '' ?></span>
        <span class="home"><?= e($m['home']) ?></span>
        <?php if ($finished): ?><b class="result<?= $outcome ?>"><?= (int) $m['home_score'] ?> - <?= (int) $m['away_score'] ?></b><?php else: ?><b class="result none">-</b><?php endif; ?>
        <span class="away"><?= e($m['away']) ?></span>
        <span class="note"><?= $finished ? '' : ($m['status'] === 'postponed' ? 'Ertelendi' : ($m['kickoff_at'] !== null && $m['kickoff_at'] < gmdate('Y-m-d H:i:s', time() - 4 * 3600) ? 'Sonuç bekleniyor' : '')) ?></span>
    </a>
<?php endforeach; ?>
</div>
