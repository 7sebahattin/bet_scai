<?php
use App\Odds\OddsPapi;
use App\Services\LabService;

$percent = static fn (?float $v, int $decimals = 1): string => $v === null ? '-' : '<span class="text-nowrap">' . (round($v * 100, $decimals) < 0 ? '-' : '') . '%' . number(abs($v) * 100, $decimals) . '</span>';
$tone = static fn (?float $v): string => match (true) { $v === null || abs($v) < 0.0005 => '', $v > 0 => 'gain', default => 'loss' };
$day = static fn (string $utc): string => local_time($utc, 'd.m.Y');
$accuracy = $report['accuracy'];
$enough = LabService::ENOUGH;
$tax = LabService::TAX;
$rules = ['pinnacle' => ['Pinnacle\'dan yüksek oran', 'Bir şirketin oranı, Pinnacle\'ın o anki paysız oranını geçiyorsa oyna.'], 'model' => ['Modelimiz de onaylarsa', 'Sanal kasadaki kural: oran hem modelimize hem model ile Pinnacle\'ın ortasına göre artıdaysa oyna.']];
$name = LabService::TABS[$tab][2];
?>
<h1 class="page-title">Oran Laboratuvarı</h1>
<p class="lead-text">Biten maçların geçmiş oranlarıyla yöntemleri sınar. Buradaki hiçbir satır bahis önerisi değildir.</p>
<?php if (!$hasKey): ?>
<section class="panel empty mb-4"><?= icon('veritabani', 120) ?><h2>Geçmiş oranlar için anahtar gerekiyor</h2><p>Ücretsiz OddsPapi anahtarını Veri Kaynakları sayfasına girince maçlar ve oranları kendiliğinden inmeye başlar.</p><a class="btn btn-main" href="/veri-kaynaklari#oddspapi">Anahtarı gir</a></section>
<?php elseif ($progress['linked'] === 0): ?>
<section class="panel empty mb-4"><?= icon('veritabani', 120) ?><h2>Maç listesi bekleniyor</h2><p>Anahtar kayıtlı. Önce maç listeleri, sonra geçmiş oranlar iner. İndirmeyi zamanlayıcı yapar.</p><a class="btn btn-quiet" href="/veri-kaynaklari">Veri Kaynakları</a></section>
<?php elseif ($progress['done'] < $progress['linked']): ?>
<section class="panel mb-4"><h2>Arşiv doluyor</h2>
    <progress class="w-100" max="<?= $progress['linked'] ?>" value="<?= $progress['first'] ?>" aria-label="Geçmiş oranı inen maçlar"></progress>
    <p class="mb-0"><?= number($progress['linked'], 0) ?> maçın <?= number($progress['first'], 0) ?> tanesinde ilk üç şirket, <?= number($progress['done'], 0) ?> tanesinde bütün şirketler tamam. Kalanı yaklaşık <?= $progress['hours'] ?> saat sürer; sayılar bu sırada değişir.<?php if ($progress['message'] !== ''): ?> <span class="muted">Son tur: <?= e($progress['message']) ?></span><?php endif; ?></p></section>
<?php endif; ?>
<nav class="tabs" aria-label="Market"><?php foreach (LabService::TABS as $key => $t): ?><a href="/laboratuvar?market=<?= $key ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= e($t[2]) ?></a><?php endforeach; ?></nav>
<?php if ($report['matches'] === 0): ?>
<section class="panel empty"><h2>Bu markette henüz geçmiş oran yok</h2><p>Oranlar indikçe sınav sonuçları burada görünür.</p></section>
<?php else: ?>
<p>Bu markette <?= number($report['matches'], 0) ?> maç var (<?= $day($report['from']) ?> - <?= $day($report['to']) ?>). Ayarlar <?= $day(LabService::SPLIT) ?> öncesindeki maçlarla seçilir (seçim dönemi), karar yalnızca sonraki maçlara göre verilir (sınav dönemi).</p>

<section class="panel mb-4">
    <h2><?= icon('modeller', 44) ?>Modelimiz Pinnacle'dan iyi mi?</h2>
    <?php if ($accuracy['count'] < $enough): ?><p class="mb-0"><strong>Henüz karar verilemez.</strong> Sınav döneminde <?= $accuracy['count'] ?> maç var, en az <?= $enough ?> gerekir.</p>
    <?php else: $against = $accuracy['against']; $gain = $accuracy['gain']; ?>
    <p><?= match (true) {
        $against['mean'] > $against['error'] => '<strong class="gain">Evet.</strong> Modelin yüzdeleri, Pinnacle\'ın 24 saat önceki oranından daha isabetli çıktı.',
        $against['mean'] < -$against['error'] => '<strong class="loss">Hayır.</strong> Pinnacle\'ın 24 saat önceki oranı modelimizden daha isabetli çıktı.',
        default => '<strong>Belli değil.</strong> Aradaki fark şansla açıklanabilir.',
    } ?> <?php if ($accuracy['weight'] === null): ?>Karışım denemesi için seçim döneminde en az <?= $enough ?> maç gerekir.<?php elseif ($accuracy['weight'] === 0.0): ?>Seçim döneminde modele pay vermek işe yaramadı; en iyi karışım yalnızca Pinnacle oldu.<?php else: ?>Seçim döneminde en iyi karışım %<?= number($accuracy['weight'] * 100, 0) ?> model oldu. Bu karışım sınavda Pinnacle'ı <?= match (true) { $gain['mean'] > $gain['error'] => '<strong class="gain">geçti</strong>', $gain['mean'] < -$gain['error'] => '<strong class="loss">geçemedi, kötüleştirdi</strong>', default => '<strong>kesin olarak geçemedi</strong>; fark şans kadar' } ?>.<?php endif; ?></p>
    <div class="table-responsive"><table class="table compact"><thead><tr><th>Tahmin</th><th class="num">Hata (Log Loss)</th></tr></thead><tbody>
        <tr><td>Modelimiz</td><td class="num"><?= number($accuracy['model'], 4) ?></td></tr>
        <tr><td>Pinnacle, 24 saat önce</td><td class="num"><?= number($accuracy['pinnacle'], 4) ?></td></tr>
        <?php if ($accuracy['mix'] !== null && $accuracy['weight'] > 0): ?><tr><td>Karışım</td><td class="num"><?= number($accuracy['mix'], 4) ?></td></tr><?php endif; ?>
        <?php if ($accuracy['closing'] !== null): ?><tr><td>Pinnacle, kapanış</td><td class="num"><?= number($accuracy['closing'], 4) ?></td></tr><?php endif; ?>
    </tbody></table></div>
    <p class="muted mb-0">Sınav dönemindeki <?= number($accuracy['count'], 0) ?> maç. Düşük olan iyidir. Kapanış, maç başlamadan önceki son orandır; genelde en isabetlisidir ama ona göre oynanamaz.</p>
    <?php endif; ?>
</section>

<section class="panel mb-4">
    <h2><?= icon('performans', 44) ?>Bu kurallarla oynasaydık ne olurdu?</h2>
    <p class="muted">Maçtan 24 saat önce, şirketlerin en yüksek oranıyla, maç başına en çok bir bahis ve hep 1 birim. Sınav dönemi.</p>
    <?php foreach ($rules as $key => [$title, $text]): $r = $report['rules'][$key]; $x = $r['exam']; ?>
    <h3 class="section-title"><?= e($title) ?></h3>
    <p><?= e($text) ?> <?= match ($r['state']) {
        'few' => "<strong>Henüz karar verilemez:</strong> kapanış oranı bilinen {$x['measured']} bahis var, en az $enough gerekir.",
        'taxed' => '<strong class="gain">Sınavı geçti, vergiden sonra da artıda.</strong> Alınan oranlar kapanışta lehimize kalmış.',
        'good' => '<strong class="gain">Vergisiz sınavı geçti,</strong> ama avantaj %' . number($tax * 100, 1) . ' vergiyi kesin olarak karşılamıyor.',
        'bad' => '<strong class="loss">Bu işe yaramıyor.</strong> Alınan oranlar kapanışta aleyhimize kalmış.',
        default => '<strong>İşe yaradığı gösterilemedi.</strong> Kapanışa göre avantaj şanstan ayırt edilemiyor.',
    } ?></p>
    <?php if ($x['count'] > 0): ?>
    <div class="table-responsive"><table class="table compact"><thead><tr><th>Bahis</th><th class="num">Kazanan</th><th class="num">Net birim</th><th class="num">Getiri</th><th class="num">Vergili getiri</th><th class="num">Kapanışa göre avantaj</th></tr></thead><tbody>
        <tr><td><?= $x['count'] ?></td><td class="num"><?= $x['won'] ?></td><td class="num <?= $tone($x['profit']) ?>"><?= number($x['profit'], 1) ?></td><td class="num <?= $tone($x['roi']) ?>"><?= $percent($x['roi']) ?></td><td class="num <?= $tone($x['roi'] === null ? null : $x['roi'] - $tax) ?>"><?= $percent($x['roi'] === null ? null : $x['roi'] - $tax) ?></td><td class="num <?= $tone($x['clv']) ?>"><?= $percent($x['clv']) ?></td></tr>
    </tbody></table></div>
    <?php endif; ?>
    <details class="mb-3"><summary>Kural nasıl ayarlandı?</summary>
        <p class="mt-2">En az avantaj sınırı seçim dönemindeki maçlarda denendi. Seçilen: <strong><?= $percent($r['threshold'], 0) ?></strong>.</p>
        <div class="table-responsive"><table class="table compact"><thead><tr><th>En az avantaj</th><th class="num">Bahis</th><th class="num">Getiri</th><th class="num">Kapanışa göre avantaj</th></tr></thead><tbody><?php foreach ($r['tried'] as $t): ?><tr><td><?= $percent($t['threshold'], 0) ?></td><td class="num"><?= $t['count'] ?></td><td class="num"><?= $percent($t['roi']) ?></td><td class="num"><?= $percent($t['clv']) ?></td></tr><?php endforeach; ?></tbody></table></div></details>
    <?php endforeach; ?>
    <?php if (count($report['rules']['pinnacle']['points']) > 1): ?>
    <h3 class="section-title">Pinnacle'dan yüksek oran kuralı, gün gün</h3>
    <div class="chart"><canvas id="lab-grafigi" role="img" aria-label="Sınav döneminde birikmiş kazanç ve kapanış oranına göre beklenen kazanç" data-points="<?= e(json_encode($report['rules']['pinnacle']['points'], JSON_THROW_ON_ERROR)) ?>"></canvas></div>
    <p class="muted mt-2">Gerçekleşen çizgi şansla dalgalanır, beklenen çizgi yöntemin kendisini gösterir. İkisi uzun vadede birbirine yaklaşır.</p>
    <?php endif; ?>
    <?php if ($report['all']['count'] > 0): ?><p class="mb-0"><strong>Kıyas:</strong> hiç seçmeden bütün seçeneklere en yüksek oranla oynansaydı getiri <?= $percent($report['all']['roi']) ?> olurdu. Vergi, tutarın %<?= number($tax * 100, 1) ?>'ü sayılır (Almanya'daki oran); bazı şirketler bunu oyuncudan almaz.</p><?php endif; ?>
</section>

<section class="panel mb-4">
    <h2><?= icon('bahisler', 44) ?>Hangi şirket iyi oran veriyor?</h2>
    <?php if ($report['books'] === []): ?><p class="mb-0">Pinnacle'ın 24 saat önceki oranı olan maç yok.</p><?php else: ?>
    <div class="table-responsive"><table class="table compact"><thead><tr><th>Şirket</th><th class="num">Maç</th><th class="num">Payı</th><th class="num">Pinnacle'ı geçen</th><th class="num">Geçince avantaj</th><th class="num">Vergiden sonra da geçen</th></tr></thead><tbody>
        <?php foreach ($report['books'] as $code => $b): ?><tr><td><?= $code === 'best' ? '<strong>Hepsinin en iyisi</strong>' : e($names[$code] ?? $code) ?></td><td class="num"><?= $b['count'] ?></td><td class="num"><?= $percent($b['margin']) ?></td><td class="num"><?= $code === 'pinnacle' ? '-' : $percent($b['above']) ?></td><td class="num"><?= $code === 'pinnacle' ? '-' : $percent($b['edge']) ?></td><td class="num"><?= $code === 'pinnacle' ? '-' : $percent($b['taxed']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <p class="muted mb-0">Pay, şirketin orana eklediği kesintidir; düşük olan iyidir. "Pinnacle'ı geçen", maçtan 24 saat önce Pinnacle'ın paysız oranından yüksek veren seçeneklerin yüzdesidir. Sürekli iyi oran bulan hesapların bahis sınırını düşüren şirketler vardır; bu tablo onu göstermez.</p><?php endif; ?>
</section>
<p class="muted mb-0">Geçmiş oranlar OddsPapi'den gelir ve <?= $day(OddsPapi::ARCHIVE_FROM . ' 00:00:00') ?> tarihinde başlar. Model tahminleri, her maç için yalnızca o günden önceki sonuçlarla yeniden hesaplanır.</p>
<?php endif; ?>
