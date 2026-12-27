<?php require __DIR__ . '/head.php'; ?>
<body class="guest">
<header class="guest-top"><a class="brand" href="/"><?= icon('futbol', 34) ?>bet.scai.tr</a><?php require __DIR__ . '/theme_button.php'; ?></header>
<main class="guest-main">
    <div class="guest-card"><?= $content ?></div>
    <div class="balls" aria-hidden="true"><?= icon('futbol', 170) ?><?= icon('basketbol', 230) ?></div>
</main>
</body>
</html>
