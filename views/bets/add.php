<p class="crumb"><a href="<?= $match['sport'] === 'football' ? '/futbol' : '/basketbol' ?>/mac?id=<?= (int) $match['id'] ?>"><?= e($match['league']) ?>, <?= e($match['kickoff_at'] !== null ? local_time($match['kickoff_at']) : date('d.m.Y', (int) strtotime($match['match_date']))) ?></a></p>
<h1 class="page-title"><?= e($match['home']) ?> - <?= e($match['away']) ?></h1>
<section class="panel narrow">
    <h2><?= icon('bahisler', 44) ?>Oynadığım bahsi kaydet</h2>
    <?php if ($error !== null): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($match['status'] === 'finished'): ?><div class="alert alert-warning">Bu maç bitmiş. Bahis kaydedilir kaydedilmez sonuçlanır.</div><?php endif; ?>
    <form method="post" action="/bahisler/ekle"><?= csrf_field() ?><input type="hidden" name="mac" value="<?= (int) $match['id'] ?>">
        <label class="form-label" for="secim">Seçenek</label>
        <select class="form-select" id="secim" name="secim" required><option value="">Seçin</option><?php foreach ($selections as $code => $name): ?><option value="<?= e($code) ?>"<?= $code === $form['secim'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select>
        <div class="form-pair">
            <div><label class="form-label" for="cizgi">Çizgi</label><input class="form-control" id="cizgi" name="cizgi" inputmode="text" value="<?= e($form['cizgi']) ?>"><p class="form-text"><?= $match['sport'] === 'football' ? 'Alt / Üst için, örnek 2,5' : 'Seçtiğiniz tarafın çizgisi: -4,5 veya 221,5' ?></p></div>
            <div><label class="form-label" for="oran">Oran</label><input class="form-control" id="oran" name="oran" inputmode="decimal" required value="<?= e($form['oran']) ?>"></div>
            <div><label class="form-label" for="tutar">Yatırılan (<?= $bankroll['currency'] === 'TRY' ? '₺' : e($bankroll['currency']) ?>)</label><input class="form-control" id="tutar" name="tutar" inputmode="decimal" required value="<?= e($form['tutar']) ?>"><p class="form-text">Kasa <?= e(money($bankroll['balance'], $bankroll['currency'])) ?></p></div>
            <div><label class="form-label" for="site">Bahis sitesi</label><input class="form-control" id="site" name="site" maxlength="60" list="siteler" value="<?= e($form['site']) ?>"><p class="form-text">İsteğe bağlı</p></div>
        </div>
        <datalist id="siteler"><?php foreach ($sites as $site): ?><option value="<?= e($site) ?>"><?php endforeach; ?></datalist>
        <button class="btn btn-main">Bahsi kaydet</button>
    </form>
    <p class="muted mt-3 mb-0">Bu ekran bahis oynamaz, yalnızca başka yerde oynadığınız tekli bahsi kaydeder.</p>
</section>
