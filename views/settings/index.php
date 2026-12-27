<h1 class="page-title">Ayarlar</h1>
<div class="row g-4">
    <div class="col-xl-6">
        <section class="panel">
            <h2><?= icon('anahtar', 44) ?>Şifre değiştir</h2>
            <?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="/ayarlar">
                <?= csrf_field() ?>
                <input type="hidden" name="username" value="<?= e($user['username']) ?>" autocomplete="username">
                <label class="form-label" for="current_password">Mevcut şifre</label>
                <input class="form-control" id="current_password" name="current_password" type="password" required autocomplete="current-password">
                <label class="form-label" for="password">Yeni şifre</label>
                <input class="form-control" id="password" name="password" type="password" required minlength="12" autocomplete="new-password">
                <label class="form-label" for="password_repeat">Yeni şifre, tekrar</label>
                <input class="form-control" id="password_repeat" name="password_repeat" type="password" required minlength="12" autocomplete="new-password">
                <button class="btn btn-main">Şifreyi değiştir</button>
            </form>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="panel">
            <h2><?= icon('veritabani', 44) ?>Sistem</h2>
            <dl class="pairs">
                <div><dt>Kullanıcı</dt><dd><?= e($user['username']) ?></dd></div>
                <div><dt>Son giriş</dt><dd><?= e(local_time($user['last_login_at'])) ?></dd></div>
                <div><dt>PHP</dt><dd><?= e(PHP_VERSION) ?></dd></div>
                <div><dt>Veritabanı</dt><dd><?= e($dbVersion) ?></dd></div>
            </dl>
            <h3>Veritabanı sürümleri</h3>
            <dl class="pairs">
                <?php foreach ($migrations as $version => $record): ?><div><dt><?= e($version) ?></dt><dd><?= e(local_time($record['applied_at'])) ?></dd></div><?php endforeach; ?>
            </dl>
            <a class="btn btn-quiet" href="/bet-kontrol/">Hosting kontrolünü aç</a>
        </section>
    </div>
</div>
