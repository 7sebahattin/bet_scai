<?php
use App\Odds\OddsBook;

$signed = static fn (?float $v): string => $v === null ? '-' : ($v >= 0 ? '+%' : '-%') . number(abs($v) * 100, 1);
$tone = static fn (?float $v): string => $v === null ? '' : ($v > 0 ? 'gain' : 'loss');
$text = static fn (?float $v): string => $v === null ? '' : number($v);
?>
<h1 class="page-title">Günlük Analiz</h1>
<?php $path = '/gunluk-analiz'; $sport = 'deger'; require __DIR__ . '/../analysis/sports.php'; ?>
<section class="panel mb-4">
    <form action="/gunluk-analiz" class="filters"><input type="hidden" name="spor" value="deger">
        <div><label for="tur">Spor</label><select class="form-select" id="tur" name="tur"><?php foreach (['' => 'Hepsi', 'futbol' => 'Futbol', 'basketbol' => 'Basketbol'] as $key => $name): ?><option value="<?= $key ?>"<?= $key === $filters['spor'] ? ' selected' : '' ?>><?= $name ?></option><?php endforeach; ?></select></div>
        <div><label for="en_az">En az oran</label><input class="form-control short" id="en_az" name="en_az" inputmode="decimal" value="<?= e($text($filters['en_az'])) ?>"></div>
        <div><label for="en_cok">En çok oran</label><input class="form-control short" id="en_cok" name="en_cok" inputmode="decimal" value="<?= e($text($filters['en_cok'])) ?>"></div>
        <div><label for="olasilik">En az olasılık</label><select class="form-select" id="olasilik" name="olasilik"><?php foreach ($probabilities as $value): ?><option value="<?= $value ?>"<?= $value === $filters['olasilik'] ? ' selected' : '' ?>><?= $value === 0 ? 'Sınır yok' : '%' . $value ?></option><?php endforeach; ?></select></div>
        <div><label for="deger">En az değer</label><select class="form-select" id="deger" name="deger"><?php foreach ($values as $value => $name): ?><option value="<?= $value ?>"<?= $value === $filters['deger'] ? ' selected' : '' ?>><?= $name ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-main">Süz</button>
    </form>
</section>
<section class="panel">
    <h2><?= icon('bahisler', 44) ?>Değer listesi</h2>
    <?php if ($matches === 0): ?><p class="muted">Bekleyen tahmin yok. Önce Futbol veya Basketbol sekmesinden bir günü analiz edin.</p>
    <?php elseif ($priced === 0): ?><p class="muted">Tahmini olan <?= $matches ?> maçın hiçbirinde oran yok. Oranı maç sayfasından yazabilir veya <a href="/veri-kaynaklari#oranlar">ücretsiz oran anahtarını</a> ekleyebilirsiniz.</p>
    <?php elseif ($rows === []): ?><p class="muted">Oranı olan <?= $priced ?> maçta bu filtrelere uyan seçenek yok. Değer görülmeyen gün bahis oynamamak da doğru bir karardır.</p>
    <?php else: ?>
    <p class="muted">Tahmini olan <?= $matches ?> maçın <?= $priced ?> tanesinde oran var. En yüksek değer üsttedir, ama en yüksek olan en güvenilir olan değildir: temkinli değeri de artıda olanlara bakın.</p>
    <div class="table-responsive"><table class="table value-table">
        <thead><tr><th>Maç</th><th>Seçenek</th><th class="num">Oran</th><th class="num">Model</th><th class="num">Piyasa</th><th class="num">Değer</th><th class="num">Temkinli değer</th></tr></thead>
        <tbody><?php foreach ($rows as $r): ?><tr>
            <td><a href="<?= $r['football'] ? '/futbol' : '/basketbol' ?>/mac?id=<?= (int) $r['match_id'] ?>#oranlar"><?= e($r['home']) ?> - <?= e($r['away']) ?></a><small><?= e($r['kickoff_at'] !== null ? local_time($r['kickoff_at'], 'd.m H:i') : date('d.m', (int) strtotime($r['match_date']))) ?>, <?= e($r['league']) ?></small></td>
            <td><?= e(OddsBook::label($r['market_code'], $r['side'], $r['line'], $r['home'], $r['away'])) ?><?php if ($r['confidence'] === 'low'): ?><small class="loss">Güven düşük</small><?php endif; ?></td>
            <td data-label="Oran" class="num"><strong><?= number($r['odds']) ?></strong><small><?= e($r['bookmaker']) ?></small></td>
            <td data-label="Model" class="num">%<?= number($r['p'] * 100, 0) ?></td><td data-label="Piyasa" class="num"><?= $r['market'] === null ? '-' : '%' . number($r['market'] * 100, 0) ?></td>
            <td data-label="Değer" class="num <?= $tone($r['ev']) ?>"><?= $signed($r['ev']) ?><?php if ($r['ev'] > 0.1): ?><small>Şüpheli yüksek</small><?php endif; ?></td><td data-label="Temkinli değer" class="num <?= $tone($r['safe_ev']) ?>"><?= $signed($r['safe_ev']) ?></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
