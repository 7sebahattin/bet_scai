<?php
/**
 * Kontrol sayfalarının ortak işlevleri.
 * Eski PHP sürümlerinde de açılıp "sürüm eski" diyebilmesi için
 * bilerek PHP 7.2 ile uyumlu sözdizimi kullanılmıştır.
 */
if (basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'ortak.php') {
    http_response_code(404);
    exit;
}

ini_set('display_errors', '0');
error_reporting(E_ALL);

const DOLDURULMAMIS = 'BURAYI_DOLDURUN';

function e($metin): string
{
    return htmlspecialchars((string) $metin, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function httpsMi(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    // Bazı hostinglerde HTTPS bir ön sunucuda sonlanır.
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function webKoku(): string
{
    $kok = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    return $kok !== false ? rtrim($kok, '/\\') : dirname(__DIR__, 2);
}

/** Dosyanın içeriğini döndürmeden durumunu bildirir: tamam, yok, web_icinde, bozuk, anahtar. */
function ayarOku(): array
{
    $klasor = dirname(__DIR__);
    for ($i = 0; $i < 7; $i++) {
        $yol = rtrim($klasor, '/\\') . '/bet-ayar.php';
        if (@is_file($yol)) {
            $gercek = (string) realpath($yol);
            if (strpos($gercek, webKoku() . DIRECTORY_SEPARATOR) === 0) {
                return ['durum' => 'web_icinde'];
            }
            try {
                $ayar = include $yol;
            } catch (Throwable $hata) {
                return ['durum' => 'bozuk'];
            }
            if (!is_array($ayar) || !is_array($ayar['veritabani'] ?? null)) {
                return ['durum' => 'bozuk'];
            }
            $anahtar = (string) ($ayar['erisim_anahtari'] ?? '');
            if ($anahtar === DOLDURULMAMIS || strlen($anahtar) < 16) {
                return ['durum' => 'anahtar'];
            }
            return ['durum' => 'tamam', 'ayar' => $ayar, 'klasor' => dirname($gercek)];
        }
        $ust = dirname($klasor);
        if ($ust === $klasor) {
            break;
        }
        $klasor = $ust;
    }
    return ['durum' => 'yok'];
}

function guvenlikBasliklari(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfGecerliMi(): bool
{
    $gelen = $_POST['csrf'] ?? '';
    return is_string($gelen) && hash_equals(csrf(), $gelen);
}

/** Şifre denemelerini sıraya sokar: aynı anda tek deneme yapılabilir. Kilit istek bitince kalkar. */
function denemeKilidi(): bool
{
    static $kilit;
    $kilit = @fopen(sys_get_temp_dir() . '/bet-kontrol-' . md5(__DIR__) . '.lock', 'c');
    return $kilit !== false && flock($kilit, LOCK_EX | LOCK_NB);
}

function oturumAc(bool $yerel): void
{
    session_name('bet_kontrol');
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !$yerel, 'httponly' => true, 'samesite' => 'Strict']);
    } else {
        session_set_cookie_params(0, '/; SameSite=Strict', '', !$yerel, true);
    }
    ini_set('session.use_strict_mode', '1');
    if (!@session_start()) {
        sayfaBasi('Oturum açılamadı', '');
        kutu('hata', 'PHP oturum dosyası yazamıyor', 'Hosting desteğine "PHP session.save_path klasörü yazılabilir değil" diye bildirin.');
        sayfaSonu();
        exit;
    }
}

/** Oturumu doğrular. Giriş yapılmamışsa giriş ekranını basıp durur. */
function girisZorunlu(): array
{
    guvenlikBasliklari();
    $yerel = PHP_SAPI === 'cli-server';
    if (!httpsMi() && !$yerel) {
        sayfaBasi('Güvenli bağlantı gerekli', '');
        kutu('hata', 'Bu sayfa yalnızca HTTPS ile çalışır',
            'Adresin başına https:// yazarak yeniden açın. Yine bu mesajı görüyorsanız hosting panelinden SSL sertifikasını etkinleştirin.');
        sayfaSonu();
        exit;
    }
    if (!extension_loaded('session')) {
        sayfaBasi('PHP oturum eklentisi kapalı', '');
        kutu('hata', 'session eklentisi yüklü değil', 'Hosting panelindeki PHP eklentileri bölümünden "session" eklentisini açın.');
        sayfaSonu();
        exit;
    }

    $sonuc = ayarOku();
    if ($sonuc['durum'] === 'yok') {
        header('Location: kurulum.php', true, 303);
        exit;
    }
    if ($sonuc['durum'] !== 'tamam') {
        $mesajlar = [
            'web_icinde' => ['bet-ayar.php yanlış yerde', 'Dosya web klasörünün içinde duruyor. İçinde şifre bulunduğu için hemen web klasörünün dışına, ana dizine taşıyın.'],
            'bozuk' => ['bet-ayar.php okunamadı', 'Dosyada yazım hatası var. Değerlerin tek tırnak içinde olduğunu ve satır sonundaki virgüllerin silinmediğini kontrol edin.'],
            'anahtar' => ['Erişim anahtarı belirlenmemiş', 'bet-ayar.php içindeki erisim_anahtari değerine en az 16 karakterlik bir anahtar yazın.'],
        ];
        sayfaBasi('Önce ayar dosyasını hazırlayın', '');
        kutu('hata', $mesajlar[$sonuc['durum']][0], $mesajlar[$sonuc['durum']][1]);
        sayfaSonu();
        exit;
    }

    oturumAc($yerel);

    $adres = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
    $islem = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['islem'] ?? '') : '';
    $uyari = '';
    if ($islem === 'cikis' && csrfGecerliMi()) {
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: ' . $adres, true, 303);
        exit;
    }
    $parmakIzi = hash('sha256', (string) $sonuc['ayar']['erisim_anahtari']);
    if ($islem === 'giris') {
        $girilen = $_POST['anahtar'] ?? '';
        if (!denemeKilidi()) {
            $uyari = 'Başka bir deneme sürüyor. Birkaç saniye sonra yeniden deneyin.';
        } elseif (csrfGecerliMi() && is_string($girilen) && hash_equals($parmakIzi, hash('sha256', $girilen))) {
            session_regenerate_id(true);
            $_SESSION['giris'] = $parmakIzi;
            header('Location: ' . $adres, true, 303);
            exit;
        } else {
            sleep(1);
            $uyari = 'Anahtar yanlış. bet-ayar.php içindeki erisim_anahtari değerini aynen yazın.';
        }
    }
    if (!hash_equals($parmakIzi, (string) ($_SESSION['giris'] ?? ''))) {
        sayfaBasi('Hosting kontrolü', 'Devam etmek için bet-ayar.php içine yazdığınız erişim anahtarını girin.');
        if ($uyari !== '') {
            kutu('hata', 'Giriş yapılamadı', $uyari);
        }
        echo '<form method="post" class="panel giris"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
            . '<label for="anahtar">Erişim anahtarı</label>'
            . '<input id="anahtar" name="anahtar" type="password" required autocomplete="off" autofocus>'
            . '<button class="dugme" name="islem" value="giris">Giriş yap</button></form>';
        sayfaSonu();
        exit;
    }
    return $sonuc;
}

function sayfaBasi(string $baslik, string $aciklama, string $sayfa = ''): void
{
    echo '<!doctype html><html lang="tr" data-tema="koyu"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . e($baslik) . ' | bet.scai.tr</title>'
        . '<link rel="icon" type="image/webp" href="varlik/ikon/futbol.webp">'
        . '<link rel="stylesheet" href="varlik/stil.css"><script src="varlik/kontrol.js" defer></script></head><body>'
        . '<header class="ust"><span class="marka"><img src="varlik/ikon/futbol.webp" alt="" width="34" height="34">bet.scai.tr</span>';
    if ($sayfa !== '') {
        echo '<nav aria-label="Kontroller">';
        foreach (['index' => ['./', 'Hosting'], 'veritabani' => ['veritabani.php', 'Veritabanı']] as $ad => $bilgi) {
            echo '<a href="' . $bilgi[0] . '"' . ($ad === $sayfa ? ' aria-current="page"' : '') . '>' . $bilgi[1] . '</a>';
        }
        echo '</nav><form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
            . '<button class="sade" name="islem" value="cikis">Çıkış yap</button></form>';
    }
    echo '<button type="button" class="tema" id="tema" aria-label="Açık veya koyu temaya geç">'
        . '<img class="ay" src="varlik/ikon/ay.webp" alt="" width="28" height="28">'
        . '<img class="gunes" src="varlik/ikon/gunes.webp" alt="" width="28" height="28"></button></header>'
        . '<main><section class="sahne"><div><h1>' . e($baslik) . '</h1>'
        . ($aciklama !== '' ? '<p>' . e($aciklama) . '</p>' : '') . '</div>'
        . '<div class="toplar" aria-hidden="true"><img class="top1" src="varlik/ikon/futbol.webp" alt="" width="150" height="150">'
        . '<img class="top2" src="varlik/ikon/basketbol.webp" alt="" width="190" height="190"></div></section>';
}

function sayfaSonu(): void
{
    echo '</main><footer>Faz 0: hosting ve veritabanı kontrolü</footer></body></html>';
}

function kutu(string $durum, string $baslik, string $metin): void
{
    echo '<div class="kutu ' . e($durum) . '" role="status"><strong>' . e($baslik) . '</strong><p>' . e($metin) . '</p></div>';
}

/** Kontrol satırı. Durum: gecti, uyari, hata. */
function satir(string $ad, string $durum, string $deger, string $aciklama = ''): array
{
    return ['ad' => $ad, 'durum' => $durum, 'deger' => $deger, 'aciklama' => $aciklama];
}

function skor(array $gruplar): void
{
    $say = ['gecti' => 0, 'uyari' => 0, 'hata' => 0];
    foreach ($gruplar as $grup) {
        foreach ($grup['satirlar'] as $s) {
            $say[$s['durum']]++;
        }
    }
    echo '<dl class="skor"><div class="gecti"><dt>Geçti</dt><dd>' . $say['gecti'] . '</dd></div>'
        . '<div class="uyari"><dt>Uyarı</dt><dd>' . $say['uyari'] . '</dd></div>'
        . '<div class="hata"><dt>Hata</dt><dd>' . $say['hata'] . '</dd></div></dl>';
}

function gruplariBas(array $gruplar): void
{
    $etiket = ['gecti' => 'Geçti', 'uyari' => 'Uyarı', 'hata' => 'Hata'];
    echo '<div class="gruplar">';
    foreach ($gruplar as $grup) {
        echo '<section class="panel"><h2><img src="varlik/ikon/' . e($grup['ikon']) . '.webp" alt="" width="52" height="52">'
            . e($grup['baslik']) . '</h2><ul class="liste">';
        foreach ($grup['satirlar'] as $s) {
            echo '<li><div><strong>' . e($s['ad']) . '</strong><span class="deger">' . e($s['deger']) . '</span>'
                . ($s['aciklama'] !== '' ? '<p>' . e($s['aciklama']) . '</p>' : '') . '</div>'
                . '<span class="rozet ' . e($s['durum']) . '">' . $etiket[$s['durum']] . '</span></li>';
        }
        echo '</ul></section>';
    }
    echo '</div>';
}

/** Paylaşılabilir rapor. Şifre, kullanıcı adı, sunucu adı ve dosya yolu içermez. */
function raporBas(string $baslik, array $gruplar): void
{
    $metin = $baslik . "\n";
    foreach ($gruplar as $grup) {
        $metin .= "\n[" . $grup['baslik'] . "]\n";
        foreach ($grup['satirlar'] as $s) {
            $metin .= strtoupper($s['durum']) . ' - ' . $s['ad'] . ': ' . $s['deger'] . "\n";
        }
    }
    echo '<section class="panel rapor"><h2><img src="varlik/ikon/grafik.webp" alt="" width="52" height="52">Rapor</h2>'
        . '<p>Bu metinde şifre, kullanıcı adı, sunucu adresi veya dosya yolu yoktur. Kopyalayıp sohbete yapıştırabilirsiniz.</p>'
        . '<textarea id="rapor" readonly rows="10" aria-label="Rapor metni">' . e($metin) . '</textarea>'
        . '<button type="button" class="dugme" id="kopyala">Raporu kopyala</button></section>';
}
