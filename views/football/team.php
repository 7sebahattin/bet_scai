<p class="crumb"><a href="/futbol?lig=<?= e($season['league_code']) ?>&amp;sezon=<?= (int) $season['id'] ?>&amp;bolum=puan"><?= e($season['league']) ?></a></p>
<div class="toolbar">
    <h1 class="page-title"><?= e($team['name']) ?></h1>
    <form action="/futbol/takim" class="season">
        <input type="hidden" name="id" value="<?= (int) $team['id'] ?>"><label for="sezon">Sezon</label>
        <select class="form-select" id="sezon" name="sezon" data-autosubmit><?php foreach ($seasons as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $s['id'] === $season['id'] ? ' selected' : '' ?>><?= e($s['label']) ?></option><?php endforeach; ?></select>
        <noscript><button class="btn btn-quiet">Göster</button></noscript>
    </form>
</div>
<div class="row g-4">
    <div class="col-12"><section class="panel">
        <h2><?= icon('performans', 44) ?>Maç başına ortalamalar</h2>
        <?php if ($stats['played']['all'] === 0): ?><p class="muted">Bu sezonda oynanmış maçı yok.</p><?php else: ?>
        <div class="table-responsive"><table class="table averages">
            <thead><tr><th rowspan="2" scope="col">İstatistik</th><?php foreach (['all' => 'Tüm maçlar', 'home' => 'İç saha', 'away' => 'Deplasman'] as $place => $name): ?><th colspan="2" scope="colgroup" class="num"><?= $name ?> (<?= $stats['played'][$place] ?>)</th><?php endforeach; ?></tr>
            <tr><?php for ($i = 0; $i < 3; $i++): ?><th class="num" scope="col">Takım</th><th class="num" scope="col">Rakip</th><?php endfor; ?></tr></thead>
            <tbody><?php foreach (require __DIR__ . '/labels.php' as $code => $name): if (!isset($stats['averages'][$code])) { continue; } ?><tr>
                <th scope="row"><?= e($name) ?></th><?php foreach (['all', 'home', 'away'] as $place): ?><td class="num"><?= number($stats['averages'][$code][$place][0]) ?></td><td class="num"><?= number($stats['averages'][$code][$place][1]) ?></td><?php endforeach; ?>
            </tr><?php endforeach; ?></tbody>
        </table></div><?php endif; ?>
    </section></div>
    <div class="col-xl-6"><section class="panel"><h2><?= icon('futbol', 44) ?>Son maçlar</h2>
        <?php if ($results === []): ?><p class="muted">Henüz oynanmış maç yok.</p><?php else: $rows = $results; $focus = (int) $team['id']; require __DIR__ . '/match_list.php'; endif; ?>
    </section></div>
    <div class="col-xl-6"><section class="panel"><h2><?= icon('dashboard', 44) ?>Sıradaki maçlar</h2>
        <?php if ($upcoming === []): ?><p class="muted">Bu sezonda oynanacak maç kalmadı.</p><?php else: $rows = $upcoming; unset($focus); require __DIR__ . '/match_list.php'; endif; ?>
    </section></div>
</div>
