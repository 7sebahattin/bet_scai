<h1>Yönetici hesabı</h1>
<p>Siteyi yalnızca bu hesap kullanacak. Bu ekran, hesap oluşunca bir daha açılmaz.</p>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="/kurulum">
    <?= csrf_field() ?>
    <label class="form-label" for="access_key">Erişim anahtarı</label>
    <input class="form-control" id="access_key" name="access_key" type="password" required autocomplete="off" aria-describedby="key-help">
    <div class="form-text" id="key-help">İlk kurulumda sizin belirlediğiniz anahtar.</div>
    <label class="form-label" for="username">Kullanıcı adı</label>
    <input class="form-control" id="username" name="username" value="<?= e($username) ?>" required maxlength="50" autocomplete="username" autocapitalize="none">
    <label class="form-label" for="password">Yeni şifre</label>
    <input class="form-control" id="password" name="password" type="password" required minlength="12" autocomplete="new-password" aria-describedby="password-help">
    <div class="form-text" id="password-help">En az 12 karakter. Veritabanı şifrenizden farklı olsun.</div>
    <label class="form-label" for="password_repeat">Yeni şifre, tekrar</label>
    <input class="form-control" id="password_repeat" name="password_repeat" type="password" required minlength="12" autocomplete="new-password">
    <button class="btn btn-main w-100">Hesabı oluştur</button>
</form>
