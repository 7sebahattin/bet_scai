<?php
$link = static fn (array $change): string => e('/futbol?' . http_build_query($change + ['lig' => $league, 'sezon' => $season['id'] ?? null, 'bolum' => $section]));
?>
<h1 class="page-title">Futbol</h1>
<nav class="tabs" aria-label="Lig">
    <?php foreach ($leagues as $code => $name): ?><a href="<?= e('/futbol?' . http_build_query(['lig' => $code, 'bolum' => $section])) ?>"<?= $code === $league ? ' aria-current="page"' : '' ?>><?= e($name) ?></a><?php endforeach; ?>
</nav>
<?php if ($season === null): ?>
    <section class="panel empty">
        <?= icon('futbol', 120) ?>
        <h2>Henüz maç verisi yok</h2>
        <p>Fikstür ve sonuçlar, Veri Kaynakları bölümündeki güncelleme düğmesiyle indirilir.</p>
        <a class="btn btn-main mt-4" href="/veri-kaynaklari">Veri kaynaklarını aç</a>
    </section>
<?php return; endif; ?>
<section class="panel">
    <div class="toolbar">
        <nav class="tabs small-tabs" aria-label="Bölüm">
            <?php foreach ($sections as $key => $name): ?><a href="<?= $link(['bolum' => $key]) ?>"<?= $key === $section ? ' aria-current="page"' : '' ?>><?= e($name) ?></a><?php endforeach; ?>
        </nav>
        <form action="/futbol" class="season">
            <input type="hidden" name="lig" value="<?= e($league) ?>"><input type="hidden" name="bolum" value="<?= e($section) ?>">
            <label for="sezon">Sezon</label>
            <select class="form-select" id="sezon" name="sezon" data-autosubmit><?php foreach ($seasons as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $s['id'] === $season['id'] ? ' selected' : '' ?>><?= e($s['label']) ?></option><?php endforeach; ?></select>
            <noscript><button class="btn btn-quiet">Göster</button></noscript>
        </form>
    </div>
    <?php if ($rows === []): ?>
        <p class="muted"><?= $section === 'program' ? 'Bu sezonda oynanacak maç kalmadı.' : 'Bu sezonda henüz oynanmış maç yok.' ?></p>
    <?php elseif ($section === 'puan'): ?>
        <div class="table-responsive"><table class="table standings">
            <thead><tr><th class="num">#</th><th>Takım</th><th class="num"><abbr title="Oynadığı">O</abbr></th><th class="num"><abbr title="Galibiyet">G</abbr></th><th class="num"><abbr title="Beraberlik">B</abbr></th><th class="num"><abbr title="Mağlubiyet">M</abbr></th><th class="num wide"><abbr title="Attığı gol">A</abbr></th><th class="num wide"><abbr title="Yediği gol">Y</abbr></th><th class="num"><abbr title="Averaj">Av</abbr></th><th class="num"><abbr title="Puan">P</abbr></th></tr></thead>
            <tbody><?php foreach ($rows as $i => $t): ?><tr>
                <td class="num"><?= $i + 1 ?></td><td><a href="/futbol/takim?id=<?= (int) $t['id'] ?>&amp;sezon=<?= (int) $season['id'] ?>"><?= e($t['name']) ?></a></td>
                <td class="num"><?= (int) $t['played'] ?></td><td class="num"><?= (int) $t['won'] ?></td><td class="num"><?= (int) $t['drawn'] ?></td><td class="num"><?= (int) $t['lost'] ?></td>
                <td class="num wide"><?= (int) $t['goals_for'] ?></td><td class="num wide"><?= (int) $t['goals_against'] ?></td><td class="num"><?= sprintf('%+d', $t['difference']) ?></td><td class="num"><strong><?= (int) $t['points'] ?></strong></td>
            </tr><?php endforeach; ?></tbody>
        </table></div>
        <p class="muted mt-3">Puanlar maç sonuçlarından hesaplanır. Puan silme cezaları ve ikili averaj kuralı dahil değildir.</p>
    <?php else: ?>
        <?php require __DIR__ . '/match_list.php'; ?>
        <?php if ($page > 1 || $more): ?><nav class="pager" aria-label="Sayfalar">
            <?php if ($page > 1): ?><a class="btn btn-quiet" href="<?= $link(['sayfa' => $page - 1]) ?>">Önceki maçlar</a><?php endif; ?>
            <?php if ($more): ?><a class="btn btn-quiet" href="<?= $link(['sayfa' => $page + 1]) ?>">Sonraki maçlar</a><?php endif; ?>
        </nav><?php endif; ?>
    <?php endif; ?>
</section>
