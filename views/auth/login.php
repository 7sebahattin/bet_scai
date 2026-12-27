<h1>Giriş yap</h1>
<?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="/giris">
    <?= csrf_field() ?>
    <label class="form-label" for="username">Kullanıcı adı</label>
    <input class="form-control" id="username" name="username" value="<?= e($username) ?>" required autocomplete="username" autocapitalize="none" autofocus>
    <label class="form-label" for="password">Şifre</label>
    <input class="form-control" id="password" name="password" type="password" required autocomplete="current-password">
    <button class="btn btn-main w-100">Giriş yap</button>
</form>
<p class="mt-3 mb-0"><a href="/sifre-sifirla">Şifremi unuttum</a></p>
