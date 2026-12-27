<h1>Şifreyi sıfırla</h1>
<p>Yeni şifre için, ilk kurulumda belirlediğiniz erişim anahtarını yazın. Unuttuysanız hosting panelindeki <code>bet-ayar.php</code> dosyasında duruyor.</p>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="/sifre-sifirla">
    <?= csrf_field() ?>
    <label class="form-label" for="access_key">Erişim anahtarı</label>
    <input class="form-control" id="access_key" name="access_key" type="password" required autocomplete="off">
    <label class="form-label" for="password">Yeni şifre</label>
    <input class="form-control" id="password" name="password" type="password" required minlength="12" autocomplete="new-password">
    <label class="form-label" for="password_repeat">Yeni şifre, tekrar</label>
    <input class="form-control" id="password_repeat" name="password_repeat" type="password" required minlength="12" autocomplete="new-password">
    <button class="btn btn-main w-100">Şifreyi değiştir</button>
</form>
<p class="mt-3 mb-0"><a href="/giris">Giriş sayfasına dön</a></p>
