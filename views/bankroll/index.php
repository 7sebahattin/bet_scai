<?php
use App\Services\BetService;

$currency = $bankroll['currency'] ?? 'TRY';
$types = ['opening' => 'Başlangıç', 'deposit' => 'Para ekleme', 'withdrawal' => 'Para çekme', 'stake' => 'Bahis', 'payout' => 'Kazanç', 'refund' => 'İade', 'correction' => 'Düzeltme'];
$share = $bankroll === null || (float) $bankroll['balance'] <= 0 ? null : $bankroll['unit_stake'] / $bankroll['balance'];
$points = array_map(static fn (array $t): array => [local_time($t['created_at'], 'd.m.Y H:i'), (float) $t['balance_after'], $types[$t['type']]], array_reverse($transactions));
?>
<h1 class="page-title">Kasa Yönetimi</h1>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($bankroll === null): ?>
<section class="panel narrow">
    <h2><?= icon('kasa', 72) ?>Kasanızı açın</h2>
    <p>Yalnızca bahis için ayırdığınız, tamamını kaybetseniz sizi zorlamayacak tutarı yazın.</p>
    <form method="post" action="/kasa"><?= csrf_field() ?><input type="hidden" name="islem" value="ac">
        <div class="form-pair">
            <div><label class="form-label" for="kasa">Başlangıç kasası (₺)</label><input class="form-control" id="kasa" name="kasa" inputmode="decimal" required></div>
            <div><label class="form-label" for="birim">Bir bahsin tutarı (₺)</label><input class="form-control" id="birim" name="birim" inputmode="decimal" required><p class="form-text">Kasanın %1'i önerilir</p></div>
        </div>
        <button class="btn btn-main">Kasayı aç</button>
    </form>
    <p class="muted mt-3 mb-0">Her bahiste aynı tutar kullanılır. Kaybedince tutarı artıran yöntemler (Martingale gibi) bu sistemde yoktur.</p>
</section>
<?php else: ?>
<dl class="score mt-0 money">
    <div><dt>Güncel kasa</dt><dd class="amount"><?= e(money($bankroll['balance'], $currency)) ?></dd></div>
    <div><dt>Bekleyen bahislerde</dt><dd class="amount"><?= e(money($bankroll['waiting'], $currency)) ?></dd></div>
    <div><dt>Bir birim<?= $share === null ? '' : '<br>kasanın %' . number($share * 100, 1) . '\'i' ?></dt><dd class="amount"><?= e(money($bankroll['unit_stake'], $currency)) ?></dd></div>
</dl>
<?php if ($share !== null && $share > BetService::SAFE_UNIT): ?><div class="alert alert-warning">Birim tutarınız kasanın %<?= number(BetService::SAFE_UNIT * 100, 0) ?>'sinden büyük. Üst üste kayıplar iyi bir sistemde de olur; %1 civarı bir birim kasayı korur.</div><?php endif; ?>
<div class="row g-4">
    <div class="col-xl-8"><section class="panel">
        <h2><?= icon('performans', 44) ?>Kasanın seyri</h2>
        <?php if (count($points) < 2): ?><p class="muted">İlk bahisten sonra grafik burada görünür.</p><?php else: ?>
        <div class="chart"><canvas id="kasa-grafigi" data-points="<?= e(json_encode($points, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>" role="img" aria-label="Kasa bakiyesinin zaman içindeki değişimi. Değerler aşağıdaki hareketler tablosundadır."></canvas></div>
        <p class="muted small mt-2 mb-0">Bahis tutarı oynandığı anda düşer, kazanç sonuçlanınca eklenir.</p><?php endif; ?>
    </section></div>
    <div class="col-xl-4"><section class="panel">
        <h2>Para ekle veya çek</h2>
        <form method="post" action="/kasa"><?= csrf_field() ?>
            <label class="form-label mt-0" for="tutar">Tutar (₺)</label><input class="form-control" id="tutar" name="tutar" inputmode="decimal" required>
            <label class="form-label" for="aciklama">Açıklama (isteğe bağlı)</label><input class="form-control" id="aciklama" name="aciklama" maxlength="100">
            <div class="copy mt-3"><button class="btn btn-quiet" name="islem" value="ekle">Ekle</button><button class="btn btn-quiet" name="islem" value="cek">Çek</button></div>
        </form>
        <h3>Birim tutarını değiştir</h3>
        <form method="post" action="/kasa" class="copy"><?= csrf_field() ?><input type="hidden" name="islem" value="birim"><label class="visually-hidden" for="birim">Birim tutarı</label><input class="form-control" id="birim" name="birim" inputmode="decimal" required value="<?= e(number($bankroll['unit_stake'])) ?>"><button class="btn btn-quiet">Kaydet</button></form>
    </section></div>
    <div class="col-12"><section class="panel">
        <h2>Hareketler</h2>
        <div class="table-responsive"><table class="table moves">
            <thead><tr><th>Tarih</th><th>İşlem</th><th class="num">Tutar</th><th class="num">Kasa</th></tr></thead>
            <tbody><?php foreach ($transactions as $t): ?><tr><td><?= e(local_time($t['created_at'], 'd.m.Y')) ?> <span class="d-none d-md-inline"><?= e(local_time($t['created_at'], 'H:i')) ?></span></td><td><?= $types[$t['type']] ?><?= $t['home'] !== null ? ': ' . e($t['home']) . ' - ' . e($t['away']) : ($t['note'] !== null && $t['type'] !== 'opening' ? ': ' . e($t['note']) : '') ?></td>
                <td class="num <?= (float) $t['amount'] > 0 ? 'gain' : 'loss' ?>"><?= ((float) $t['amount'] > 0 ? '+' : '') . e(money($t['amount'], $currency)) ?></td><td class="num"><?= e(money($t['balance_after'], $currency)) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <?php if (count($transactions) === 200): ?><p class="muted mt-3 mb-0">Son 200 hareket gösteriliyor.</p><?php endif; ?>
    </section></div>
</div>
<?php endif; ?>
