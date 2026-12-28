<?php $link = static fn (array $change): string => e('/tahminler?' . http_build_query(array_filter($change + ['spor' => 'basketbol', 'durum' => $finished ? 'sonuclanan' : null]))); ?>
<h1 class="page-title">Tahmin Geçmişi</h1>
<?php $path = '/tahminler'; $sport = 'basketbol'; require __DIR__ . '/../analysis/sports.php'; ?>
<?php if ($summary['played'] > 0): ?>
<dl class="score mt-0">
    <div><dt>Sonuçlanan maç</dt><dd><?= $summary['played'] ?></dd></div>
    <div><dt>Kazanan tuttu<br>modelin beklentisi <?= number($summary['expected'], 1) ?></dt><dd><?= $summary['hits'] ?></dd></div>
    <div><dt>Ortalama hata, sayı<br>toplamda <?= number($summary['total_error'], 1) ?></dt><dd><?= number($summary['margin_error'], 1) ?></dd></div>
</dl>
<?php endif; ?>
<section class="panel">
    <nav class="tabs small-tabs" aria-label="Durum">
        <a href="<?= $link(['durum' => null]) ?>"<?= $finished ? '' : ' aria-current="page"' ?>>Bekleyenler</a><a href="<?= $link(['durum' => 'sonuclanan']) ?>"<?= $finished ? ' aria-current="page"' : '' ?>>Sonuçlananlar</a>
    </nav>
    <?php if ($rows === []): ?>
        <p class="muted"><?= $finished ? 'Henüz sonuçlanan NBA tahmini yok.' : 'Bekleyen NBA tahmini yok.' ?> <a href="/gunluk-analiz?spor=basketbol">Günlük Analiz'i aç</a></p>
    <?php else: ?>
        <p class="muted">Bu sayfa bahis önerisi değil, modelin karnesidir. <?= $finished ? 'Yeşil çerçeve maçta gerçekleşen sonucu gösterir.' : 'Oynanabilir maçlar <a href="/gunluk-analiz?spor=deger">Bahis adayları</a> sayfasındadır.' ?> Başlamadan önceki son tahmin esas alınır.</p>
        <?php foreach ($rows as $row): $f = $row['features']; ?>
        <article class="pick">
            <a class="pick-match" href="/basketbol/mac?id=<?= (int) $row['id'] ?>"><strong><?= e($row['home']) ?> <?= $finished ? (int) $row['home_score'] . ' - ' . (int) $row['away_score'] : '-' ?> <?= e($row['away']) ?></strong>
                <span class="muted"><?= e(date('d.m.Y', (int) strtotime($row['match_date']))) ?> gecesi</span><?php require __DIR__ . '/../analysis/score.php'; ?></a>
            <?php require __DIR__ . '/pick.php'; ?>
            <span class="confidence">Tahmin: <?= e(local_time($row['created_at'], 'd.m H:i')) ?>, model <?= e($row['version']) ?></span>
            <?php $side = $f['home_win'] >= 0.5 ? 'home' : 'away'; $favourite = $row[$side]; $hit = $finished && ($row['home_score'] > $row['away_score']) === ($side === 'home'); require __DIR__ . '/../analysis/record.php'; ?>
        </article>
        <?php endforeach; ?>
        <?php if ($page > 1 || $more): ?><nav class="pager" aria-label="Sayfalar">
            <?php if ($page > 1): ?><a class="btn btn-quiet" href="<?= $link(['sayfa' => $page - 1]) ?>">Önceki sayfa</a><?php endif; ?>
            <?php if ($more): ?><a class="btn btn-quiet" href="<?= $link(['sayfa' => $page + 1]) ?>">Sonraki sayfa</a><?php endif; ?>
        </nav><?php endif; ?>
    <?php endif; ?>
</section>
