<?php /** Beklenen: $path, $sport (futbol | basketbol) */ ?>
<nav class="tabs" aria-label="Spor"><a href="<?= e($path) ?>"<?= $sport === 'futbol' ? ' aria-current="page"' : '' ?>>Futbol</a><a href="<?= e($path) ?>?spor=basketbol"<?= $sport === 'basketbol' ? ' aria-current="page"' : '' ?>>Basketbol</a></nav>
