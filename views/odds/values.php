<?php
use App\Odds\IddaaBulletin;
use App\Odds\OddsBook;

$signed = static fn (?float $v): string => $v === null ? '-' : ($v >= 0 ? '+%' : '-%') . number(abs($v) * 100, 1);
$tone = static fn (?float $v): string => $v === null ? '' : ($v > 0 ? 'gain' : 'loss');
$cells = static function (array $r): void { ?><td><a href="<?= $r['football'] ? '/futbol' : '/basketbol' ?>/mac?id=<?= (int) $r['match_id'] ?>#oranlar"><?= e($r['home']) ?> - <?= e($r['away']) ?></a><small><?= e($r['kickoff_at'] !== null ? local_time($r['kickoff_at'], 'd.m H:i') : date('d.m', (int) strtotime($r['match_date']))) ?>, <?= e($r['league']) ?></small></td><td><?= e(OddsBook::label($r['market_code'], $r['side'], $r['line'], $r['home'], $r['away'])) ?><?php if ($r['confidence'] === 'low'): ?><small class="loss">Güven düşük</small><?php endif; ?></td><?php };
$text = static fn (?float $v): string => $v === null ? '' : number($v);
$filtered = array_filter($filters, static fn (mixed $v): bool => $v !== null && $v !== '' && $v !== 0) !== [];
$table = static function (array $rows) use ($cells, $signed, $tone): void { ?>
    <div class="table-responsive"><table class="table value-table">
        <thead><tr><th>Maç</th><th>Seçenek</th><th class="num">Oran</th><th class="num">Gereken en az</th><th class="num">Yurt dışı</th><th class="num">Modele göre</th><th class="num">Değer</th></tr></thead>
        <tbody><?php foreach ($rows as $r): ?><tr>
            <?php $cells($r); ?>
            <td data-label="Oran" class="num"><strong><?= number($r['odds']) ?></strong><small><?= e($r['bookmaker']) ?></small></td>
            <td data-label="Gereken en az" class="num"><?= $r['needed'] === null ? '-' : number($r['needed']) ?></td>
            <td data-label="Yurt dışı" class="num"><?= $r['average'] === null ? '-' : number($r['average']) ?></td><td data-label="Modele göre" class="num">%<?= number($r['p'] * 100, 0) ?></td>
            <?php if ($r['alone']): ?><td data-label="Değer" class="num">-<small>Kıyas yok</small></td>
            <?php else: ?><td data-label="Değer" class="num <?= $tone($r['value']) ?>"><?= $signed($r['value']) ?><?php if ($r['value'] > 0.1): ?><small>Şüpheli yüksek</small><?php endif; ?></td><?php endif; ?>
        </tr><?php endforeach; ?></tbody>
    </table></div>
<?php };
?>
<h1 class="page-title">Günlük Analiz</h1>
<?php $path = '/gunluk-analiz'; $sport = 'deger'; require __DIR__ . '/../analysis/sports.php'; ?>
<?php ob_start(); ?>
<section class="panel mb-4">
    <h2><?= icon('performans', 44) ?>iddaa oranı yurt dışından yüksek</h2>
    <?php if ($above !== []): ?>
    <p class="muted">Bu seçeneklerde iddaa, yabancı sitelerin ortalamasından yüksek oran veriyor. “Piyasaya göre” sütunu bizim modelimizi hiç kullanmaz: artıdaysa oran, yabancı sitelerin gördüğü ihtimale göre bile yüksektir. Nadir görülür; önce oranın sitede hâlâ aynı olduğuna, sakatlık ve kadro haberlerine bakın. Ekside olanı ve Karar sütununda “Oynanabilir” yazmayanı oynamayın.</p>
    <div class="table-responsive"><table class="table value-table">
        <thead><tr><th>Maç</th><th>Seçenek</th><th class="num">iddaa</th><th class="num">Yurt dışı</th><th class="num">Piyasaya göre</th><th class="num">Gereken en az</th><th>Karar</th></tr></thead>
        <tbody><?php foreach ($above as $r): ?><tr>
            <?php $cells($r); ?>
            <td data-label="iddaa" class="num"><strong><?= number($r['odds']) ?></strong><small><?= e(local_time($r['captured_at'], 'd.m H:i')) ?></small></td>
            <td data-label="Yurt dışı" class="num"><?= number($r['average']) ?></td>
            <td data-label="Piyasaya göre" class="num <?= $tone($r['market_ev']) ?>"><strong><?= $signed($r['market_ev']) ?></strong></td>
            <td data-label="Gereken en az" class="num"><?= $r['needed'] === null ? '-' : number($r['needed']) ?></td><td data-label="Karar"><?= $r['plays'] ? '<strong class="gain">Oynanabilir</strong>' : 'Oynama' ?></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php elseif ($compared > 0): ?><p class="muted mb-0">Karşılaştırılan <?= $compared ?> seçeneğin hiçbirinde iddaa oranı yabancı sitelerin ortalamasını geçmiyor.</p>
    <?php else: ?><p class="muted mb-0">Karşılaştırılacak oran yok. Bunun için aynı maçın hem iddaa hem piyasa oranı gerekir. iddaa günde birkaç kez kendiliğinden okunur, piyasa için <a href="/veri-kaynaklari#oranlar">ücretsiz oran anahtarı</a> gerekir. NBA'de handikap ve toplam yalnızca çizgi aynıysa karşılaştırılır.</p><?php endif; ?>
</section>
<?php $abroad = ob_get_clean(); $strong = array_any($above, static fn (array $r): bool => $r['market_ev'] > 0); ?>
<?= $strong ? $abroad : '' ?>
<section class="panel mb-4">
    <h2><?= icon('bahisler', 44) ?>Oynanabilir bahisler</h2>
    <?php $plays = array_filter($rows, static fn (array $r): bool => $r['plays']); $others = array_filter($rows, static fn (array $r): bool => !$r['plays']);
    if ($plays !== []): $table($plays); ?>
    <p class="muted mt-3">Bu seçeneklerde oran, gereken en az orandan yüksek. Oynamadan önce sitede oranın hâlâ aynı olduğuna ve kadro haberlerine bakın. Modelin para kazandırdığı henüz kanıtlanmadı; önce <a href="/sanal-kasa">sanal kasaları</a> izleyin.</p>
    <?php elseif ($matches === 0): ?><p>Bekleyen tahmin yok. Tahminler maçlardan bir gün önce kendiliğinden yapılır.</p>
    <?php elseif ($priced === 0): ?><p>Tahmini olan <?= $matches ?> maçın hiçbirinde iddaa oranı yok. Oranlar her gün <?= IddaaBulletin::timesText() ?> saatlerinde okunur.</p>
    <?php else: ?><p><strong>Şu an oynanacak bahis yok.</strong> iddaa oranı olan <?= $priced ?> maça bakıldı<?= $filtered ? ', seçtiğiniz süzgece uyan yeterli oran bulunmadı' : ', hiçbirinde oran yeterince yüksek değil' ?>. Böyle günlerde bahis oynamamak doğru karardır.</p><?php endif; ?>
    <?php if ($others !== []): ?><h3>Oynamayın</h3><?php $table($others); endif; ?>
    <details class="more"<?= $filtered ? ' open' : '' ?>><summary>Süzgeç</summary>
    <form action="/gunluk-analiz" class="filters"><input type="hidden" name="spor" value="deger">
        <div><label for="tur">Spor</label><select class="form-select" id="tur" name="tur"><?php foreach (['' => 'Hepsi', 'futbol' => 'Futbol', 'basketbol' => 'Basketbol'] as $key => $name): ?><option value="<?= $key ?>"<?= $key === $filters['spor'] ? ' selected' : '' ?>><?= $name ?></option><?php endforeach; ?></select></div>
        <div><label for="en_az">En az oran</label><input class="form-control short" id="en_az" name="en_az" inputmode="decimal" value="<?= e($text($filters['en_az'])) ?>"></div>
        <div><label for="en_cok">En çok oran</label><input class="form-control short" id="en_cok" name="en_cok" inputmode="decimal" value="<?= e($text($filters['en_cok'])) ?>"></div>
        <div><label for="olasilik">En az olasılık</label><select class="form-select" id="olasilik" name="olasilik"><?php foreach ($probabilities as $value): ?><option value="<?= $value ?>"<?= $value === $filters['olasilik'] ? ' selected' : '' ?>><?= $value === 0 ? 'Sınır yok' : '%' . $value ?></option><?php endforeach; ?></select></div>
        <div><label for="deger">En az değer</label><select class="form-select" id="deger" name="deger"><?php foreach ($values as $value => $name): ?><option value="<?= $value ?>"<?= $value === $filters['deger'] ? ' selected' : '' ?>><?= $name ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-main">Süz</button>
    </form>
    </details>
</section>
<?= $strong ? '' : $abroad ?>
