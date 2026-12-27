<?php
use App\Odds\OddsBook;
use App\Services\BetService;

$currency = $bankroll['currency'] ?? 'TRY';
$link = static fn (array $change): string => e('/bahisler?' . http_build_query(array_filter($change + ['durum' => $settled ? 'sonuclanan' : null])));
$signed = static fn (float $v): string => ($v > 0 ? '+' : '') . money($v, $currency);
$percent = static fn (float $v): string => '<span class="text-nowrap">' . ($v < 0 ? '-' : '') . '%' . number(abs($v) * 100, 1) . '</span>';
$tone = static fn (float $v): string => match ($v <=> 0.0) { 1 => 'gain', -1 => 'loss', default => '' };
?>
<h1 class="page-title">Gerçek Bahislerim</h1>
<?php if ($bankroll === null): ?>
<section class="panel empty"><?= icon('kasa', 120) ?><h2>Önce kasanızı açın</h2><p>Bahislerin tutarı kasadan düşer, kazançlar kasaya eklenir.</p><a class="btn btn-main mt-3" href="/kasa">Kasa Yönetimi'ni aç</a></section>
<?php else: ?>
<dl class="score mt-0">
    <div><dt>Sonuçlanan bahis</dt><dd><?= $summary['count'] ?></dd></div>
    <div><dt>Kazanan<?= $summary['with_model'] > 0 ? '<br>modelin beklentisi ' . number($summary['expected'], 1) . ' (tahminli ' . $summary['with_model'] . ' bahiste, kazanan ' . $summary['model_won'] . ')' : '' ?></dt><dd><?= $summary['won'] ?></dd></div>
    <div><dt>Net kazanç</dt><dd class="amount <?= $tone($summary['profit']) ?>"><?= $summary['count'] === 0 ? '-' : e($signed($summary['profit'])) ?></dd></div>
</dl>
<?php if ($summary['roi'] !== null): ?><p>Yatırılan paraya göre getiri (ROI) <strong class="<?= $tone($summary['roi']) ?>"><?= $percent($summary['roi']) ?></strong>. <?= $summary['count'] < 30 || $summary['error'] === null ? 'Bu kadar az bahiste sonuç neredeyse tamamen şanstır, sistemin iyi veya kötü olduğunu göstermez.' : 'Şansın payı hesaba katılınca gerçek getiri büyük olasılıkla ' . $percent($summary['roi'] - $summary['error']) . ' ile ' . $percent($summary['roi'] + $summary['error']) . ' arasındadır.' ?></p><?php endif; ?>
<section class="panel mb-4">
    <h2><?= icon('bahisler', 44) ?>Bahis ekle</h2>
    <?php if ($choices === []): ?><p class="muted mb-0">Yakın günlerde kayıtlı maç yok.</p><?php else: ?>
    <form action="/bahisler/ekle" class="filters"><div class="grow"><label for="mac">Maç</label><select class="form-select" id="mac" name="mac" required><option value="">Maç seçin</option><?php foreach ($choices as $league => $list): ?><optgroup label="<?= e($league) ?>"><?php foreach ($list as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e(($m['kickoff_at'] !== null ? local_time($m['kickoff_at'], 'd.m H:i') : date('d.m', (int) strtotime($m['match_date']))) . '  ' . $m['home'] . ' - ' . $m['away']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></div><button class="btn btn-main">Devam</button></form><?php endif; ?>
</section>
<section class="panel">
    <nav class="tabs" aria-label="Durum"><a href="<?= $link(['durum' => null]) ?>"<?= $settled ? '' : ' aria-current="page"' ?>>Bekleyenler</a><a href="<?= $link(['durum' => 'sonuclanan']) ?>"<?= $settled ? ' aria-current="page"' : '' ?>>Sonuçlananlar</a></nav>
    <?php if ($rows === []): ?><p class="muted"><?= $settled ? 'Henüz sonuçlanan bahis yok.' : 'Bekleyen bahis yok.' ?></p>
    <?php else: ?>
    <div class="table-responsive"><table class="table value-table">
        <thead><tr><th>Maç</th><th>Seçenek</th><th class="num">Oran</th><th class="num">Tutar</th><th class="num">Model</th><th class="num"><?= $settled ? 'Sonuç' : 'Kazanırsa' ?></th><th><span class="visually-hidden">Düzelt</span></th></tr></thead>
        <tbody><?php foreach ($rows as $b): $net = (float) $b['payout'] - (float) $b['stake']; ?><tr>
            <td><a href="<?= $b['sport'] === 'football' ? '/futbol' : '/basketbol' ?>/mac?id=<?= (int) $b['match_id'] ?>"><?= e($b['home']) ?> <?= $b['match_status'] === 'finished' ? (int) $b['home_score'] . ' - ' . (int) $b['away_score'] : '-' ?> <?= e($b['away']) ?></a><small><?= e($b['kickoff_at'] !== null ? local_time($b['kickoff_at']) : date('d.m.Y', (int) strtotime($b['match_date']))) ?>, <?= e($b['league']) ?></small></td>
            <td><?= e(OddsBook::label($b['market'], $b['side'], (float) $b['line_value'], $b['home'], $b['away'])) ?></td>
            <td data-label="Oran" class="num"><?= number($b['odds']) ?><?php if ($b['bookmaker_code'] !== 'manual'): ?><small><?= e($b['bookmaker']) ?></small><?php endif; ?></td><td data-label="Tutar" class="num"><?= e(money($b['stake'], $currency)) ?></td>
            <td data-label="Model" class="num"><?= $b['model_probability'] === null ? '-' : '%' . number($b['model_probability'] * 100, 0) ?></td>
            <td data-label="<?= $settled ? 'Sonuç' : 'Kazanırsa' ?>" class="num"><?php if ($settled): ?><strong class="<?= $tone($net) ?>"><?= e($signed($net)) ?></strong><small><?= BetService::STATUSES[$b['status']] ?></small><?php else: ?><?= e(money($b['stake'] * $b['odds'], $currency)) ?><?php endif; ?></td>
            <td><details class="fix"><summary><?= $settled ? 'Düzelt' : 'Sonuç gir' ?></summary><form method="post" action="/bahisler"><?= csrf_field() ?><input type="hidden" name="bahis" value="<?= (int) $b['id'] ?>"><input type="hidden" name="durum" value="<?= $settled ? 'sonuclanan' : '' ?>">
                <?php foreach (['won' => 'Kazandı', 'lost' => 'Kaybetti', 'void' => 'İade / iptal'] as $key => $name): if ($key !== $b['status']): ?><button class="btn btn-quiet btn-sm" name="sonuc" value="<?= $key ?>"><?= $name ?></button><?php endif; endforeach; ?></form></details></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php if ($page > 1 || $more): ?><nav class="pager" aria-label="Sayfalar"><?php if ($page > 1): ?><a class="btn btn-quiet" href="<?= $link(['sayfa' => $page - 1]) ?>">Önceki sayfa</a><?php endif; ?><?php if ($more): ?><a class="btn btn-quiet" href="<?= $link(['sayfa' => $page + 1]) ?>">Sonraki sayfa</a><?php endif; ?></nav><?php endif; ?>
    <?php endif; ?>
    <p class="muted mt-3 mb-0">Maçın sonucu inince bahis kendiliğinden sonuçlanır. Yanlış girilen, iptal edilen veya erken bozdurulan bahis için "<?= $settled ? 'Düzelt' : 'Sonuç gir' ?>" kullanın. Model tahminleri burada sayılmaz.</p>
</section>
<?php endif; ?>
