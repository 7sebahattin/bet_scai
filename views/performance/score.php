<?php
/** Beklenen: $scores (ScoreService::report), $sport, $verdict */
$football = $sport === 'futbol';
?>
<section class="panel mb-4">
    <h2><?= icon('tahminler', 44) ?>Skor tahminleri</h2>
    <?php if ($scores === null): ?><p class="mb-0">Sonuçlanan skor tahmini yok. Yaklaşan maçların skor tahmini kaydedilir, maç bitince burada ölçülür.</p>
    <?php else: ?>
    <p><?= $football
        ? "{$scores['count']} maçın {$scores['hits']} tanesinde skor tam tuttu. Modelin kendi beklentisi " . number($scores['expected'], 1) . ' idi.'
        : "{$scores['count']} maçın {$scores['hits']} tanesinde iki takım da tahminin en çok 5 sayı uzağında kaldı. Modelin kendi beklentisi " . number($scores['expected'], 1) . ' idi.' ?></p>
    <div class="table-responsive"><table class="table compact"><thead><tr><th>Yöntem</th><th class="num"><?= $football ? 'Tam skor' : '5 sayı yakın' ?></th><th class="num">Takım başına hata</th></tr></thead><tbody>
        <tr><td><strong>Model</strong></td><td class="num"><strong><?= $scores['hits'] ?></strong></td><td class="num"><strong><?= number($scores['error'], $football ? 2 : 1) ?></strong></td></tr>
        <tr><td>Hep <?= e($scores['base']) ?> demek</td><td class="num"><?= $scores['base_hits'] ?></td><td class="num"><?= number($scores['base_error'], $football ? 2 : 1) ?></td></tr>
    </tbody></table></div>
    <p>Tahmin edilen skorun <?= $football ? 'maç sonucu (1 / X / 2)' : 'kazananı' ?> <?= $scores['winners'] ?> maçta doğru çıktı.</p>
    <?php if ($football): ?><p class="mb-0">Tam skor nadir tuttuğu için asıl ölçü, modelin bütün skorlara verdiği yüzdelerdir. <?= $verdict($scores['test'], $scores['count'], 'geçmişteki skor sıklıklarını kullanmaktan') ?> Bu, skor bahsinin kazandıracağını göstermez; onun için gerçek skor oranlarıyla karşılaştırmak gerekir.</p>
    <?php else: ?><p class="mb-0"><?= $verdict($scores['test'], $scores['count'], 'hep ortalama skoru söylemekten') ?></p><?php endif; ?>
    <?php endif; ?>
</section>
