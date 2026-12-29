<?php
use App\Odds\Decision;
use App\Odds\IddaaBulletin;
use App\Odds\OddsBook;

$currency = $bankroll['currency'] ?? 'TRY';
$profitText = static fn (array $p): string => (int) $p['settled'] === 0 ? '-' : ((float) $p['profit'] > 0 ? '+' : '') . money($p['profit'], $currency);
$profitClass = static fn (array $p): string => match ((float) $p['profit'] <=> 0.0) { 1 => 'gain', -1 => 'loss', default => '' };
$with = static fn (string ...$states): array => array_values(array_filter($today, static fn (array $m): bool => in_array($m['decision']['state'], $states, true)));
[$plays, $skips, $alone, $missing] = [$with('play'), $with('skip', 'weak'), count($with('alone')), count($with('none'))];
$list = static function (array $rows): void { foreach ($rows as $row): $decision = $row['decision']; ?>
    <article class="advice"><a class="pick-match" href="<?= isset($row['p_home']) ? '/futbol' : '/basketbol' ?>/mac?id=<?= (int) $row['id'] ?>"><strong><?= e($row['home']) ?> - <?= e($row['away']) ?></strong><span class="muted"><?= e(local_time($row['kickoff_at'], 'd.m H:i')) ?>, <?= e($row['league'] ?? 'NBA') ?></span></a><?php require __DIR__ . '/../analysis/decision.php'; ?></article>
<?php endforeach; };
?>
<section class="stage mb-4">
    <div>
        <h1>Bugün ne yapmalıyım?</h1>
        <p class="stage-value"><?= $plays !== [] ? count($plays) . ' bahis adayı' : ($skips !== [] ? 'Bugün oynama' : 'Şimdilik bekle') ?></p>
        <p><?php if ($plays !== []): ?>Önümüzdeki 24 saatte iddaa oranı yeterince yüksek olan maçlar aşağıda.
        <?php elseif ($skips !== []): ?>Önümüzdeki 24 saatte iddaa oranı olan <?= count($skips) ?> maça bakıldı, hiçbirinde oran yeterli değil.
        <?php elseif ($alone > 0): ?>Önümüzdeki 24 saatte iddaa oranı olan <?= $alone ?> maç var ama karşılaştırılacak güncel yabancı oran yok. Bunun için <a href="/veri-kaynaklari#oranlar">ücretsiz oran anahtarı</a> gerekir.
        <?php elseif ($missing > 0): ?>Önümüzdeki 24 saatte <?= $missing ?> maç var ama iddaa oranları henüz gelmedi. Oranlar her gün <?= IddaaBulletin::timesText() ?> saatlerinde okunur.
        <?php else: ?>Önümüzdeki 24 saatte tahmini olan maç yok.<?php endif; ?></p>
    </div>
    <div class="balls" aria-hidden="true"><?= icon('futbol', 150) ?><?= icon('basketbol', 190) ?></div>
</section>
<?php if ($strong > 0): ?><div class="alert alert-info"><strong><?= $strong ?> seçenekte iddaa oranı, yabancı piyasaya göre bile yüksek.</strong> Nadir görülür, <a href="/gunluk-analiz?spor=deger">listeye bakın</a>.</div><?php endif; ?>
<?php if ($plays !== []): ?>
<section class="panel mb-4">
    <h2><?= icon('bahisler', 44) ?>Bahis adayları</h2>
    <?php $list($plays); ?>
    <p class="muted mt-3 mb-0">Modelin para kazandırdığı henüz kanıtlanmadı. Sanal kasalarda yeterli sonuç birikene kadar gerçek para yatırmamanız önerilir.</p>
</section>
<?php endif; ?>
<section class="panel mb-4" id="alinanlar">
    <h2><?= icon('sanal', 44) ?>Sistemin aldığı sanal bahisler</h2>
    <?php if ($taken === []): ?><p>Sistem henüz bahis almadı. Oran gereken sınıra ulaşınca kendiliğinden alır ve burada saatiyle görünür.</p>
    <?php else: ?><div class="table-responsive"><table class="table value-table">
        <thead><tr><th>Maç</th><th>Aldığı bahis</th><th>Kasa</th><th class="num">Oran</th><th class="num">Tutar</th><th class="num">Durum</th></tr></thead>
        <tbody><?php foreach ($taken as $b): $profit = $b['payout'] - $b['stake']; ?><tr>
            <td><a href="<?= $b['sport'] === 'football' ? '/futbol' : '/basketbol' ?>/mac?id=<?= (int) $b['match_id'] ?>"><?= e($b['home']) ?> - <?= e($b['away']) ?></a><small>Maç <?= e(local_time($b['kickoff_at'], 'd.m H:i')) ?></small></td>
            <td><strong><?= e(OddsBook::label($b['market'], $b['side'], (float) $b['line_value'], $b['home'], $b['away'])) ?></strong><small><?= e(local_time($b['placed_at'], 'd.m H:i')) ?> alındı</small></td>
            <td data-label="Kasa"><?= Decision::SOURCES[$b['source']] ?></td><td data-label="Oran" class="num"><?= number($b['odds']) ?></td><td data-label="Tutar" class="num"><?= e(stake_text($b['stake'])) ?></td>
            <td data-label="Durum" class="num <?= $profit > 0 ? 'gain' : ($profit < 0 && $b['status'] === 'lost' ? 'loss' : '') ?>"><?= match ($b['status']) { 'pending' => 'Bekliyor', 'void' => 'İade', default => ($profit > 0 ? '+' : '') . e(money($profit)) } ?></td>
        </tr><?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
    <p class="muted mt-3 mb-0">iddaa oranları her gün <?= IddaaBulletin::timesText() ?> saatlerinde ve maçlara <?= IddaaBulletin::BEFORE_MINUTES ?> dakika kala okunur<?= $iddaaRead === null ? '' : '; son okuma ' . e(local_time($iddaaRead, 'd.m H:i')) ?>. İki okuma arasındaki değişim görülmez. <a href="/sanal-kasa">Bütün sanal bahisler</a></p>
</section>
<div class="row g-4">
    <div class="col-xl-7">
        <section class="panel">
            <h2><?= icon('analiz', 44) ?>Oynamayın</h2>
            <?php if ($skips === []): ?><p class="muted">Oranı yetersiz bulunan maç yok.</p><?php else: $list(array_slice($skips, 0, 5)); if (count($skips) > 5): ?>
            <details class="more"><summary>Diğer <?= count($skips) - 5 ?> maçı göster</summary><?php $list(array_slice($skips, 5)); ?></details><?php endif; endif; ?>
            <?php if ($alone > 0 && ($plays !== [] || $skips !== [])): ?><p class="muted mt-3 mb-0"><?= $alone ?> maçta karşılaştırılacak güncel yabancı oran yok, onlar için karar verilemiyor.</p><?php endif; ?>
            <?php if ($missing > 0 && ($plays !== [] || $skips !== [])): ?><p class="muted mt-3 mb-0"><?= $missing ?> maçın iddaa oranı henüz yok, onlar için karar verilemiyor.</p><?php endif; ?>
        </section>
    </div>
    <div class="col-xl-5">
        <section class="panel">
            <h2><?= icon('sanal', 44) ?>Sanal kasalar</h2>
            <dl class="pairs">
                <?php foreach (['iddaa' => 'iddaa oranlarıyla', 'piyasa' => 'Yurt dışı oranlarıyla'] as $code => $label): $a = $paper[$code]; $total = $a['balance'] + $a['waiting']; ?><div><dt><a href="/sanal-kasa?kasa=<?= $code ?>"><?= $label ?></a></dt><dd class="<?= $total > $a['initial_balance'] ? 'gain' : ($total < $a['initial_balance'] ? 'loss' : '') ?>"><?= e(money($total)) ?></dd></div><?php endforeach; ?>
            </dl>
            <h2 class="mt-4"><?= icon('kasa', 44) ?>Gerçek kasanız</h2>
            <?php if ($bankroll === null): ?><p class="muted mb-0">Açılmadı. Gerçek bahis kaydedecekseniz <a href="/kasa">Kasa Yönetimi'nden</a> başlangıç tutarınızı girin.</p><?php else: ?>
            <dl class="pairs mb-0">
                <div><dt>Güncel kasa</dt><dd><?= e(money($bankroll['balance'], $currency)) ?></dd></div>
                <?php foreach (['Bugün' => $profitDay, 'Bu ay' => $profitMonth, 'Toplam kazanç' => $profitTotal] as $label => $profit): ?><div><dt><?= $label ?></dt><dd class="<?= $profitClass($profit) ?>"><?= e($profitText($profit)) ?></dd></div><?php endforeach; ?>
                <div><dt>Kaydedilen gerçek bahis</dt><dd><?= $betCount ?></dd></div>
            </dl><?php endif; ?>
        </section>
    </div>
    <div class="col-12">
        <details class="panel fold"><summary>Son tahminler</summary>
            <p class="muted">Modelin bugüne kadar tahmin ettiği maç: <?= $predictionCount ?>. Sizin bugün başlattığınız analiz: <?= $analysesToday ?>. Bu tablo bahis önerisi değildir.</p>
            <?php if ($predictions !== []): ?>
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
        </details>
    </div>
    <div class="col-12">
        <details class="panel fold"><summary>Veri kaynakları ve kota</summary>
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
        </details>
    </div>
</div>
