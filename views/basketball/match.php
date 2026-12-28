<?php
$finished = $match['status'] === 'finished';
$ids = ['home' => (int) $match['home_team_id'], 'away' => (int) $match['away_team_id']];
$teamLink = static fn (string $side): string => '<a href="/basketbol/takim?id=' . $ids[$side] . '&amp;sezon=' . (int) $match['season_id'] . '">' . e($match[$side]) . '</a>';
?>
<p class="crumb"><a href="/basketbol?sezon=<?= (int) $match['season_id'] ?>">NBA <?= e($match['season']) ?></a></p>
<section class="scoreboard">
    <h1 class="visually-hidden"><?= e($match['home']) ?> - <?= e($match['away']) ?></h1>
    <div class="side"><?= $teamLink('home') ?></div>
    <div class="final"><?= $finished ? (int) $match['home_score'] . ' - ' . (int) $match['away_score'] : ($match['kickoff_at'] !== null ? e(local_time($match['kickoff_at'], 'H:i')) : '-') ?></div>
    <div class="side"><?= $teamLink('away') ?></div>
    <p><?= $match['stage'] === 'playoffs' ? 'Playoff, ' : '' ?><?= $match['kickoff_at'] !== null ? 'Türkiye saatiyle ' . e(long_date(local_time($match['kickoff_at'], 'Y-m-d')) . ' ' . local_time($match['kickoff_at'], 'H:i')) : e(long_date($match['match_date'])) . ' gecesi' ?><?= $match['status'] === 'postponed' ? '. Ertelendi.' : '' ?></p>
</section>
<?php require __DIR__ . '/../odds/verdict.php'; ?>
<?php if ($prediction !== null): require __DIR__ . '/prediction.php'; elseif ($match['status'] === 'scheduled' && $match['match_date'] >= App\Basketball\NbaFiles::today()): ?>
<p><a class="btn btn-main" href="/gunluk-analiz?spor=basketbol&amp;tarih=<?= e($match['match_date']) ?>">Bu gecenin maçlarını analiz et</a></p>
<?php endif; ?>
<?php $football = false; require __DIR__ . '/../odds/panel.php'; ?>
<div class="row g-4">
    <div class="col-12"><section class="panel"><h2><?= icon('performans', 44) ?>Bu sezon, maçtan önce</h2>
        <dl class="versus"><?php [$h, $a] = [$teams['home']['stats'], $teams['away']['stats']]; ?>
            <div><dd><?= $h['all']['won'] ?> - <?= $h['all']['played'] - $h['all']['won'] ?></dd><dt>Galibiyet - mağlubiyet</dt><dd><?= $a['all']['won'] ?> - <?= $a['all']['played'] - $a['all']['won'] ?></dd></div>
            <div><dd><?= number($h['all']['scored'], 1) ?></dd><dt>Maç başına attığı</dt><dd><?= number($a['all']['scored'], 1) ?></dd></div>
            <div><dd><?= number($h['all']['conceded'], 1) ?></dd><dt>Maç başına yediği</dt><dd><?= number($a['all']['conceded'], 1) ?></dd></div>
            <div><dd><?= $h['home']['won'] ?> - <?= $h['home']['played'] - $h['home']['won'] ?></dd><dt>İç sahada / deplasmanda</dt><dd><?= $a['away']['won'] ?> - <?= $a['away']['played'] - $a['away']['won'] ?></dd></div>
        </dl>
    </section></div>
    <?php foreach ($ids as $side => $focus): ?>
    <div class="col-xl-6"><section class="panel"><h2><?= e($match[$side]) ?>, önceki 5 maç</h2>
        <?php if ($teams[$side]['matches'] === []): ?><p class="muted">Kayıtlı maçı yok.</p><?php else: $rows = $teams[$side]['matches']; require __DIR__ . '/match_list.php'; endif; ?>
    </section></div>
    <?php endforeach; ?>
</div>
