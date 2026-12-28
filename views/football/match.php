<?php
$home = (int) $match['home_team_id'];
$away = (int) $match['away_team_id'];
$finished = $match['status'] === 'finished';
$teamLink = static fn (int $id, string $name): string => '<a href="/futbol/takim?id=' . $id . '&amp;sezon=' . (int) $match['season_id'] . '">' . e($name) . '</a>';
?>
<p class="crumb"><a href="/futbol?lig=<?= e($match['league_code']) ?>&amp;sezon=<?= (int) $match['season_id'] ?>"><?= e($match['league']) ?> <?= e($match['season']) ?></a></p>
<section class="scoreboard">
    <h1 class="visually-hidden"><?= e($match['home']) ?> - <?= e($match['away']) ?></h1>
    <div class="side"><?= $teamLink($home, $match['home']) ?></div>
    <div class="final"><?= $finished ? (int) $match['home_score'] . ' - ' . (int) $match['away_score'] : ($match['kickoff_at'] !== null ? e(local_time($match['kickoff_at'], 'H:i')) : '-') ?></div>
    <div class="side"><?= $teamLink($away, $match['away']) ?></div>
    <p><?= $match['round'] === null ? '' : (int) $match['round'] . '. hafta, ' ?><?= e(long_date($match['match_date'])) ?><?= $finished && $match['kickoff_at'] !== null ? ', ' . e(local_time($match['kickoff_at'], 'H:i')) : '' ?><?= $match['date_confirmed'] ? '' : '. Tarih kesin değil.' ?></p>
</section>
<?php require __DIR__ . '/../odds/verdict.php'; ?>
<?php if ($prediction !== null): require __DIR__ . '/prediction.php'; elseif (!$finished && $match['match_date'] >= local_time(utc_now(), 'Y-m-d')): ?>
<p><a class="btn btn-main" href="/gunluk-analiz?tarih=<?= e($match['match_date']) ?>">Bu günün maçlarını analiz et</a></p>
<?php endif; ?>
<?php $football = true; require __DIR__ . '/../odds/panel.php'; ?>
<div class="row g-4">
    <div class="col-xl-5"><section class="panel"><h2><?= icon('performans', 44) ?>Bu sezon, maçtan önce</h2>
        <dl class="versus">
            <?php [$h, $a] = [$teams['home']['stats'], $teams['away']['stats']]; ?>
            <div><dd><?= $h['all']['played'] ?></dd><dt>Oynadığı maç</dt><dd><?= $a['all']['played'] ?></dd></div>
            <?php foreach (require __DIR__ . '/stats_rows.php' as $key => [$name, $percent]): ?><div><?php foreach ([$h, $a] as $i => $s): ?><?= $i === 1 ? '<dt>' . e($name) . '</dt>' : '' ?><dd><?= $s['all'][$key] === null ? '-' : ($percent ? '%' . number($s['all'][$key] * 100, 0) : number($s['all'][$key])) ?></dd><?php endforeach; ?></div><?php endforeach; ?>
            <div><dd><?= number($h['home']['scored']) ?></dd><dt>İç sahada / deplasmanda attığı gol</dt><dd><?= number($a['away']['scored']) ?></dd></div>
            <div><dd><?= number($h['home']['conceded']) ?></dd><dt>İç sahada / deplasmanda yediği gol</dt><dd><?= number($a['away']['conceded']) ?></dd></div>
        </dl>
    </section></div>
    <div class="col-xl-7"><section class="panel"><h2><?= icon('futbol', 44) ?>Aralarındaki maçlar</h2>
        <?php if ($meetings === []): ?><p class="muted">Kayıtlı sezonlarda bu maçtan önce karşılaşmamışlar.</p><?php else: $rows = $meetings; require __DIR__ . '/match_list.php'; endif; ?>
    </section></div>
    <?php foreach (['home' => $home, 'away' => $away] as $side => $focus): ?>
    <div class="col-xl-6"><section class="panel"><h2><?= e($match[$side]) ?>, önceki 5 maç</h2>
        <?php if ($teams[$side]['matches'] === []): ?><p class="muted">Kayıtlı maçı yok.</p><?php else: $rows = $teams[$side]['matches']; require __DIR__ . '/match_list.php'; endif; ?>
    </section></div>
    <?php endforeach; ?>
</div>
