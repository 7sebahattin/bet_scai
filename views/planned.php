<h1 class="page-title"><?= e($title) ?></h1>
<section class="panel empty">
    <?= icon($icon, 120) ?>
    <h2>Bu bölüm Faz <?= (int) $phase ?>'<?= [2 => 'de', 3 => 'te', 4 => 'te', 5 => 'te', 6 => 'da'][$phase] ?> açılacak</h2>
    <p><?= e($text) ?></p>
</section>
