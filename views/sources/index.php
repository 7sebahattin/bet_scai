<?php
$due = array_filter($files, static fn (array $f): bool => $f['due']);
$groups = ['Bu sezon' => array_filter($files, static fn (array $f): bool => !$f['history']), 'Geçmiş sezonlar' => array_filter($files, static fn (array $f): bool => $f['history'])];
?>
<h1 class="page-title">Veri Kaynakları</h1>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="panel sync mb-4" data-sync>
    <?= icon('kaynaklar', 96) ?>
    <div>
        <h2>Futbol verileri</h2>
        <p class="muted" data-sync-text aria-live="polite"><?= $due === [] ? 'Bugün için her şey güncel. Her dosya günde en çok bir kez indirilir.' : count($due) . ' dosya güncellenmeyi bekliyor. İşlem bitene kadar bu sayfayı açık tutun.' ?></p>
        <progress max="<?= max(1, count($due)) ?>" value="0" hidden data-sync-bar aria-label="Güncelleme ilerlemesi"></progress>
        <?php if ($due !== []): ?><button type="button" class="btn btn-main" data-sync-start>Verileri güncelle</button><noscript><p>Toplu güncelleme için JavaScript gerekir. Aşağıdaki dosyaları tek tek güncelleyebilirsiniz.</p></noscript><?php endif; ?>
    </div>
</section>
<?php if ($unmatched !== []): ?>
<section class="panel mb-4">
    <h2>Eşleşmeyen takımlar</h2>
    <p class="muted">Bu adları sezon programı farklı yazıyor. Doğru takımı seçince maçları listeye eklenir. Takım listede yoksa ligdeki ilk maçını oynadıktan sonra çıkar.</p>
    <?php foreach ($unmatched as $u): ?><form method="post" action="/veri-kaynaklari" class="link-team"><?= csrf_field() ?><input type="hidden" name="islem" value="eslestir"><input type="hidden" name="ad" value="<?= (int) $u['id'] ?>">
        <label for="t<?= (int) $u['id'] ?>"><?= e($u['external_name']) ?> (<?= e($u['league']) ?>)</label>
        <select class="form-select" id="t<?= (int) $u['id'] ?>" name="takim" required><option value="">Takım seçin</option><?php foreach ($teams as $t): if ($t['country'] === $u['country']): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option><?php endif; endforeach; ?></select>
        <button class="btn btn-quiet">Eşleştir</button></form><?php endforeach; ?>
</section>
<?php endif; ?>
<?php foreach ($groups as $group => $list): ?>
<details class="panel mb-4"<?= $group === 'Bu sezon' ? ' open' : '' ?>>
    <summary><?= e($group) ?></summary>
    <ul class="files"><?php foreach ($list as $key => $f): ?><li data-file="<?= e($key) ?>" data-source="<?= e($f['source']) ?>"<?= $f['due'] ? ' data-due' : '' ?>>
        <div><strong><?= e($f['title']) ?></strong><span class="<?= $f['failed'] ? 'loss' : 'muted' ?>" data-file-text><?= $f['imported_at'] === null && !$f['failed'] ? 'Henüz indirilmedi' : e($f['message']) ?></span></div>
        <span class="muted time"><?= $f['imported_at'] === null ? '' : e(local_time($f['imported_at'])) ?></span>
        <?php if ($f['due'] && $f['source'] === 'football_data_uk'): ?><a href="<?= e($f['url']) ?>" rel="noreferrer" target="_blank" aria-label="<?= e($f['title']) ?>: CSV dosyasını indir">CSV</a><?php endif; ?>
        <?php if ($f['due']): ?><form method="post" action="/veri-kaynaklari"><?= csrf_field() ?><input type="hidden" name="islem" value="indir"><input type="hidden" name="dosya" value="<?= e($key) ?>"><button class="btn btn-quiet" aria-label="<?= e($f['title']) ?>: güncelle">Güncelle</button></form><?php endif; ?>
    </li><?php endforeach; ?></ul>
</details>
<?php endforeach; ?>
<div class="row g-4">
    <div class="col-xl-6"><section class="panel">
        <h2>Dosyaları elle yükle</h2>
        <p class="muted">Otomatik indirme çalışmazsa listedeki CSV bağlantılarıyla dosyaları bilgisayarınıza indirin, sonra hepsini birden burada seçin. Dosya adı önemli değil, lig ve sezon içeriğinden anlaşılır.</p>
        <form method="post" action="/veri-kaynaklari" enctype="multipart/form-data" data-upload><?= csrf_field() ?><input type="hidden" name="islem" value="yukle">
            <label class="form-label" for="csv">CSV dosyaları</label><input class="form-control" id="csv" name="csv" type="file" accept=".csv,text/csv" required><button class="btn btn-main">Dosyaları yükle</button></form>
        <ul class="files" data-upload-list aria-live="polite" hidden></ul>
    </section></div>
    <div class="col-xl-6"><section class="panel">
        <h2>Veriler nereden geliyor?</h2>
        <dl class="pairs source-list">
            <div><dt>Sonuç, istatistik, oran</dt><dd><a href="https://football-data.co.uk/" rel="noreferrer">football-data.co.uk</a></dd></div>
            <div><dt>Sezon programı</dt><dd><a href="https://github.com/openfootball" rel="noreferrer">openfootball</a> (CC0)</dd></div>
        </dl>
        <p class="muted">football-data.co.uk verileri kişisel kullanım içindir. Bu sitedeki verileri başkalarıyla paylaşmayın veya ticari amaçla kullanmayın.</p>
    </section></div>
</div>
