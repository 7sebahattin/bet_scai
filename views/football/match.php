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
    <p><?= e(long_date($match['match_date'])) ?><?= $finished && $match['kickoff_at'] !== null ? ', ' . e(local_time($match['kickoff_at'], 'H:i')) : '' ?><?= $match['date_confirmed'] ? '' : '. Tarih kesin değil.' ?></p>
</section>
<div class="row g-4">
    <div class="col-xl-5"><section class="panel"><h2><?= icon('performans', 44) ?>İstatistikler</h2>
        <?php if ($statistics === []): ?><p class="muted"><?= $finished ? 'Bu maçın istatistiği kaynakta yok.' : 'İstatistikler maçtan sonra gelir.' ?></p><?php else: ?>
        <dl class="versus"><?php foreach (require __DIR__ . '/labels.php' as $code => $name): if (!isset($statistics[$code])) { continue; } $d = $code === 'XG' ? 2 : 0; ?>
            <div><dd><?= number($statistics[$code][$home] ?? null, $d) ?></dd><dt><?= e($name) ?></dt><dd><?= number($statistics[$code][$away] ?? null, $d) ?></dd></div>
        <?php endforeach; ?></dl><?php endif; ?>
    </section></div>
    <div class="col-xl-7"><section class="panel"><h2><?= icon('bahisler', 44) ?>Oranlar</h2>
        <?php if ($odds === []): ?><p class="muted">Bu maç için henüz oran yok. Oranlar maçtan birkaç gün önce gelir.</p><?php else: ?>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Kaynak</th><?php foreach (['MS 1', 'MS X', 'MS 2', '2.5 Üst', '2.5 Alt'] as $h): ?><th class="num"><?= $h ?></th><?php endforeach; ?></tr></thead>
            <tbody><?php foreach ($odds as $line): ?><tr>
                <td><?= e($line['bookmaker']) ?><br><span class="muted small"><?= $line['closing'] ? 'Kapanış' : ($line['estimated'] ? 'İlk oran, yaklaşık ' : '') . e(local_time($line['captured_at'], 'd.m H:i')) ?></span></td>
                <?php foreach (['1X2:HOME', '1X2:DRAW', '1X2:AWAY', 'TOTAL:OVER', 'TOTAL:UNDER'] as $s): ?><td class="num"><?= number($line['odds'][$s] ?? null) ?></td><?php endforeach; ?>
            </tr><?php endforeach; ?></tbody>
        </table></div>
        <p class="muted mt-3">Oynayacağınız sitenin oranı farklı olabilir.</p><?php endif; ?>
    </section></div>
</div>
