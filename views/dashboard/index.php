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
            <p>Başlangıç kasanızı Faz 5'te Kasa Yönetimi bölümünden gireceksiniz.</p>
        <?php endif; ?>
    </div>
    <div class="balls" aria-hidden="true"><?= icon('futbol', 150) ?><?= icon('basketbol', 190) ?></div>
</section>

<dl class="score">
    <div><dt>Bugünkü analiz</dt><dd><?= $analysesToday ?></dd></div>
    <div><dt>Model tahmini</dt><dd><?= $predictionCount ?></dd></div>
    <div><dt>Gerçek bahis</dt><dd><?= $betCount ?></dd></div>
</dl>

<div class="row g-4">
    <div class="col-xl-7">
        <section class="panel">
            <h2><?= icon('tahminler', 44) ?>Son tahminler</h2>
            <?php if ($predictions === []): ?>
                <p class="muted">Henüz tahmin yok. İlk analiz çalışınca tahminler burada listelenir.</p>
            <?php else: ?>
                <div class="table-responsive"><table class="table">
                    <thead><tr><th>Maç</th><th>Seçim</th><th class="num">Olasılık</th><th class="num">Oran</th><th class="num">EV</th></tr></thead>
                    <tbody><?php foreach ($predictions as $p): ?>
                        <tr>
                            <td><?= e($p['home']) ?> - <?= e($p['away']) ?></td>
                            <td><?= e($p['market']) ?>: <?= e($p['selection']) ?><?= $p['has_line'] ? ' ' . e((float) $p['line_value']) : '' ?></td>
                            <td class="num">%<?= number_format((float) $p['probability'] * 100, 1, ',', '.') ?></td>
                            <td class="num"><?= $p['offered_odds'] === null ? '-' : number_format((float) $p['offered_odds'], 2, ',', '.') ?></td>
                            <td class="num"><?= $p['expected_value'] === null ? '-' : '%' . number_format((float) $p['expected_value'] * 100, 1, ',', '.') ?></td>
                        </tr>
                    <?php endforeach; ?></tbody>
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
