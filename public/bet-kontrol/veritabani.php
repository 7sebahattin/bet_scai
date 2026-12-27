<?php
/**
 * FAZ 0 - Veritabanı bağlantı ve yetki kontrolü.
 * Rastgele adlı iki geçici test tablosu oluşturur ve sonunda siler.
 * Var olan tablolara dokunmaz.
 */
require __DIR__ . '/inc/ortak.php';
$sonuc = girisZorunlu();
$vt = $sonuc['ayar']['veritabani'];

/** Hata iletisinde kullanıcı ve sunucu adı geçebildiği için ham metin gösterilmez. */
function hataAcikla(Throwable $hata): array
{
    $kod = $hata instanceof PDOException && isset($hata->errorInfo[1]) ? (int) $hata->errorInfo[1] : (int) $hata->getCode();
    $liste = [
        1044 => 'Kullanıcının bu veritabanına yetkisi yok. Panelden kullanıcıyı veritabanına ekleyip tüm yetkileri verin.',
        1045 => 'Kullanıcı adı veya şifre yanlış. bet-ayar.php içindeki değerleri kontrol edin.',
        1049 => 'Bu adda bir veritabanı yok. Panelden veritabanı adını kontrol edin.',
        1142 => 'Kullanıcının bu işlem için yetkisi yok. Panelden tüm yetkileri verin.',
        1698 => 'Sunucu bu kullanıcıyla şifreli girişi reddediyor. Hosting desteğine sorun.',
        2002 => 'Veritabanı sunucusuna ulaşılamadı. Panelden MySQL sunucu adını kontrol edin.',
        2003 => 'Veritabanı sunucusu bağlantıyı kabul etmedi. Sunucu adını ve portu kontrol edin.',
        2005 => 'Veritabanı sunucu adı bulunamadı. Panelden sunucu adını kontrol edin.',
        2006 => 'Sunucu bağlantıyı kapattı. Biraz sonra yeniden deneyin.',
    ];
    return ['Hata kodu ' . $kod, $liste[$kod] ?? 'Bu kodu hosting desteğine veya sohbete iletin.'];
}

$gruplar = [];
$calistir = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'vt_test' && csrfGecerliMi();
if ($calistir) {
    $satirlar = [];
    $pdo = null;
    $eksik = [];
    foreach (['sunucu', 'ad', 'kullanici', 'sifre'] as $alan) {
        if (!isset($vt[$alan]) || $vt[$alan] === '' || $vt[$alan] === DOLDURULMAMIS) {
            $eksik[] = $alan;
        }
    }
    if ($eksik) {
        $satirlar[] = satir('Ayar dosyası', 'hata', 'Eksik alan: ' . implode(', ', $eksik), 'bet-ayar.php içinde bu alanları doldurun.');
    } elseif (!extension_loaded('pdo_mysql')) {
        $satirlar[] = satir('pdo_mysql', 'hata', 'Eksik', 'Hosting panelinden pdo_mysql eklentisini açın.');
    } else {
        try {
            $dsn = 'mysql:host=' . $vt['sunucu'] . ';port=' . (int) ($vt['port'] ?? 3306) . ';dbname=' . $vt['ad'] . ';charset=utf8mb4';
            $pdo = new PDO($dsn, (string) $vt['kullanici'], (string) $vt['sifre'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 8,
            ]);
            $satirlar[] = satir('Bağlantı', 'gecti', 'Kuruldu');
        } catch (Throwable $hata) {
            [$deger, $aciklama] = hataAcikla($hata);
            $satirlar[] = satir('Bağlantı', 'hata', $deger, $aciklama);
        }
    }

    if ($pdo) {
        try {
            $surum = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $maria = stripos($surum, 'mariadb') !== false;
            preg_match('/\d+\.\d+(\.\d+)?/', $maria ? (string) preg_replace('/^5\.5\.5-/', '', $surum) : $surum, $eslesme);
            $yeterli = version_compare($eslesme[0] ?? '0', $maria ? '10.4' : '8.0', '>=');
            $satirlar[] = satir($maria ? 'MariaDB sürümü' : 'MySQL sürümü', $yeterli ? 'gecti' : 'uyari', $eslesme[0] ?? 'Okunamadı',
                $yeterli ? '' : 'Önerilen en düşük sürüm: MariaDB 10.4 veya MySQL 8.0. Şema bu sürüme göre uyarlanacak.');
            $sayac = $pdo->query("SELECT COUNT(*) FROM information_schema.COLLATIONS WHERE COLLATION_NAME = 'utf8mb4_unicode_ci'");
            $varMi = (int) $sayac->fetchColumn() > 0;
            $satirlar[] = satir('utf8mb4_unicode_ci', $varMi ? 'gecti' : 'hata', $varMi ? 'Destekleniyor' : 'Yok');
            $varsayilan = $pdo->query('SELECT DEFAULT_CHARACTER_SET_NAME k, DEFAULT_COLLATION_NAME c FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()')->fetch();
            $uygun = ($varsayilan['c'] ?? '') === 'utf8mb4_unicode_ci';
            $satirlar[] = satir('Veritabanı varsayılanı', $uygun ? 'gecti' : 'uyari', $varsayilan['c'] ?? 'Okunamadı',
                $uygun ? '' : 'Sorun değil: tablolar oluşturulurken doğru karakter seti ayrıca belirtilecek.');
            $adet = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchColumn();
            $satirlar[] = satir('Mevcut tablo sayısı', $adet === 0 ? 'gecti' : 'uyari', (string) $adet,
                $adet === 0 ? 'Veritabanı boş, kuruluma uygun.' : 'Veritabanında tablo var. Kurulumdan önce ne olduklarını birlikte kontrol edelim.');
            $pdo->exec("SET time_zone = '+00:00'");
            $fark = abs(time() - (int) strtotime($pdo->query('SELECT NOW()')->fetchColumn() . ' UTC'));
            $satirlar[] = satir('UTC saat', $fark <= 60 ? 'gecti' : 'uyari', $fark <= 60 ? 'Doğru' : $fark . ' sn fark',
                $fark <= 60 ? '' : 'PHP ve veritabanı saatleri farklı. Uygulama zamanı PHP üzerinden yazacak.');
        } catch (Throwable $hata) {
            [$deger, $aciklama] = hataAcikla($hata);
            $satirlar[] = satir('Sunucu bilgileri', 'hata', $deger, $aciklama);
        }
    }
    $gruplar[] = ['baslik' => 'Bağlantı', 'ikon' => 'veritabani', 'satirlar' => $satirlar];

    if ($pdo) {
        $satirlar = [];
        $ek = bin2hex(random_bytes(6));
        $ana = 'faz0_ana_' . $ek;
        $alt = 'faz0_alt_' . $ek;
        $adim = 'Tablo oluşturma';
        try {
            $son = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $pdo->exec("CREATE TABLE `$ana` (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ad VARCHAR(190) NOT NULL, ayrinti JSON NULL, UNIQUE KEY uq_ad (ad))$son");
            $satirlar[] = satir($adim, 'gecti', 'Çalışıyor');

            $adim = 'Yabancı anahtar';
            $pdo->exec("CREATE TABLE `$alt` (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ana_id BIGINT UNSIGNED NOT NULL, olasilik DECIMAL(9,8) NULL, CONSTRAINT `fk_$ek` FOREIGN KEY (ana_id) REFERENCES `$ana` (id))$son");
            $engellendi = false;
            try {
                $pdo->exec("INSERT INTO `$alt` (ana_id) VALUES (999)");
            } catch (PDOException $beklenen) {
                if ((int) ($beklenen->errorInfo[1] ?? 0) !== 1452) {
                    throw $beklenen;
                }
                $engellendi = true;
            }
            $satirlar[] = satir($adim, $engellendi ? 'gecti' : 'hata', $engellendi ? 'Hatalı kaydı engelledi' : 'Hatalı kaydı engellemedi');

            $adim = 'Tablo değiştirme ve indeks';
            $pdo->exec("ALTER TABLE `$alt` ADD COLUMN not_metni VARCHAR(50) NULL, ADD INDEX ix_olasilik (olasilik)");
            $satirlar[] = satir($adim, 'gecti', 'Çalışıyor');

            $adim = 'Türkçe karakter ve JSON';
            $yazi = 'Şampiyonluk ĞÜİŞÖÇ ğüışöç ⚽🏀';
            $ekle = $pdo->prepare("INSERT INTO `$ana` (ad, ayrinti) VALUES (?, ?)");
            $ekle->execute([$yazi, '{"gol": 2.5}']);
            $oku = $pdo->prepare("SELECT ad, ayrinti FROM `$ana` WHERE id = ?");
            $oku->execute([$pdo->lastInsertId()]);
            $kayit = $oku->fetch();
            $ayni = $kayit['ad'] === $yazi && (json_decode($kayit['ayrinti'], true)['gol'] ?? null) === 2.5;
            $satirlar[] = satir($adim, $ayni ? 'gecti' : 'hata', $ayni ? 'Eksiksiz okundu' : 'Bozuk okundu');

            $adim = 'İşlem geri alma';
            $pdo->beginTransaction();
            $ekle->execute(['geri alınacak', null]);
            $pdo->rollBack();
            $geri = (int) $pdo->query("SELECT COUNT(*) FROM `$ana`")->fetchColumn() === 1;
            $satirlar[] = satir($adim, $geri ? 'gecti' : 'hata', $geri ? 'Çalışıyor' : 'Çalışmıyor', 'Kasa hareketlerinin yarım kalmaması için gerekli.');
        } catch (Throwable $hata) {
            [$deger, $aciklama] = hataAcikla($hata);
            $satirlar[] = satir($adim, 'hata', $deger, $aciklama);
        } finally {
            try {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $pdo->exec("DROP TABLE IF EXISTS `$alt`");
                $pdo->exec("DROP TABLE IF EXISTS `$ana`");
                $satirlar[] = satir('Test tablolarını silme', 'gecti', 'Silindi');
            } catch (Throwable $hata) {
                $satirlar[] = satir('Test tablolarını silme', 'hata', 'Silinemedi', 'phpMyAdmin üzerinden ' . $alt . ' ve ' . $ana . ' tablolarını silin.');
            }
        }
        $gruplar[] = ['baslik' => 'Yetkiler ve özellikler', 'ikon' => 'guvenlik', 'satirlar' => $satirlar];
    }
}

sayfaBasi('Veritabanı kontrolü', 'Bağlantıyı ve kurulum için gereken yetkileri sınar.', 'veritabani');
if ($gruplar) {
    skor($gruplar);
    gruplariBas($gruplar);
}
echo '<section class="panel"><h2><img src="varlik/ikon/veritabani.webp" alt="" width="52" height="52">'
    . ($gruplar ? 'Testi yinele' : 'Testi başlat') . '</h2>'
    . '<p>Test, rastgele adlı iki tablo oluşturur ve bitince siler. Mevcut tablolarınıza dokunmaz.</p>'
    . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><button class="dugme" name="islem" value="vt_test">Veritabanını test et</button></form></section>';
if ($gruplar) {
    raporBas('bet.scai.tr veritabanı raporu', $gruplar);
}
sayfaSonu();
