<!doctype html>
<html lang="tr" data-bs-theme="<?= App\Core\View::theme() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($title) ?> | bet.scai.tr</title>
    <link rel="icon" type="image/webp" href="<?= e(asset('images/icons/futbol.webp')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script src="<?= e(asset('vendor/bootstrap.bundle.min.js')) ?>" defer></script>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
    <?php foreach ($scripts ?? [] as $script): ?><script src="<?= e(asset($script)) ?>" defer></script><?php endforeach; ?>
</head>
