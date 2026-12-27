<?php /** Beklenen: $source (kaynak kodu) */ ?>
<form method="post" action="/veri-kaynaklari" class="copy" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="islem" value="anahtar"><input type="hidden" name="kaynak" value="<?= e($source) ?>">
    <label class="visually-hidden" for="anahtar-<?= e($source) ?>">Anahtar</label><input class="form-control" type="password" id="anahtar-<?= e($source) ?>" name="anahtar" autocomplete="off" required placeholder="Anahtar"><button class="btn btn-quiet">Kaydet</button></form>
<p class="muted small mt-2 mb-0">Anahtar sunucuda, web klasörünün dışındaki bir dosyada durur. Veritabanına ve günlüklere yazılmaz.</p>
