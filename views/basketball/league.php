<?php $link = static fn (array $change): string => e('/basketbol?' . http_build_query($change + ['sezon' => $season['id'] ?? null, 'bolum' => $section])); ?>
<h1 class="page-title">Basketbol</h1>
<?php if ($season === null): ?>
    <section class="panel empty">
        <?= icon('basketbol', 120) ?>
        <h2>Henüz NBA verisi yok</h2>
        <p>Ücretsiz balldontlie anahtarınızı bir kez girin, fikstür ve sonuçlar kendiliğinden insin.</p>
        <a class="btn btn-main mt-4" href="/veri-kaynaklari#nba">Anahtarı gir</a>
    </section>
<?php return; endif; ?>
<section class="panel">
    <div class="toolbar">
        <nav class="tabs small-tabs" aria-label="Bölüm"><?php foreach ($sections as $key => $name): ?><a href="<?= $link(['bolum' => $key]) ?>"<?= $key === $section ? ' aria-current="page"' : '' ?>><?= e($name) ?></a><?php endforeach; ?></nav>
        <form action="/basketbol" class="season"><input type="hidden" name="bolum" value="<?= e($section) ?>"><label for="sezon">Sezon</label>
            <select class="form-select" id="sezon" name="sezon" data-autosubmit><?php foreach ($seasons as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $s['id'] === $season['id'] ? ' selected' : '' ?>><?= e($s['label']) ?></option><?php endforeach; ?></select>
            <noscript><button class="btn btn-quiet">Göster</button></noscript></form>
    </div>
    <?php if ($rows === []): ?>
        <p class="muted"><?= $section === 'program' ? 'Bu sezonda oynanacak maç kalmadı.' : 'Bu sezonda henüz oynanmış maç yok.' ?></p>
    <?php elseif ($section === 'siralama'): ?>
        <div class="row g-4"><?php foreach ($rows as $conference => $list): ?><div class="col-xl-6"><h3><?= e($conference) ?></h3>
            <div class="table-responsive"><table class="table standings">
                <thead><tr><th class="num">#</th><th>Takım</th><th class="num"><abbr title="Galibiyet">G</abbr></th><th class="num"><abbr title="Mağlubiyet">M</abbr></th><th class="num wide">Attığı</th><th class="num wide">Yediği</th><th class="num">Fark</th></tr></thead>
                <tbody><?php foreach ($list as $i => $t): ?><tr><td class="num"><?= $i + 1 ?></td><td><a href="/basketbol/takim?id=<?= (int) $t['id'] ?>&amp;sezon=<?= (int) $season['id'] ?>"><?= e($t['name']) ?></a></td><td class="num"><?= (int) $t['won'] ?></td><td class="num"><?= (int) $t['lost'] ?></td>
                    <td class="num wide"><?= number($t['scored'], 1) ?></td><td class="num wide"><?= number($t['conceded'], 1) ?></td><td class="num"><?= e(($t['scored'] >= $t['conceded'] ? '+' : '') . number($t['scored'] - $t['conceded'], 1)) ?></td></tr><?php endforeach; ?></tbody>
            </table></div></div><?php endforeach; ?></div>
        <p class="muted mt-3">Normal sezon sonuçlarından hesaplanır. Eşitlikte sayı farkı esas alınır; NBA'in resmi eşitlik kuralları farklıdır.</p>
    <?php else: ?>
        <?php require __DIR__ . '/match_list.php'; ?>
        <?php if ($page > 1 || $more): ?><nav class="pager" aria-label="Sayfalar">
            <?php if ($page > 1): ?><a class="btn btn-quiet" href="<?= $link(['sayfa' => $page - 1]) ?>">Önceki maçlar</a><?php endif; ?>
            <?php if ($more): ?><a class="btn btn-quiet" href="<?= $link(['sayfa' => $page + 1]) ?>">Sonraki maçlar</a><?php endif; ?>
        </nav><?php endif; ?>
    <?php endif; ?>
</section>
