<?php
use App\Core\Navigation;
use App\Security\Session;

$flash = Session::takeFlash();
require __DIR__ . '/head.php';
?>
<body>
<a class="visually-hidden-focusable skip" href="#icerik">İçeriğe geç</a>
<header class="mobile-top d-lg-none">
    <button class="btn menu-button" type="button" data-bs-toggle="offcanvas" data-bs-target="#menu" aria-controls="menu">Menü</button>
    <a class="brand" href="/"><?= icon('futbol', 28) ?>bet.scai.tr</a>
    <?php require __DIR__ . '/theme_button.php'; ?>
</header>
<div class="shell">
    <aside class="sidebar offcanvas-lg offcanvas-start" id="menu" tabindex="-1" aria-label="Ana menü">
        <div class="sidebar-top">
            <a class="brand" href="/"><?= icon('futbol', 34) ?>bet.scai.tr</a>
            <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#menu" aria-label="Menüyü kapat"></button>
            <div class="d-none d-lg-block"><?php require __DIR__ . '/theme_button.php'; ?></div>
        </div>
        <nav>
            <?php foreach (Navigation::MENU as $path => [$name, $menuIcon]): ?>
                <a href="<?= e($path) ?>"<?= $path === $active ? ' aria-current="page"' : '' ?>><?= icon($menuIcon, 28) ?><?= e($name) ?></a>
            <?php endforeach; ?>
        </nav>
        <p class="sync-note" data-background-sync="<?= e(App\Security\Csrf::token()) ?>" hidden></p>
        <form method="post" action="/cikis"><?= csrf_field() ?><button class="btn btn-quiet w-100">Çıkış yap</button></form>
    </aside>
    <main id="icerik">
        <?php if ($flash !== null): ?><div class="alert alert-info" role="status"><?= e($flash) ?></div><?php endif; ?>
        <?= $content ?>
    </main>
</div>
</body>
</html>
