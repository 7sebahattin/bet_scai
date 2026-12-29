<?php
use App\Odds\IddaaBulletin;
?>
<h1 class="page-title">Veri Kaynakları</h1>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="panel sync mb-4"<?= $due > 0 ? ' data-sync' : '' ?>>
    <?= icon('kaynaklar', 96) ?>
    <div>
        <h2>Veriler</h2>
        <p class="muted" data-sync-text aria-live="polite"><?php
            if ($due === 0) {
                echo $failures === [] ? 'Her şey güncel.' : 'Şu an denenecek bir şey yok. Alınamayanlar 10 dakika sonra yeniden denenebilir.';
            } elseif ($lastUpdate === null) {
                echo 'İlk güncelleme beş ligin dört sezonunu indirir ve yaklaşık 15 dakika sürer. Kendiliğinden başlar.';
            } else {
                echo $due . ' dosya sırada, indirme kendiliğinden sürüyor.';
            }
        ?></p>
        <progress max="1" value="0" hidden data-sync-bar aria-label="Güncelleme ilerlemesi"></progress>
        <?php if ($lastUpdate !== null): ?><p class="muted small mt-3 mb-0">Son güncelleme: <?= e(local_time($lastUpdate)) ?></p><?php endif; ?>
        <ul class="files" data-sync-errors hidden></ul>
    </div>
</section>
<section class="panel mb-4">
    <h2>Siz yokken de indirsin</h2>
    <?php $running = $lastRun !== null && strtotime($lastRun . ' UTC') > time() - 7200; ?>
    <?php if ($running): ?>
        <p class="mb-0"><strong class="gain">Çalışıyor.</strong> Zamanlayıcı en son <?= e(local_time($lastRun)) ?> itibarıyla verileri denetledi.</p>
    <?php else: ?>
        <p><?= $lastRun === null ? 'Site açıkken veriler kendiliğinden iner. Site kapalıyken de inmesi için hosting panelinde bir kez zamanlayıcı kurun:' : '<strong class="loss">Durmuş görünüyor.</strong> Zamanlayıcı en son ' . e(local_time($lastRun)) . ' çalıştı. Hosting panelindeki Cron İşleri kaydını kontrol edin:' ?></p>
        <ol><li>cPanel'de <strong>Cron İşleri</strong> (Cron Jobs) ekranını açın.</li><li>Ortak ayarlardan <strong>On beş dakikada bir</strong> (Once Per Fifteen Minutes) seçin.</li><li>Komut alanına aşağıdaki satırı yapıştırıp ekleyin.</li></ol>
        <label class="form-label mt-0" for="komut">Komut</label>
        <div class="copy"><input class="form-control" id="komut" readonly value="<?= e($command) ?>"><button class="btn btn-quiet" type="button" data-copy="komut">Kopyala</button></div>
    <?php endif; ?>
</section>
<section class="panel mb-4" id="nba">
    <h2><?= icon('basketbol', 44) ?>NBA anahtarı</h2>
    <?php if ($hasNbaKey): ?><p>Anahtar kayıtlı. NBA maçları kendiliğinden iniyor.</p><details><summary>Anahtarı değiştir</summary><?php else: ?>
    <p>NBA verileri için ücretsiz bir anahtar gerekir. <a href="https://app.balldontlie.io/" rel="noreferrer">balldontlie.io</a> adresinde ücretsiz hesap açın, size verilen anahtarı buraya yapıştırın. Ücretli deneme veya kart bilgisi gerekmez.</p><?php endif; ?>
    <?php $source = 'balldontlie'; require __DIR__ . '/key_form.php'; ?>
    <?php if ($hasNbaKey): ?></details><?php endif; ?>
</section>
<section class="panel mb-4" id="oranlar">
    <h2><?= icon('bahisler', 44) ?>Yabancı oranlar (kıyas için)</h2>
    <?php if ($hasOddsKey): ?><p>Anahtar kayıtlı. Maçına 24 saatten az kalan liglerin oranları kendiliğinden iniyor. Bu ay <?= $credits ?> kredi kaldı<?= $lastOdds === null ? '' : ', son oran ' . e(local_time($lastOdds)) ?>.</p><details><summary>Anahtarı değiştir</summary><?php else: ?>
    <p>İsteğe bağlı. <a href="https://the-odds-api.com/" rel="noreferrer">the-odds-api.com</a> adresinde ücretsiz (Starter) planı seçin, e-postanıza gelen anahtarı buraya yapıştırın. Pinnacle ve piyasa ortalaması oranları iner, modelle karşılaştırılır. Anahtar olmadan da oranları maç sayfasından elle yazabilirsiniz.</p><?php endif; ?>
    <?php $source = 'odds_api'; require __DIR__ . '/key_form.php'; ?>
    <?php if ($hasOddsKey): ?></details><?php endif; ?>
</section>
<section class="panel mb-4" id="oddspapi">
    <h2><?= icon('veritabani', 44) ?>Oran Laboratuvarı (OddsPapi)</h2>
    <?php if ($hasPapiKey): ?><p>Anahtar kayıtlı. Pinnacle'ın karşılıklı gol oranı ve biten maçların geçmiş oranları kendiliğinden iniyor. Bu ay <?= $papiLeft ?> istek hakkı kaldı; geçmiş oranlar bu haktan düşmez. <a href="/laboratuvar">Laboratuvarı aç</a></p><details><summary>Anahtarı değiştir</summary><?php else: ?>
    <p>İsteğe bağlı. <a href="https://oddspapi.io/en/pricing" rel="noreferrer">oddspapi.io</a> adresinde ücretsiz planla hesap açın, hesabınızdaki API anahtarını buraya yapıştırın. Pinnacle'ın karşılıklı gol oranı ve Ocak 2026'dan beri oynanan maçların geçmiş oranları iner. Kart bilgisi gerekmez.</p><?php endif; ?>
    <?php $source = 'oddspapi'; require __DIR__ . '/key_form.php'; ?>
    <?php if ($hasPapiKey): ?></details><?php endif; ?>
</section>
<section class="panel mb-4">
    <h2><?= icon('bahisler', 44) ?>iddaa oranları</h2>
    <p>iddaa.com bülteni her gün <?= IddaaBulletin::timesText() ?> saatlerinde, ayrıca maçlara <?= IddaaBulletin::BEFORE_MINUTES ?> dakika kala okunur. Önümüzdeki 24 saatte maç yoksa hiç istek gitmez. Anahtar gerekmez. Standart oranlar kaydedilir; iddaa.com üyelerine verilen Kral Oran biraz daha yüksektir.</p>
    <p class="muted mb-0"><?php if (($iddaa['imported_at'] ?? null) === null): ?>Henüz oran alınmadı. İlk okuma, liglerimizde 24 saat içinde maç varsa sıradaki güncellemede yapılır.<?php else: ?>Son okuma <?= e(local_time($iddaa['imported_at'])) ?>. <?= e((string) $iddaa['message']) ?><?php endif; ?></p>
</section>
<section class="panel mb-4" id="tempobet">
    <h2><?= icon('bahisler', 44) ?>Tempobet oranları (kıyas için)</h2>
    <p>Futbol liginin sayfasını adresinden okutabilir ya da yapıştırabilirsiniz. Oranlar maç sayfasında karşılaştırma olarak görünür, bahis kararını ve sanal kasaları etkilemez.<?= $lastPaste === null ? '' : ' Son kayıt ' . e(local_time($lastPaste)) . '.' ?></p>
    <form method="post" action="/veri-kaynaklari" class="mb-3"><?= csrf_field() ?><input type="hidden" name="islem" value="adres">
        <label for="adres">Lig sayfasının adresi</label><input class="form-control mb-3" type="url" id="adres" name="adres" value="<?= e($tempobetUrl) ?>" maxlength="255" autocomplete="off" required>
        <button class="btn btn-main">Adresten oku</button></form>
    <p class="muted">Her basışta tek istek gider. Site reddederse 24 saat yeniden sorulmaz, başka adres aranmaz.</p>
    <details><summary>Adresten okunamıyorsa yapıştır</summary>
    <ol><li>Bilgisayarda, siteye giriş yapmadan futbol liginin sayfasını açın.</li><li>Ctrl+U ile sayfanın kaynağını açın, Ctrl+A ile tamamını seçip Ctrl+C ile kopyalayın.</li><li>Aşağıdaki kutuya yapıştırıp kaydedin. Her lig için tekrarlayın.</li></ol>
    <form method="post" action="/veri-kaynaklari"><?= csrf_field() ?><input type="hidden" name="islem" value="yapistir">
        <label for="sayfa">Sayfanın kaynağı</label><textarea class="form-control mb-3" id="sayfa" name="sayfa" rows="5" spellcheck="false" autocomplete="off" required></textarea>
        <button class="btn btn-main">Oranları kaydet</button></form>
    <p class="muted small mt-2 mb-0">Premier Lig, La Liga, Bundesliga, Serie A ve Ligue 1 için yalnızca maç sonucu (1, X, 2) okunur. Yapıştırdığınız sayfa saklanmaz.</p></details>
</section>
<?php if ($failures !== []): ?>
<section class="panel mb-4">
    <h2>Alınamayanlar</h2>
    <ul class="files"><?php foreach ($failures as $f): ?><li><div><?= e($f['message']) ?></div><span class="muted time"><?= e(local_time($f['failed_at'])) ?></span></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>
<?php if ($unmatched !== []): ?>
<section class="panel mb-4">
    <h2>Eşleşmeyen takımlar</h2>
    <p class="muted">Kaynaklar bu takımların adını farklı yazıyor. Doğru takımı seçince maçları güncellenir.</p>
    <?php foreach ($unmatched as $u): ?><form method="post" action="/veri-kaynaklari" class="link-team"><?= csrf_field() ?><input type="hidden" name="islem" value="eslestir"><input type="hidden" name="ad" value="<?= (int) $u['id'] ?>">
        <label for="t<?= (int) $u['id'] ?>"><?= e($u['external_name']) ?> (<?= e($u['league']) ?>)</label>
        <select class="form-select" id="t<?= (int) $u['id'] ?>" name="takim" required><option value="">Takım seçin</option><?php foreach ($teams as $t): if ($t['country'] === $u['country']): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endif; endforeach; ?></select>
        <button class="btn btn-quiet">Eşleştir</button></form><?php endforeach; ?>
</section>
<?php endif; ?>
<div class="row g-4">
    <div class="col-xl-7"><section class="panel">
        <h2><?= icon('dashboard', 44) ?><?= e($season) ?> sezonu</h2>
        <?php if ($leagues === [] && $nba === null): ?><p class="muted">Henüz veri indirilmedi.</p><?php else: ?>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Lig</th><th class="num">Oynanan</th><th class="num">Sonuç bekleyen</th><th class="num">Son sonuç</th></tr></thead>
            <tbody><?php foreach ($leagues as $l): ?><tr><td><a href="/futbol?lig=<?= e($l['code']) ?>"><?= e($l['name']) ?></a></td><td class="num"><?= (int) $l['finished'] ?> / <?= (int) $l['total'] ?></td><td class="num"><?= (int) $l['waiting'] ?></td><td class="num"><?= $l['last_result'] === null ? '-' : e(date('d.m.Y', (int) strtotime($l['last_result']))) ?></td></tr><?php endforeach; ?><?php if ($nba !== null): ?><tr><td><a href="/basketbol">NBA</a></td><td class="num"><?= (int) $nba['finished'] ?> / <?= (int) $nba['total'] ?></td><td class="num"><?= (int) $nba['waiting'] ?></td><td class="num"><?= $nba['last_result'] === null ? '-' : e(date('d.m.Y', (int) strtotime($nba['last_result']))) ?></td></tr><?php endif; ?></tbody>
        </table></div>
        <p class="muted mt-3 mb-0">Futbolda geçmiş üç sezondan <?= number($pastResults, 0) ?> maç sonucu kayıtlı.</p><?php endif; ?>
    </section></div>
    <div class="col-xl-5"><section class="panel">
        <h2>Veriler nereden geliyor?</h2>
        <dl class="pairs">
            <div><dt>Bu sezonun sonuçları ve saatleri</dt><dd><a href="https://www.thesportsdb.com/" rel="noreferrer">TheSportsDB</a></dd></div>
            <div><dt>NBA</dt><dd><a href="https://www.balldontlie.io/" rel="noreferrer">balldontlie</a></dd></div>
            <div><dt>Geçmiş sezonlar ve program</dt><dd><a href="https://github.com/openfootball" rel="noreferrer">openfootball</a></dd></div>
            <div><dt>Karşılaştırma oranları</dt><dd><a href="https://the-odds-api.com/" rel="noreferrer">The Odds API</a></dd></div>
            <div><dt>Geçmiş oranlar</dt><dd><a href="https://oddspapi.io/en" rel="noreferrer">OddsPapi</a></dd></div>
            <div><dt>iddaa oranları</dt><dd><a href="https://www.iddaa.com/program/futbol" rel="noreferrer">iddaa.com</a></dd></div>
        </dl>
        <p class="muted mb-0">Hepsi ücretsiz kullanılır. NBA, karşılaştırma ve geçmiş oranlar için kendi ücretsiz anahtarınız gerekir.</p>
    </section></div>
</div>
