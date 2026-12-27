<?php
$statuses = ['active' => 'Kullanımda', 'candidate' => 'Onayınızı bekliyor', 'retired' => 'Kullanılmıyor'];
$markets = $sport === 'futbol' ? ['1X2' => 'Maç sonucu', 'TOTAL' => '2.5 Alt / Üst'] : ['HANDICAP' => 'Maçı kazanan', 'TOTAL' => 'Toplam sayı'];
$labels = [
    'half_life' => 'Eski maçın ağırlığının yarıya indiği gün', 'shrink' => 'Az maçı olan takımı ortalamaya çekme', 'new_attack' => 'Lige yeni çıkanın hücumu', 'new_defence' => 'Lige yeni çıkanın yediği', 'total_spread' => 'Toplamda takım farklarının payı',
    'elo_k' => 'Elo: tek maçın etkisi', 'elo_home' => 'Elo: ev sahibi avantajı', 'elo_new' => 'Elo: yeni takımın eksiği', 'elo_slope' => 'Elo: puan farkının etkisi', 'elo_win' => 'Elo: galibiyet sabiti', 'elo_draw' => 'Elo: beraberlik sabiti',
    'weight_poisson' => 'Poisson payı', 'weight_dixon_coles' => 'Dixon-Coles payı', 'weight_elo' => 'Elo payı', 'elo_carry' => 'Elo: yeni sezona kalan', 'elo_per_point' => 'Elo: bir sayının karşılığı', 'learn' => 'Hücum/savunma: tek maçın etkisi',
    'carry' => 'Hücum/savunma: yeni sezona kalan', 'home_points' => 'Ev sahibinin sayı avantajı', 'league_learn' => 'Lig ortalamasının güncellenme hızı', 'tired_home' => 'Yorgun ev sahibinin kaybı', 'tired_away' => 'Yorgun deplasmanın kaybı', 'sd_margin' => 'Farkın tipik hatası', 'sd_total' => 'Toplamın tipik hatası',
];
$date = static fn (?string $d): string => $d === null ? '-' : date('d.m.Y', (int) strtotime($d));
$plain = static fn (float $v): string => rtrim(rtrim(number($v, 4), '0'), ',');
$byId = array_column($versions, null, 'id');
$form = static fn (int $id, string $action, string $label, string $class): string => '<form method="post" action="/modeller">' . csrf_field() . '<input type="hidden" name="spor" value="' . e($sport) . '"><input type="hidden" name="surum" value="' . $id . '"><button class="btn ' . $class . '" name="islem" value="' . $action . '">' . $label . '</button></form>';
?>
<h1 class="page-title">Model Yönetimi</h1>
<?php $path = '/modeller'; require __DIR__ . '/../analysis/sports.php'; ?>
<?php if ($running !== null): ?>
<section class="panel sync mb-4" data-search="<?= e(App\Security\Csrf::token()) ?>">
    <?= icon('modeller', 96) ?>
    <div><h2><?= $running['sport'] === 'football' ? 'Futbol' : 'NBA' ?> için yeni sürüm aranıyor</h2>
        <p data-search-text aria-live="polite">Ayarlar deneniyor</p><progress max="1" value="0" aria-label="Arama ilerlemesi"></progress>
        <p class="muted">Birkaç dakika sürer. Bu sayfa açık kalmalı; kapatırsanız hosting zamanlayıcısı kuruluysa o sürdürür, değilse sayfayı açınca kaldığı yerden devam eder.</p>
        <form method="post" action="/modeller"><?= csrf_field() ?><input type="hidden" name="spor" value="<?= e($sport) ?>"><button class="btn btn-quiet" name="islem" value="durdur">Aramayı durdur</button></form></div>
</section>
<?php else: ?>
<section class="panel sync mb-4">
    <?= icon('modeller', 96) ?>
    <div><h2>Daha iyi ayar ara</h2>
        <p>Sistem model ayarlarını önceki iki yılın maçlarıyla dener, en iyisini son 120 günün maçlarında sınar. Kullanılan sürümü kendiliğinden değiştirmez, kararı siz verirsiniz.</p>
        <?php if ($last !== null): ?><p>Son arama <?= e(local_time($last['finished_at'])) ?><?= $last['candidate'] === null ? '' : ', sürüm ' . e($last['candidate']) ?>: <?= e($last['message']) ?></p><?php endif; ?>
        <?php if ($obstacle !== null): ?><p class="muted mb-0"><?= e($obstacle) ?></p>
        <?php else: ?><form method="post" action="/modeller"><?= csrf_field() ?><input type="hidden" name="spor" value="<?= e($sport) ?>"><button class="btn btn-main" name="islem" value="ara">Yeni sürüm ara</button></form><?php endif; ?></div>
</section>
<?php endif; ?>
<?php foreach ($versions as $v): $o = $v['overall']; $old = $o === null ? null : ($byId[$o['baseline_id']] ?? null); $first = $v['tests'] === [] ? null : reset($v['tests']); ?>
<section class="panel mb-4">
    <h2>Sürüm <?= e($v['version']) ?> <span class="badge-state <?= e($v['status']) ?>"><?= $v['status'] === 'retired' && $v['approved_at'] === null ? 'Elendi' : $statuses[$v['status']] ?></span></h2>
    <p><?= e($v['description']) ?>. Ayarları <?= e($date($v['trained_from'])) ?> - <?= e($date($v['trained_to'])) ?> arasındaki maçlarla seçildi. <?= $v['predictions'] ?> maçta tahmin üretti.</p>
    <?php if ($o !== null): $p = (float) $o['p_value']; ?>
    <p><?php if ($v['status'] === 'retired' && $v['approved_at'] === null): ?>Sürüm <?= e($o['baseline']) ?> ile aynı maçlarda karşılaştırıldı ve kullanılmadı.
        <?php elseif ($p < 0.05): ?><strong class="gain">Sürüm <?= e($o['baseline']) ?> ile aynı maçlarda daha iyi.</strong> Bu farkın şansla çıkma olasılığı <?= $p < 0.01 ? '%1\'den az' : 'yaklaşık %' . number($p * 100, 0) ?>.
        <?php else: ?><strong>Sürüm <?= e($o['baseline']) ?>'dan biraz iyi, ama fark kesin değil.</strong> Bu kadar fark şansla da çıkabilir (yaklaşık %<?= number($p * 100, 0) ?>). Acele etmenize gerek yok; eski sürümde kalmak da doğru bir karardır.<?php endif; ?></p>
    <?php endif; ?>
    <?php if ($first !== null): ?>
    <div class="table-responsive"><table class="table compact"><thead><tr><th>Sınav, Log Loss</th><th class="num">Bu sürüm</th><?php if ($o !== null): ?><th class="num">Sürüm <?= e($o['baseline']) ?></th><?php endif; ?><th class="num">Geçmiş ortalama</th></tr></thead><tbody>
        <?php foreach ($markets as $code => $name): $t = $v['tests'][$code] ?? null; if ($t !== null): ?><tr><td><?= e($name) ?></td><td class="num"><strong><?= number($t['log_loss'], 4) ?></strong></td><?php if ($o !== null): ?><td class="num"><?= number($t['calibration']['old_log_loss'], 4) ?></td><?php endif; ?><td class="num"><?= number($t['calibration']['base_log_loss'], 4) ?></td></tr><?php endif; endforeach; ?></tbody></table></div>
    <p class="muted">Düşük olan iyidir. <?= e($date($first['test_from'])) ?> - <?= e($date($first['test_to'])) ?> arasındaki <?= number($first['sample_size'], 0) ?> maç; ayar seçiminde kullanılmadı, her maç yalnızca o günden önceki sonuçlarla tahmin edildi.</p>
    <?php endif; ?>
    <?php if ($v['status'] !== 'active' && ($v['status'] === 'candidate' || $v['approved_at'] !== null)): ?><div class="actions">
        <?php if ($v['status'] === 'candidate'): ?><?= $form((int) $v['id'], 'onayla', 'Bu sürümü kullan', 'btn-main') ?><?= $form((int) $v['id'], 'reddet', 'Reddet', 'btn-quiet') ?><?php else: ?><?= $form((int) $v['id'], 'onayla', 'Bu sürüme dön', 'btn-quiet') ?><?php endif; ?></div><?php endif; ?>
    <details><summary>Ayarları göster</summary><div class="table-responsive"><table class="table compact"><thead><tr><th>Ayar</th><th class="num">Değer</th><?php if ($old !== null): ?><th class="num">Sürüm <?= e($o['baseline']) ?></th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($labels as $key => $label): if (isset($v['parameters'][$key])): $changed = $old !== null && $old['parameters'][$key] !== $v['parameters'][$key]; ?><tr><td><?= $changed ? '<strong>' . e($label) . '</strong>' : e($label) ?></td><td class="num"><?= $changed ? '<strong>' . $plain($v['parameters'][$key]) . '</strong>' : $plain($v['parameters'][$key]) ?></td><?php if ($old !== null): ?><td class="num"><?= $plain($old['parameters'][$key]) ?></td><?php endif; ?></tr><?php endif; endforeach; ?></tbody></table></div></details>
</section>
<?php endforeach; ?>
