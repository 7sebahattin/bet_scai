<?php
/** FAZ 0 - Hosting ortam kontrolü. Sunucuda kalıcı değişiklik yapmaz. */
require __DIR__ . '/inc/ortak.php';
$sonuc = girisZorunlu();

function bayt(string $deger): int
{
    $deger = trim($deger);
    if ($deger === '-1') {
        return PHP_INT_MAX;
    }
    $carpan = ['k' => 1024, 'm' => 1048576, 'g' => 1073741824];
    return (int) $deger * ($carpan[strtolower(substr($deger, -1))] ?? 1);
}

$gruplar = [];

// PHP
$satirlar = [];
$satirlar[] = satir('PHP sürümü', PHP_VERSION_ID >= 80500 ? 'gecti' : 'hata', PHP_VERSION,
    PHP_VERSION_ID >= 80500 ? '' : 'Hosting panelinden bet.scai.tr için PHP 8.5 seçin.');
$satirlar[] = satir('PHP çalışma biçimi', 'gecti', PHP_SAPI);
$satirlar[] = satir('64 bit PHP', PHP_INT_SIZE === 8 ? 'gecti' : 'hata', PHP_INT_SIZE === 8 ? 'Evet' : 'Hayır');
$bellek = (string) ini_get('memory_limit');
$satirlar[] = satir('Bellek sınırı', bayt($bellek) >= 134217728 ? 'gecti' : 'uyari', $bellek,
    bayt($bellek) >= 134217728 ? '' : 'En az 128M önerilir.');
$sure = (int) ini_get('max_execution_time');
$satirlar[] = satir('En uzun çalışma süresi', $sure === 0 || $sure >= 30 ? 'gecti' : 'uyari', $sure === 0 ? 'Sınırsız' : $sure . ' sn',
    $sure === 0 || $sure >= 30 ? '' : 'En az 30 saniye önerilir. Veri çekme adımları kısa parçalara bölünecek.');
try {
    $an = new DateTimeImmutable('now', new DateTimeZone('Europe/Istanbul'));
    $satirlar[] = satir('Sunucu saati (İstanbul)', 'gecti', $an->format('d.m.Y H:i'), 'Bu saat kendi saatinizle aynı olmalı.');
} catch (Exception $hata) {
    $satirlar[] = satir('Saat dilimi verisi', 'hata', 'Europe/Istanbul bulunamadı');
}
$gruplar[] = ['baslik' => 'PHP', 'ikon' => 'php', 'satirlar' => $satirlar];

// Güvenlik ve dosyalar
$satirlar = [];
$satirlar[] = satir('HTTPS', httpsMi() ? 'gecti' : 'hata', httpsMi() ? 'Açık' : 'Kapalı');
$argon = defined('PASSWORD_ARGON2ID');
$satirlar[] = satir('Parola özeti', 'gecti', $argon ? 'Argon2id' : 'bcrypt', $argon ? '' : 'Argon2id bu sunucuda yok, bcrypt kullanılacak.');
$satirlar[] = satir('Gizli ayar dosyası', 'gecti', 'Web klasörünün dışında');
$ustKlasorler = '/(^|[\/\\\\])(public_html|httpdocs|htdocs|www)([\/\\\\]|$)/i';
if (preg_match($ustKlasorler, $sonuc['klasor'])) {
    $satirlar[] = satir('Ayar dosyasının konumu', 'uyari', 'Başka bir web klasöründe olabilir', 'Dosyayı public_html klasörünün içinden çıkarıp yanına, ana dizine taşıyın.');
}
$deneme = $sonuc['klasor'] . '/bet-yazma-testi-' . bin2hex(random_bytes(6)) . '.tmp';
$yazildi = @file_put_contents($deneme, 'test') === 4;
if (is_file($deneme)) {
    @unlink($deneme);
}
$satirlar[] = satir('Web klasörü dışına yazma', $yazildi ? 'gecti' : 'uyari', $yazildi ? 'Çalışıyor' : 'İzin yok',
    $yazildi ? 'Günlük, önbellek ve yedekler burada tutulacak.' : 'Günlük ve önbellek, web klasöründe .htaccess ile korunan bir yerde tutulacak.');
$satirlar[] = satir('open_basedir kısıtı', 'gecti', ini_get('open_basedir') ? 'Var, ayar dosyası okunabiliyor' : 'Yok');
$gruplar[] = ['baslik' => 'Güvenlik ve dosyalar', 'ikon' => 'guvenlik', 'satirlar' => $satirlar];

// Dış bağlantılar (yalnızca düğmeyle)
$baglantiTesti = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'baglanti' && csrfGecerliMi();
if ($baglantiTesti && function_exists('curl_multi_init')) {
    $hedefler = [
        'API-Football' => 'https://v3.football.api-sports.io/',
        'API-Basketball' => 'https://v1.basketball.api-sports.io/',
        'football-data.co.uk' => 'https://football-data.co.uk/',
        'openfootball (GitHub)' => 'https://raw.githubusercontent.com/openfootball/football.json/master/LICENSE.md',
        'balldontlie (NBA)' => 'https://api.balldontlie.io/',
        'The Odds API' => 'https://api.the-odds-api.com/',
    ];
    $coklu = curl_multi_init();
    $istekler = [];
    foreach ($hedefler as $ad => $url) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 10, CURLOPT_USERAGENT => 'hosting-check/1.0']);
        curl_multi_add_handle($coklu, $c);
        $istekler[$ad] = $c;
    }
    do {
        $kod = curl_multi_exec($coklu, $calisan);
        if ($calisan) {
            curl_multi_select($coklu, 0.5);
        }
    } while ($calisan && $kod === CURLM_OK);
    // Çoklu istekte hata kodları yalnızca buradan güvenilir okunur.
    $hatalar = [];
    while ($bilgi = curl_multi_info_read($coklu)) {
        $hatalar[spl_object_id((object) $bilgi['handle'])] = $bilgi['result'];
    }
    $satirlar = [];
    foreach ($istekler as $ad => $c) {
        $http = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $hataKodu = $hatalar[spl_object_id((object) $c)] ?? 0;
        if ($http > 0) {
            $satirlar[] = satir($ad, 'gecti', 'Sunucuya ulaşıldı (HTTP ' . $http . ')');
        } else {
            $satirlar[] = satir($ad, 'uyari', 'Ulaşılamadı (cURL ' . $hataKodu . ')',
                trim(curl_strerror($hataKodu) . '. IP: ' . (curl_getinfo($c, CURLINFO_PRIMARY_IP) ?: 'yok')));
        }
        curl_multi_remove_handle($coklu, $c);
    }
    $gruplar[] = ['baslik' => 'Veri kaynaklarına erişim', 'ikon' => 'ag', 'satirlar' => $satirlar];
}

// Eklentiler
$satirlar = [];
$zorunlu = [
    'pdo' => 'Veritabanı bağlantısı', 'pdo_mysql' => 'MySQL / MariaDB sürücüsü', 'curl' => 'API ve veri dosyası indirme',
    'json' => 'API yanıtlarını okuma', 'mbstring' => 'Türkçe karakterler', 'openssl' => 'HTTPS ve şifreleme',
    'ctype' => 'Girdi doğrulama', 'filter' => 'Girdi doğrulama', 'hash' => 'Özet ve imza',
];
foreach ($zorunlu as $ad => $neden) {
    $var = extension_loaded($ad);
    $satirlar[] = satir($ad, $var ? 'gecti' : 'hata', $var ? 'Yüklü' : 'Eksik',
        $neden . ($var ? '' : '. Zorunlu: PHP eklentileri bölümünden açın.'));
}
$onerilen = ['intl' => 'Türkçe sıralama ve tarih biçimi', 'fileinfo' => 'Yüklenen dosyanın türünü doğrulama', 'zip' => 'Yedekleri sıkıştırma'];
foreach ($onerilen as $ad => $neden) {
    $var = extension_loaded($ad);
    $satirlar[] = satir($ad, $var ? 'gecti' : 'uyari', $var ? 'Yüklü' : 'Eksik', $neden . ($var ? '' : '. Zorunlu değil, önerilir.'));
}
$opcache = filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN);
$satirlar[] = satir('OPcache', $opcache ? 'gecti' : 'uyari', $opcache ? 'Açık' : 'Kapalı', 'Sayfaları hızlandırır' . ($opcache ? '' : '. Zorunlu değil, önerilir.'));
$gruplar[] = ['baslik' => 'PHP eklentileri', 'ikon' => 'eklenti', 'satirlar' => $satirlar];

sayfaBasi('Hosting kontrolü', 'bet.scai.tr sunucusunun uygulamaya hazır olup olmadığını gösterir. Sunucuda kalıcı bir değişiklik yapmaz.', 'index');
skor($gruplar);
gruplariBas($gruplar);
echo '<section class="panel" id="htaccess"><h2><img src="varlik/ikon/anahtar.webp" alt="" width="52" height="52">.htaccess desteği</h2>'
    . '<ul class="liste"><li><div><strong>Klasör gizleme</strong><span class="deger" id="engel-deger">Tarayıcınızda sınanıyor</span></div><span class="rozet" id="engel-rozet">Bekliyor</span></li>'
    . '<li><div><strong>Adres yönlendirme (mod_rewrite)</strong><span class="deger" id="yon-deger">Tarayıcınızda sınanıyor</span></div><span class="rozet" id="yon-rozet">Bekliyor</span></li></ul></section>';
echo '<section class="panel"><h2><img src="varlik/ikon/ag.webp" alt="" width="52" height="52">Veri kaynaklarına erişim testi</h2>'
    . '<p>Hostingin dış adreslere çıkıp çıkamadığını sınar. API anahtarı gerekmez. HTTP 401, 403 veya 404 normaldir: yalnızca sunucuya ulaşıldığını gösterir, veriye erişim hakkını değil.</p>'
    . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><button class="dugme" name="islem" value="baglanti">Bağlantıları test et</button></form></section>';
raporBas('bet.scai.tr hosting raporu', $gruplar);
sayfaSonu();
