<h1>Veritabanı güncellemesi</h1>
<p>Sitenin yeni sürümü <?= count($pending) ?> veritabanı güncellemesi içeriyor. Önce hosting panelindeki Yedekleme Yöneticisi ile yedek almanız önerilir.</p>
<ul><?php foreach ($pending as $version): ?><li><?= e($version) ?></li><?php endforeach; ?></ul>
<form method="post" action="/guncelleme"><?= csrf_field() ?><button class="btn btn-main">Veritabanını güncelle</button></form>
