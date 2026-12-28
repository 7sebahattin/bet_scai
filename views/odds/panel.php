<?php
use App\Odds\Decision;
use App\Odds\OddsBook;

/** Beklenen: $match, $prediction, $odds (OddsBook::read çıktısından bu maçın oranları), $sites, $football. */
$open = $match['status'] === 'scheduled' && ($match['kickoff_at'] === null || $match['kickoff_at'] > utc_now());
$titles = $football ? ['1X2' => 'Maç sonucu', 'TOTAL' => 'Toplam gol', 'BTTS' => 'Karşılıklı gol'] : ['HANDICAP' => 'Kazanan ve handikap', 'TOTAL' => 'Toplam sayı'];
$percent = static fn (?float $p): string => $p === null ? '-' : '%' . number($p * 100, 0);
$signed = static fn (?float $v): string => $v === null ? '-' : ($v >= 0 ? '+%' : '-%') . number(abs($v) * 100, 1);
$tone = static fn (?float $v): string => $v === null ? '' : ($v > 0 ? 'gain' : 'loss');
$input = static fn (string $name, string $label): string => '<div><label for="' . $name . '">' . e($label) . '</label><input class="form-control" id="' . $name . '" name="' . $name . '" inputmode="decimal" autocomplete="off"></div>';
$sources = ['iddaa' => "iddaa oranı", 'AVG' => 'Yabancı sitelerin ortalaması (kıyas için)', 'pinnacle' => 'Pinnacle, yabancı site (kıyas için)', 'onexbet' => '1xBet, yabancı site (kıyas için)', 'tempobet' => 'Tempobet, yabancı site (kıyas için)'];
$playable = Decision::groups($odds, 'iddaa');
?>
<section class="panel mb-4" id="oranlar">
    <h2><?= icon('bahisler', 44) ?>Bütün oranlar</h2>
    <?php if ($odds === []): ?><p class="muted"><?= $open ? 'Bu maçın iddaa oranı henüz yok. Maça 24 saatten az kala, bültendeyse kendiliğinden eklenir.' : 'Bu maç için maç öncesi oran kaydedilmemiş.' ?></p>
    <?php else: ?>
    <?php if ($open && !array_any($odds, static fn (array $g): bool => $g['code'] === 'iddaa')): ?><div class="alert alert-warning"><strong>Bu maçın iddaa oranı henüz yok.</strong> Aşağıdaki yabancı oranlar yalnızca kıyas içindir. iddaa oranı, maça 24 saatten az kala, bültendeyse kendiliğinden eklenir.</div><?php endif; ?>
    <?php foreach ($titles as $code => $title): $groups = array_filter($odds, static fn (array $g): bool => $g['market'] === $code); if ($groups === []) { continue; } ?>
    <h3><?= $title ?></h3>
    <?php $watched = in_array($code, Decision::WATCHED, true); if ($watched): ?><p class="muted">Bilgi için gösterilir, bahis önerilmez. Geçmiş maçlarda modelin karşılıklı gol tahmini, lig ortalamasından daha iyi çıkmadı.</p><?php endif; ?>
    <div class="table-responsive"><table class="table value-table">
        <thead><tr><th>Seçenek</th><th class="num">Oran</th><th class="num">Gereken en az</th><th class="num">Modele göre</th><th class="num">Piyasaya göre</th><th class="num">Değer</th><th>Karar</th><?= $open ? '<th><span class="visually-hidden">İşlem</span></th>' : '' ?></tr></thead>
        <?php foreach ($groups as $group): ?>
        <tbody<?= $group['code'] === 'iddaa' ? ' class="iddaa"' : '' ?>>
            <tr class="group"><th colspan="8" scope="rowgroup"><?= e($sources[$group['code']] ?? $group['bookmaker'] . ' (sizin yazdığınız)') ?>, <?= e(local_time($group['captured_at'], 'd.m H:i')) ?><?= $group['margin'] === null ? '' : ', marj %' . number($group['margin'] * 100, 1) ?></th></tr>
            <?php foreach ($group['options'] as $side => $o): ?><tr>
                <td><?= e(OddsBook::label($code, $side, $o['line'], $match['home'], $match['away'])) ?></td><td data-label="Oran" class="num"><strong><?= number($o['odds']) ?></strong></td>
                <?php $value = $watched ? null : Decision::value($o); $needed = $watched ? null : Decision::needed($o); $plays = $prediction !== null && Decision::plays($o, $prediction['confidence']); ?><td data-label="Gereken en az" class="num"><?= $needed === null ? '-' : number($needed) ?></td>
                <td data-label="Modele göre" class="num"><?= $percent($o['p']) ?></td><td data-label="Piyasaya göre" class="num"><?= $percent($o['market']) ?></td><td data-label="Değer" class="num <?= $tone($value) ?>"><?= $signed($value) ?></td>
                <td data-label="Karar"><?= $watched ? 'İzleniyor' : (!in_array($group, $playable, true) ? 'Kıyas' : ($value === null ? '-' : ($plays ? '<strong class="gain">Oynanabilir</strong>' : 'Oynama'))) ?></td>
                <?php if ($open): ?><td class="act"><a href="/bahisler/ekle?<?= e(http_build_query(['mac' => $match['id'], 'secim' => "$code:$side", 'cizgi' => str_replace('.', ',', (string) $o['line'])] + ($group['is_manual'] || $group['code'] === 'iddaa' ? ['oran' => str_replace('.', ',', (string) $o['odds']), 'site' => $group['code'] === 'manual' ? '' : $group['bookmaker']] : []))) ?>">Bahis kaydet</a></td><?php endif; ?>
            </tr><?php endforeach; ?>
        </tbody>
        <?php endforeach; ?>
    </table></div>
    <?php endforeach; ?>
    <p class="muted mt-3"><strong>Oran, gereken en az orandan yüksekse</strong> bahis oynanabilir. Yüzdeler, bahsin modele ve bahis piyasasına göre tutma ihtimalidir. Değer, 100 liralık bahsin uzun vadede ortalama kaç lira kazandırıp kaybettireceğidir; %10'dan büyükse çoğu zaman modelin bilmediği bir sakatlık ya da kadro haberi vardır.</p>
    <?php if (array_any($odds, static fn (array $g): bool => !$g['is_manual'])): ?><p class="muted">iddaa oranı günde birkaç kez ve maçtan yarım saat önce alınan standart orandır; sitenizde şu an gördüğünüz farklıysa elle girebilirsiniz.</p><?php endif; ?>
    <?php endif; ?>
    <?php if ($prediction === null && $odds !== []): ?><p class="muted">Değer hesabı için önce maçı analiz edin.</p><?php endif; ?>
    <?php if ($open): ?>
    <details class="mt-3"><summary>Oranı elle gir</summary>
    <form method="post" action="/oranlar" class="odds-form"><?= csrf_field() ?><input type="hidden" name="mac" value="<?= (int) $match['id'] ?>">
        <?php if ($football): ?>
            <?= $input('oran_1x2_home', 'MS 1') . $input('oran_1x2_draw', 'MS X') . $input('oran_1x2_away', 'MS 2') . $input('oran_total_over', '2.5 Üst') . $input('oran_total_under', '2.5 Alt') . $input('oran_btts_yes', 'KG Var') . $input('oran_btts_no', 'KG Yok') ?>
        <?php else: ?>
            <?= $input('oran_winner_home', $match['home'] . ' kazanır') . $input('oran_winner_away', $match['away'] . ' kazanır') ?>
            <fieldset><legend>Handikap</legend><?= $input('cizgi_handicap', $match['home'] . ' çizgisi') . $input('oran_handicap_home', $match['home'] . ' oranı') . $input('oran_handicap_away', $match['away'] . ' oranı') ?></fieldset>
            <fieldset><legend>Toplam sayı</legend><?= $input('cizgi_total', 'Çizgi') . $input('oran_total_over', 'Üst oranı') . $input('oran_total_under', 'Alt oranı') ?></fieldset>
        <?php endif; ?>
        <div class="site"><label for="site">Bahis sitesi (isteğe bağlı)</label><input class="form-control" id="site" name="site" maxlength="60" list="siteler"></div>
        <button class="btn btn-main">Oranları kaydet</button>
        <datalist id="siteler"><?php foreach ($sites as $site): ?><option value="<?= e($site) ?>"><?php endforeach; ?></datalist>
    </form>
    <p class="muted small mt-2 mb-0">Bilmediğiniz kutuyu boş bırakabilirsiniz. Marj için bir marketin bütün oranları gerekir. Yazdığınız oran iddaa oranının önüne geçer.</p></details>
    <?php endif; ?>
</section>
