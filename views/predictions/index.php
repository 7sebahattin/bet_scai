<?php
$link = static fn (array $change): string => e('/tahminler?' . http_build_query(array_filter($change + ['lig' => $league, 'durum' => $finished ? 'sonuclanan' : null])));
$market = '';
$minimum = 0;
?>
<h1 class="page-title">Tahmin Geçmişi</h1>
<?php $path = '/tahminler'; $sport = 'futbol'; require __DIR__ . '/../analysis/sports.php'; ?>
<?php if ($summary['played'] > 0): ?>
<dl class="score mt-0">
    <div><dt>Sonuçlanan maç</dt><dd><?= $summary['played'] ?></dd></div>
    <div><dt>Maç sonucu tuttu<br>modelin beklentisi <?= number($summary['result_expected'], 1) ?></dt><dd><?= $summary['result_hits'] ?></dd></div>
    <div><dt>2.5 Alt / Üst tuttu<br>modelin beklentisi <?= number($summary['total_expected'], 1) ?></dt><dd><?= $summary['total_hits'] ?></dd></div>
</dl>
<?php endif; ?>
<section class="panel">
    <div class="toolbar">
        <nav class="tabs small-tabs" aria-label="Durum">
            <a href="<?= $link(['durum' => null]) ?>"<?= $finished ? '' : ' aria-current="page"' ?>>Bekleyenler</a><a href="<?= $link(['durum' => 'sonuclanan']) ?>"<?= $finished ? ' aria-current="page"' : '' ?>>Sonuçlananlar</a>
        </nav>
        <form action="/tahminler" class="season">
            <?php if ($finished): ?><input type="hidden" name="durum" value="sonuclanan"><?php endif; ?>
            <label for="lig">Lig</label>
            <select class="form-select" id="lig" name="lig" data-autosubmit><option value="">Hepsi</option><?php foreach ($leagues as $code => $name): ?><option value="<?= e($code) ?>"<?= $code === $league ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select>
            <noscript><button class="btn btn-quiet">Göster</button></noscript>
        </form>
    </div>
    <?php if ($rows === []): ?>
        <p class="muted"><?= $finished ? 'Henüz sonuçlanan tahmin yok. Maçlar oynanıp veriler güncellenince burada görünür.' : 'Bekleyen tahmin yok.' ?> <a href="/gunluk-analiz">Günlük Analiz'i aç</a></p>
    <?php else: ?>
        <p class="muted">Bu sayfa bahis önerisi değil, modelin karnesidir. <?= $finished ? 'Yeşil çerçeve maçta gerçekleşen sonucu gösterir.' : 'Oynanabilir maçlar <a href="/gunluk-analiz?spor=deger">Bahis adayları</a> sayfasındadır.' ?> Başlamadan önceki son tahmin esas alınır.</p>
        <?php foreach ($rows as $row): ?>
        <article class="pick">
            <a class="pick-match" href="/futbol/mac?id=<?= (int) $row['id'] ?>"><strong><?= e($row['home']) ?> <?= $finished ? (int) $row['home_score'] . ' - ' . (int) $row['away_score'] : '-' ?> <?= e($row['away']) ?></strong>
                <span class="muted"><?= e(date('d.m.Y', (int) strtotime($row['match_date']))) ?>, <?= e($row['league']) ?></span><?php require __DIR__ . '/../analysis/score.php'; ?></a>
            <?php require __DIR__ . '/../analysis/bar.php'; require __DIR__ . '/../analysis/options.php'; ?>
            <span class="confidence">Tahmin: <?= e(local_time($row['created_at'], 'd.m H:i')) ?>, model <?= e($row['version']) ?></span>
            <?php $code = App\Services\PredictionService::favourite($row, ['home', 'draw', 'away']); $favourite = ['home' => 'MS 1', 'draw' => 'MS X', 'away' => 'MS 2'][$code]; $hit = in_array($code, App\Services\PredictionService::outcome($row), true); require __DIR__ . '/../analysis/record.php'; ?>
        </article>
        <?php endforeach; ?>
        <?php if ($page > 1 || $more): ?><nav class="pager" aria-label="Sayfalar">
            <?php if ($page > 1): ?><a class="btn btn-quiet" href="<?= $link(['sayfa' => $page - 1]) ?>">Önceki sayfa</a><?php endif; ?>
            <?php if ($more): ?><a class="btn btn-quiet" href="<?= $link(['sayfa' => $page + 1]) ?>">Sonraki sayfa</a><?php endif; ?>
        </nav><?php endif; ?>
    <?php endif; ?>
</section>
