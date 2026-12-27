<?php
use App\Odds\OddsBook;

/** Beklenen: $match, $prediction, $odds (OddsBook::read çıktısından bu maçın oranları), $sites, $football. */
$open = $match['status'] === 'scheduled' && ($match['kickoff_at'] === null || $match['kickoff_at'] > utc_now());
$titles = $football ? ['1X2' => 'Maç sonucu', 'TOTAL' => 'Toplam gol'] : ['HANDICAP' => 'Kazanan ve handikap', 'TOTAL' => 'Toplam sayı'];
$percent = static fn (?float $p): string => $p === null ? '-' : '%' . number($p * 100, 0);
$signed = static fn (?float $v): string => $v === null ? '-' : ($v >= 0 ? '+%' : '-%') . number(abs($v) * 100, 1);
$tone = static fn (?float $v): string => $v === null ? '' : ($v > 0 ? 'gain' : 'loss');
$input = static fn (string $name, string $label): string => '<div><label for="' . $name . '">' . e($label) . '</label><input class="form-control" id="' . $name . '" name="' . $name . '" inputmode="decimal" autocomplete="off"></div>';
$sources = ['iddaa' => "iddaa oranı", 'AVG' => 'Yabancı sitelerin ortalaması (kıyas için)', 'pinnacle' => 'Pinnacle, yabancı site (kıyas için)'];
?>
<section class="panel mb-4" id="oranlar">
    <h2><?= icon('bahisler', 44) ?>Oranlar ve değer</h2>
    <?php if ($odds === []): ?><p class="muted"><?= $open ? 'Bu maçın iddaa oranı henüz yok. Maç bültene girince 09.00\'dan sonraki günlük okumada eklenir.' : 'Bu maç için maç öncesi oran kaydedilmemiş.' ?></p>
    <?php else: ?>
    <?php if ($open && !array_any($odds, static fn (array $g): bool => $g['code'] === 'iddaa')): ?><div class="alert alert-warning"><strong>Bu maçın iddaa oranı henüz yok.</strong> Aşağıdaki yabancı oranlar yalnızca kıyas içindir. iddaa oranı, maç bültene girince 09.00'dan sonraki günlük okumada eklenir.</div><?php endif; ?>
    <?php foreach ($titles as $code => $title): $groups = array_filter($odds, static fn (array $g): bool => $g['market'] === $code); if ($groups === []) { continue; } ?>
    <h3><?= $title ?></h3>
    <div class="table-responsive"><table class="table value-table">
        <thead><tr><th>Seçenek</th><th class="num">Oran</th><th class="num">Piyasa</th><th class="num">Model</th><th class="num">Değer</th><th class="num">Temkinli değer</th><?= $open ? '<th><span class="visually-hidden">İşlem</span></th>' : '' ?></tr></thead>
        <?php foreach ($groups as $group): ?>
        <tbody<?= $group['code'] === 'iddaa' ? ' class="iddaa"' : '' ?>>
            <tr class="group"><th colspan="7" scope="rowgroup"><?= e($sources[$group['code']] ?? $group['bookmaker'] . ' (sizin yazdığınız)') ?>, <?= e(local_time($group['captured_at'], 'd.m H:i')) ?><?= $group['margin'] === null ? '' : ', marj %' . number($group['margin'] * 100, 1) ?></th></tr>
            <?php foreach ($group['options'] as $side => $o): ?><tr>
                <td><?= e(OddsBook::label($code, $side, $o['line'], $match['home'], $match['away'])) ?></td><td data-label="Oran" class="num"><strong><?= number($o['odds']) ?></strong></td>
                <td data-label="Piyasa" class="num"><?= $percent($o['market']) ?></td><td data-label="Model" class="num"><?= $percent($o['p']) ?></td>
                <td data-label="Değer" class="num <?= $tone($o['ev']) ?>"><?= $signed($o['ev']) ?></td><td data-label="Temkinli değer" class="num <?= $tone($o['safe_ev']) ?>"><?= $signed($o['safe_ev']) ?></td>
                <?php if ($open): ?><td class="act"><a href="/bahisler/ekle?<?= e(http_build_query(['mac' => $match['id'], 'secim' => "$code:$side", 'cizgi' => str_replace('.', ',', (string) $o['line'])] + ($group['is_manual'] || $group['code'] === 'iddaa' ? ['oran' => str_replace('.', ',', (string) $o['odds']), 'site' => $group['code'] === 'manual' ? '' : $group['bookmaker']] : []))) ?>">Bahis kaydet</a></td><?php endif; ?>
            </tr><?php endforeach; ?>
        </tbody>
        <?php endforeach; ?>
    </table></div>
    <?php endforeach; ?>
    <p class="muted mt-3"><strong>Değer</strong>, model haklıysa 100 liralık bahsin uzun vadede ortalama getirisidir. <strong>Temkinli değer</strong> modelle piyasanın ortasını alır; ikisi de artıda değilse seçenek değerli sayılmaz. %10'dan büyük değer çoğu zaman modelin bilmediği bir haberi (sakatlık, kadro) gösterir.</p>
    <?php if (array_any($odds, static fn (array $g): bool => !$g['is_manual'])): ?><p class="muted">iddaa oranı günde bir kez alınan standart orandır; sitenizde şu an gördüğünüz farklıysa elle girebilirsiniz.</p><?php endif; ?>
    <?php endif; ?>
    <?php if ($prediction === null && $odds !== []): ?><p class="muted">Değer hesabı için önce maçı analiz edin.</p><?php endif; ?>
    <?php if ($open): ?>
    <details class="mt-3"><summary>Oranı elle gir</summary>
    <form method="post" action="/oranlar" class="odds-form"><?= csrf_field() ?><input type="hidden" name="mac" value="<?= (int) $match['id'] ?>">
        <?php if ($football): ?>
            <?= $input('oran_1x2_home', 'MS 1') . $input('oran_1x2_draw', 'MS X') . $input('oran_1x2_away', 'MS 2') . $input('oran_total_over', '2.5 Üst') . $input('oran_total_under', '2.5 Alt') ?>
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
