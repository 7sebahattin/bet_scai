<?php
/**
 * Tek seferlik bağlantı kurulumu.
 * Veritabanı şifresini doğrular ve web klasörünün dışına bet-ayar.php yazar.
 * Dosya oluştuktan sonra bu ekran kendini kapatır. Ekranı yalnızca doğru
 * veritabanı şifresini bilen kişi tamamlayabilir.
 */
require __DIR__ . '/inc/ortak.php';
guvenlikBasliklari();

const VT_AD = 'derspros_bets';
const VT_KULLANICI = 'derspros_sebahattin';

if (ayarOku()['durum'] !== 'yok') {
    header('Location: ./', true, 303);
    exit;
}
$yerel = PHP_SAPI === 'cli-server';
if (!httpsMi() && !$yerel) {
    sayfaBasi('Güvenli bağlantı gerekli', '');
    kutu('hata', 'Bu sayfa yalnızca HTTPS ile çalışır', 'Adresin başına https:// yazarak yeniden açın.');
    sayfaSonu();
    exit;
}
oturumAc($yerel);

/** Kurulumu yapar. Sorun varsa [başlık, açıklama], yoksa null döndürür. */
function kur(string $anahtar, string $tekrar, string $sifre): ?array
{
    if (strlen($anahtar) < 16) {
        return ['Erişim anahtarı kısa', 'En az 16 karakter yazın.'];
    }
    if (!hash_equals($anahtar, $tekrar)) {
        return ['Anahtarlar aynı değil', 'Erişim anahtarını iki alana da aynı yazın.'];
    }
    if ($sifre === '' || hash_equals($sifre, $anahtar)) {
        return ['Veritabanı şifresini kontrol edin', 'Şifre boş olamaz ve erişim anahtarıyla aynı olamaz.'];
    }
    if (!extension_loaded('pdo_mysql')) {
        return ['pdo_mysql eklentisi kapalı', 'Hosting panelindeki PHP Version seçici bölümünden pdo_mysql eklentisini açın.'];
    }

    // Şifre denemelerini sıraya sokar: aynı anda tek deneme, her biri en az 2 saniye.
    $kilit = fopen(sys_get_temp_dir() . '/bet-kurulum-' . md5(__DIR__) . '.lock', 'c');
    if (!$kilit || !flock($kilit, LOCK_EX | LOCK_NB)) {
        return ['Başka bir deneme sürüyor', 'Birkaç saniye sonra yeniden deneyin.'];
    }
    sleep(2);

    $sunucu = getenv('BET_DB_SUNUCU') ?: 'localhost';
    try {
        new PDO('mysql:host=' . $sunucu . ';port=3306;dbname=' . VT_AD . ';charset=utf8mb4', VT_KULLANICI, $sifre,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
    } catch (PDOException $hata) {
        $kod = (int) $hata->getCode();
        $aciklama = [
            1044 => 'Kullanıcı veritabanına eklenmemiş. Panelde Veritabanları bölümünden derspros_sebahattin kullanıcısını derspros_bets veritabanına ekleyip tüm yetkileri verin.',
            1045 => 'Veritabanı şifresi yanlış. derspros_sebahattin kullanıcısının şifresini yazın.',
            1049 => 'derspros_bets adında bir veritabanı yok. Panelde Veritabanları bölümünden oluşturun.',
        ];
        return ['Veritabanına bağlanılamadı', $aciklama[$kod] ?? 'Hata kodu ' . $kod . '. Bu kodu sohbete yazın.'];
    }

    $icerik = "<?php\n// Kurulum ekranı oluşturdu. Paylaşmayın.\nreturn " . var_export([
        'erisim_anahtari' => $anahtar,
        'veritabani' => ['sunucu' => $sunucu, 'port' => 3306, 'ad' => VT_AD, 'kullanici' => VT_KULLANICI, 'sifre' => $sifre],
    ], true) . ";\n";
    $yol = dirname(webKoku()) . '/bet-ayar.php';
    $eskiMaske = umask(0077);
    $dosya = @fopen($yol, 'x'); // Var olan dosyanın üzerine yazmaz.
    umask($eskiMaske);
    if (!$dosya) {
        return ['Ayar dosyası yazılamadı', 'Sunucu, web klasörünün dışına yazmaya izin vermiyor. Bu mesajı sohbete iletin.'];
    }
    $tamam = fwrite($dosya, $icerik) === strlen($icerik);
    if (!fclose($dosya) || !$tamam) {
        @unlink($yol);
        return ['Ayar dosyası yazılamadı', 'Disk alanı dolmuş olabilir. Yer açıp yeniden deneyin.'];
    }
    $_SESSION['giris'] = hash('sha256', $anahtar);
    session_regenerate_id(true);
    return null;
}

$sorun = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $alan = static function (string $ad): string {
        return is_string($_POST[$ad] ?? null) ? $_POST[$ad] : '';
    };
    $sorun = csrfGecerliMi()
        ? kur($alan('anahtar'), $alan('tekrar'), $alan('sifre'))
        : ['Form süresi doldu', 'Alanları yeniden doldurup gönderin.'];
    if ($sorun === null) {
        header('Location: veritabani.php', true, 303);
        exit;
    }
}

sayfaBasi('İlk kurulum', 'Bir erişim anahtarı belirleyin ve veritabanı şifresini girin. Bu ekran yalnızca bir kez açılır.');
if ($sorun) {
    kutu('hata', $sorun[0], $sorun[1]);
}
echo '<form method="post" class="panel giris"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
    . '<label for="anahtar">Erişim anahtarı (en az 16 karakter)</label>'
    . '<input id="anahtar" name="anahtar" type="password" required minlength="16" autocomplete="new-password">'
    . '<label for="tekrar">Erişim anahtarı, yeniden</label>'
    . '<input id="tekrar" name="tekrar" type="password" required minlength="16" autocomplete="new-password">'
    . '<label for="sifre">Veritabanı şifresi (' . VT_KULLANICI . ')</label>'
    . '<input id="sifre" name="sifre" type="password" required autocomplete="off">'
    . '<button class="dugme">Kurulumu tamamla</button></form>';
sayfaSonu();
