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
        <h2><?= icon('performans', 44) ?>Sezon özeti</h2>
        <?php if ($stats['all']['played'] === 0): ?><p class="muted">Bu sezonda oynanmış maçı yok.</p><?php else: ?>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Maç başına</th><?php foreach (['all' => 'Tüm maçlar', 'home' => 'İç saha', 'away' => 'Deplasman'] as $place => $name): ?><th class="num"><?= $name ?> (<?= $stats[$place]['played'] ?>)</th><?php endforeach; ?></tr></thead>
            <tbody><?php foreach (require __DIR__ . '/stats_rows.php' as $key => [$name, $percent]): ?><tr>
                <td><?= e($name) ?></td><?php foreach ($stats as $s): ?><td class="num"><?= $s[$key] === null ? '-' : ($percent ? '%' . number($s[$key] * 100, 0) : number($s[$key])) ?></td><?php endforeach; ?>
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
