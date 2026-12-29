<?php
use App\Odds\OddsBook;
use App\Services\PaperService;

$signed = static fn (?float $v): string => $v === null ? '-' : ($v >= 0 ? '+%' : '-%') . number(abs($v) * 100, 1);
$range = static fn (array $x): string => $signed($x['mean']) . ($x['error'] === null ? '' : ' <small>± ' . number($x['error'] * 100, 1) . '</small>');
['account' => $account, 'report' => $report, 'now' => $now, 'pending' => $pending] = $boxes[$source];
$total = (float) $account['balance'] + (float) $account['waiting'];
$names = ['iddaa' => 'iddaa kasası', 'piyasa' => 'Yurt dışı kasası'];
$why = static function (array $box, string $code): string {
    $now = $box['now'];
    $kind = $code === 'iddaa' ? 'iddaa oranı' : 'yurt dışı oranı';
    return match (true) {
        (bool) $box['account']['is_paused'] => 'Durduruldu, yeni bahis oynamıyor.',
        $now['matches'] === 0 => 'Önümüzdeki 24 saatte tahmini olan maç yok.',
        $now['priced'] === 0 => "Önümüzdeki 24 saatte {$now['matches']} maç var ama hiçbirinin güncel $kind yok.",
        $now['alone'] === $now['priced'] => "Bugün bahis yok: güncel $kind olan {$now['priced']} maçta karşılaştırılacak yabancı oran yok. Bunun için Veri Kaynakları sayfasındaki ücretsiz oran anahtarı gerekir.",
        $now['bets'] === [] => "Bugün bahis yok: güncel $kind olan {$now['priced']} maçın hiçbirinde oynanacak kadar iyi oran yok.",
        default => "Güncel $kind olan {$now['priced']} maçın " . count($now['bets']) . ' tanesinde oran yeterince yüksek.',
    };
};
$share = static fn (float $v): string => '%' . number($v * 100, 0);
$table = static function (array $bets, bool $settled) use ($total): void { ?>
    <div class="table-responsive"><table class="table value-table">
        <thead><tr><th>Maç</th><th>Seçenek</th><th class="num">Oran</th><th class="num">Olasılık</th><th class="num">Tutar</th><th class="num"><?= $settled ? 'Sonuç' : 'Kazanırsa' ?></th></tr></thead>
        <tbody><?php foreach ($bets as $b): $profit = $b['payout'] - $b['stake']; ?><tr>
            <td><a href="<?= $b['sport'] === 'football' ? '/futbol' : '/basketbol' ?>/mac?id=<?= (int) $b['match_id'] ?>"><?= e($b['home']) ?> <?= $settled && $b['home_score'] !== null ? (int) $b['home_score'] . ' - ' . (int) $b['away_score'] : '-' ?> <?= e($b['away']) ?></a><small><?= e(local_time($b['kickoff_at'], 'd.m H:i')) ?>, <?= e($b['league']) ?></small></td>
            <td><?= e(OddsBook::label($b['market'], $b['side'], (float) $b['line_value'], $b['home'], $b['away'])) ?><small><?= e(local_time($b['placed_at'], 'd.m H:i')) ?> alındı</small></td>
            <td data-label="Oran" class="num"><strong><?= number($b['odds']) ?></strong></td>
            <td data-label="Olasılık" class="num">%<?= number($b['probability'] * 100, 0) ?><small>model %<?= number($b['model_probability'] * 100, 0) ?></small></td>
            <td data-label="Tutar" class="num"><?= e(stake_text($b['stake'])) ?></td>
            <?php if ($settled): ?><td data-label="Sonuç" class="num <?= $profit > 0 ? 'gain' : ($profit < 0 ? 'loss' : '') ?>"><?= $b['status'] === 'void' ? 'İade' : ($profit > 0 ? '+' : '') . e(money($profit)) ?></td>
            <?php else: ?><td data-label="Kazanırsa" class="num">+<?= e(money($b['stake'] * ($b['odds'] - 1))) ?></td><?php endif; ?>
        </tr><?php endforeach; ?></tbody>
    </table></div>
<?php };
?>
<h1 class="page-title">Sanal Kasa</h1>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<p class="lead-text">Sistem iki ayrı kasada, gerçek para kullanmadan kendi kararlarını oynar. Birini seçince ayrıntısı aşağıda açılır.</p>
<nav class="vaults" aria-label="Sanal kasalar">
<?php foreach ($boxes as $code => $box): $sum = $box['account']['balance'] + $box['account']['waiting']; $gain = $sum - $box['account']['initial_balance']; ?>
    <a class="vault <?= $code ?>" href="/sanal-kasa?kasa=<?= $code ?>"<?= $code === $source ? ' aria-current="page"' : '' ?>>
        <strong><?= $names[$code] ?></strong><b class="amount"><?= e(money($sum)) ?></b>
        <span class="<?= $gain > 0 ? 'gain' : ($gain < 0 ? 'loss' : '') ?>"><?= $gain == 0 ? 'Henüz kazanç ya da kayıp yok' : ($gain > 0 ? 'Kazanç +' : 'Kayıp ') . e(money($gain)) . ' (' . $signed($sum / $box['account']['initial_balance'] - 1) . ')' ?></span>
        <span><?= count($box['pending']) ?> bahis bekliyor, <?= $box['report']['count'] ?> bahis sonuçlandı</span>
        <span><?= e($why($box, $code)) ?></span>
    </a>
<?php endforeach; ?>
</nav>
<h2 class="section-title"><?= $names[$source] ?></h2>
<?php if ($report['verdict'] === 'stop'): ?><div class="alert alert-danger"><strong>Bu yöntemi bırakın.</strong> Son oranı bilinen <?= $report['closing']['count'] ?> bahiste sistem, piyasanın son görüşünden belirgin biçimde kötü orana oynadı. Kasa şu an artıda olsa bile bu, büyük olasılıkla şanstır. Gerçek para yatırmayın.</div>
<?php elseif ($report['verdict'] === 'wait'): ?><div class="alert alert-warning"><strong>Karar için erken.</strong> Bu kasada <?= $report['count'] ?> / <?= PaperService::ENOUGH ?> bahis sonuçlandı. O zamana kadar kazanç da kayıp da büyük ölçüde şanstır, gerçek para yatırmayın.</div>
<?php elseif ($report['verdict'] === 'good'): ?><div class="alert alert-success">İki işaret de belirgin biçimde artıda: getiri ve son orana üstünlük. Yine de gelecekte kazanacağının garantisi değildir.</div>
<?php else: ?><div class="alert alert-danger">Yeterli bahis birikti ama sistemin piyasayı yendiği görülmüyor. Bu yöntemle gerçek para yatırmayın.</div><?php endif; ?>
<dl class="score mt-0 money">
    <div><dt>Oynanabilir tutar</dt><dd class="amount"><?= e(money($account['balance'])) ?></dd></div>
    <div><dt>Bekleyen bahislerde</dt><dd class="amount"><?= e(money($account['waiting'])) ?></dd></div>
    <div><dt>En derin düşüş</dt><dd class="amount">%<?= number($report['drop'] * 100, 1) ?></dd></div>
</dl>
<div class="row g-4">
    <div class="col-12"><section class="panel">
        <h2><?= icon('bahisler', 44) ?>Bekleyen sanal bahisler</h2>
        <?php if ($pending !== []): $table($pending, false); else: ?><p class="muted">Bekleyen sanal bahis yok.</p><?php endif; ?>
        <p class="muted mb-0"><?= e($why($boxes[$source], $source)) ?></p>
    </section></div>
    <div class="col-xl-8"><section class="panel">
        <h2><?= icon('performans', 44) ?>Kasanın seyri</h2>
        <?php if (count($report['points']) < 2): ?><p class="muted">İlk bahis sonuçlanınca grafik burada görünür.</p><?php else: ?>
        <div class="chart"><canvas id="kasa-grafigi" data-points="<?= e(json_encode($report['points'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>" role="img" aria-label="Sanal kasanın zaman içindeki değişimi. Bahisler aşağıdaki tablodadır."></canvas></div><?php endif; ?>
        <?php if ($report['count'] > 0): ?><dl class="pairs mt-3 mb-0">
            <div><dt>Tutan bahis<br><small>Sistemin beklentisi <?= number($report['expected'], 1) ?></small></dt><dd><?= $report['won'] ?> / <?= $report['count'] ?></dd></div>
            <div><dt>Bahis başına getiri<br><small>Hepsine eşit tutar yatırılsaydı</small></dt><dd><?= $range($report['flat']) ?></dd></div>
            <div><dt>Son orana üstünlük<br><small>Artıysa bahisler, piyasanın son görüşünden iyi orana oynanmış demektir. Son oranı bilinen bahis: <?= $report['closing']['count'] ?></small></dt><dd><?= $report['closing']['count'] === 0 ? '-' : $range($report['closing']) ?></dd></div>
        </dl><?php endif; ?>
    </section></div>
    <div class="col-xl-4"><section class="panel">
        <h2><?= icon('sanal', 44) ?>Nasıl oynar?</h2>
        <ul class="ps-3">
            <li><?= $source === 'iddaa' ? "Oran: iddaa'nın standart oranı. Maç sayfasına kendi oranınızı yazarsanız o kullanılır." : 'Oran: yabancı sitelerin ortalaması. Bu kasa yalnızca kıyas içindir: iddaa kasası kaybederken bu kazanırsa sorun büyük olasılıkla modelde değil, iddaa oranlarının düşüklüğündedir.' ?></li>
            <li>Oran hem modele hem model ile piyasanın ortasına göre yeterliyse oynar.</li>
            <li>Karşılaştırılacak güncel yabancı oran yoksa oynamaz.</li>
            <li>Tutar: Kelly'nin dörtte biri. Tek bahis kasanın en çok <?= $share(PaperService::MAX_BET) ?>'si, 24 saatte toplam en çok <?= $share(PaperService::MAX_DAY) ?>'u. Çıkan tutar hep bir üst onluğa yuvarlanır: 191 yerine 200, 333 yerine 340.</li>
            <li>24 saat içinde başlayan her maçtan en çok bir bahis oynar.</li>
            <li>Gerçek para kullanmaz, bahis sitesine bağlanmaz.</li>
        </ul>
        <form method="post" action="/sanal-kasa"><?= csrf_field() ?><input type="hidden" name="kaynak" value="<?= $source ?>"><button class="btn btn-quiet" name="islem" value="<?= $account['is_paused'] ? 'surdur' : 'durdur' ?>"><?= $account['is_paused'] ? 'Yeniden oynat' : 'Durdur' ?></button></form>
        <details class="mt-3"><summary>Baştan başlat</summary><form method="post" action="/sanal-kasa"><?= csrf_field() ?><input type="hidden" name="kaynak" value="<?= $source ?>"><input type="hidden" name="islem" value="yeniden">
            <label class="form-label" for="kasa">Yeni sanal kasa (₺)</label><input class="form-control" id="kasa" name="kasa" inputmode="decimal" required value="<?= e(number($account['initial_balance'])) ?>">
            <p class="form-text">Bu kasanın <?= (int) $account['attempt'] ?>. denemesi. Kötü giden denemeyi silip baştan başlamak sonucu olduğundan iyi gösterir.</p><button class="btn btn-quiet">Baştan başlat</button></form></details>
    </section></div>
    <?php if ($settled !== []): ?><div class="col-12"><section class="panel">
        <h2>Sonuçlanan sanal bahisler</h2>
        <?php $table($settled, true); ?>
        <?php if (count($settled) === $limit): ?><p class="muted mb-0">Son <?= $limit ?> bahis gösteriliyor.</p><?php endif; ?>
    </section></div><?php endif; ?>
</div>
