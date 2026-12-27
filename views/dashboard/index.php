<?php
$currency = $bankroll['currency'] ?? 'TRY';
$profitText = static fn (array $p): string => (int) $p['settled'] === 0 ? '-' : ((float) $p['profit'] > 0 ? '+' : '') . money($p['profit'], $currency);
$profitClass = static fn (array $p): string => match ((float) $p['profit'] <=> 0.0) { 1 => 'gain', -1 => 'loss', default => '' };
?>
<section class="stage">
    <div>
        <h1>Dashboard</h1>
        <p>Güncel kasa</p>
        <?php if ($bankroll !== null): ?>
            <p class="stage-value"><?= e(money($bankroll['balance'], $currency)) ?></p>
        <?php else: ?>
            <p class="stage-value">Açılmadı</p>
            <p><a href="/kasa">Kasa Yönetimi'nden başlangıç kasanızı girin</a></p>
        <?php endif; ?>
    </div>
    <div class="balls" aria-hidden="true"><?= icon('futbol', 150) ?><?= icon('basketbol', 190) ?></div>
</section>

<dl class="score">
    <div><dt>Bugünkü analiz</dt><dd><?= $analysesToday ?></dd></div>
    <div><dt>Tahmin edilen maç</dt><dd><?= $predictionCount ?></dd></div>
    <div><dt>Gerçek bahis</dt><dd><?= $betCount ?></dd></div>
</dl>

<div class="row g-4">
    <div class="col-xl-7">
        <section class="panel">
            <h2><?= icon('tahminler', 44) ?>Son tahminler</h2>
            <?php if ($predictions === [] && $nbaPredictions === []): ?>
                <p class="muted">Henüz tahmin yok. İlk analiz çalışınca tahminler burada listelenir.</p>
            <?php endif; if ($predictions !== []): ?>
                <div class="table-responsive"><table class="table">
                    <thead><tr><th>Maç</th><th class="num">1</th><th class="num">X</th><th class="num">2</th><th class="num d-none d-sm-table-cell">2.5 Üst</th><th class="num">Skor</th></tr></thead>
                    <tbody><?php foreach ($predictions as $p): ?>
                        <tr>
                            <td><a href="/futbol/mac?id=<?= (int) $p['id'] ?>"><?= e($p['home']) ?> - <?= e($p['away']) ?></a></td>
                            <?php foreach (['p_home', 'p_draw', 'p_away', 'p_over'] as $key): ?><td class="num<?= $key === 'p_over' ? ' d-none d-sm-table-cell' : '' ?>">%<?= number($p[$key] * 100, 0) ?></td><?php endforeach; ?><td class="num text-nowrap"><?= $p['score'] === null ? '-' : $p['score']['home'] . ' - ' . $p['score']['away'] ?></td>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php endif; if ($nbaPredictions !== []): ?>
                <div class="table-responsive"><table class="table">
                    <thead><tr><th>NBA</th><th class="num">Ev</th><th class="num">Dep</th><th class="num">Skor</th></tr></thead>
                    <tbody><?php foreach ($nbaPredictions as $p): $f = $p['features']; ?><tr><td><a href="/basketbol/mac?id=<?= (int) $p['id'] ?>"><?= e($p['home']) ?> - <?= e($p['away']) ?></a></td>
                        <td class="num">%<?= number($f['home_win'] * 100, 0) ?></td><td class="num">%<?= number(100 - $f['home_win'] * 100, 0) ?></td><td class="num text-nowrap"><?= $p['score'] === null ? '-' : $p['score']['home'] . ' - ' . $p['score']['away'] ?></td></tr><?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </section>
    </div>
    <div class="col-xl-5">
        <section class="panel">
            <h2><?= icon('performans', 44) ?>Kazanç ve kayıp</h2>
            <dl class="pairs">
                <?php foreach (['Bugün' => $profitDay, 'Bu ay' => $profitMonth, 'Toplam' => $profitTotal] as $label => $profit): ?>
                    <div><dt><?= $label ?></dt><dd class="<?= $profitClass($profit) ?>"><?= e($profitText($profit)) ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <p class="muted">Yalnızca sonuçlanmış gerçek bahisler sayılır, model tahminleri dahil değildir.</p>
        </section>
    </div>
    <div class="col-12">
        <section class="panel">
            <h2><?= icon('kaynaklar', 44) ?>Veri kaynakları ve kota</h2>
            <div class="table-responsive"><table class="table">
                <thead><tr><th>Kaynak</th><th>Durum</th><th>Son başarılı istek</th><th>Kullanım</th></tr></thead>
                <tbody><?php foreach ($sources as $source): ?>
                    <tr>
                        <td><?= e($source['name']) ?></td>
                        <td><?= $source['is_active'] ? 'Açık' : 'Bağlanmadı' ?></td>
                        <td><?= e(local_time($source['last_success'])) ?></td>
                        <td><?php
                            if ($source['daily_limit'] !== null) {
                                echo 'Bugün ' . (int) $source['used_today'] . ' / ' . (int) $source['daily_limit'] . ' istek';
                            } elseif ($source['monthly_limit'] !== null) {
                                echo 'Bu ay ' . (int) $source['used_month'] . ' / ' . (int) $source['monthly_limit'] . ' kredi';
                            } else {
                                echo 'Bugün ' . (int) $source['used_today'] . ' istek';
                                echo $source['per_minute_limit'] !== null ? ', dakikada en çok ' . (int) $source['per_minute_limit'] : '';
                            }
                        ?></td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div>
        </section>
    </div>
</div>
