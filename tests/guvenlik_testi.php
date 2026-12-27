<?php
declare(strict_types=1);

/** Deneme sınırı, oturum yenileme, günlük ve ayar hataları. DİKKAT: test veritabanındaki tabloları siler. */
ob_start(); // Komut satırında oturum başlıkları çıktıdan önce gönderilebilsin
require __DIR__ . '/ortak.php';

use App\Core\ApiKeys;
use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Migrator;
use App\Security\Auth;
use App\Security\Password;
use App\Security\Session;

wipe($db);
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
(new ReflectionProperty(App::class, 'db'))->setValue(null, $db);

// Deneme sınırı: aynı ev bağlantısının bütün IPv6 adresleri tek sayılır
$attempts = static fn (string $prefix): array => array_map(static fn (int $i): bool => Auth::registerAttempt($prefix . $i) !== null, range(1, 6));
check($attempts('2001:db8:1:2::') === [true, true, true, true, true, false], 'aynı IPv6 ağı sınırı paylaşır');
check(Auth::registerAttempt('2001:db8:1:3::1') !== null, 'başka IPv6 ağı etkilenmez');
check(!in_array(false, $attempts('198.51.100.'), true) && !in_array(false, $attempts('::ffff:203.0.113.'), true), 'IPv4 adresleri ayrı sayılır');

// Yanıt süresi kullanıcı adının varlığını ele vermez
$db->run('DELETE FROM login_attempts');
$db->run('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)', ['yonetici', Password::hash('Uzun-Sifre-2026!'), utc_now()]);
$fastest = static function (string $username): int {
    $times = [];
    for ($i = 1; $i <= 5; $i++) {
        $start = hrtime(true);
        check(Auth::attempt($username, 'yanlis', "198.51.100.$i") === 'Kullanıcı adı veya şifre yanlış.', 'hatalı giriş iletisi aynı');
        $times[] = hrtime(true) - $start;
    }
    return min($times);
};
$ratio = $fastest('olmayan') / $fastest('yonetici');
check($ratio > 0.5 && $ratio < 1.6, 'yanıt süresi kullanıcı adına göre değişmez: ' . round($ratio, 2));

// Kimlik yenilenirken eski kimlikle gelen istek oturumu düşürmez, süresi geçen eski kimlik ise geçersizdir
$open = static function (string $id): string {
    session_id($id);
    Session::start(false);
    return (string) session_id();
};
$old = $open('');
$_SESSION['user_id'] = 7;
$_SESSION['rotated'] = time() - 1000;
session_write_close();
$new = $open($old);
check($new !== $old && $_SESSION['user_id'] === 7 && !isset($_SESSION['replaced']), 'oturum kimliği yenilenir');
session_write_close();
$open($old);
check(($_SESSION['user_id'] ?? null) === 7, 'yoldaki istek eski kimlikle de açık kalır');
session_write_close();
$file = APP_ROOT . "/storage/sessions/sess_$old";
file_put_contents($file, preg_replace('/replaced\|i:\d+/', 'replaced|i:' . (time() - 61), (string) file_get_contents($file), 1, $replaced));
$open($old);
check($replaced === 1 && !isset($_SESSION['user_id']), 'eski kimlik bir dakika sonra geçersizdir');
Session::reset();
session_write_close();

// Günlük: gizli değer yazılmaz, dosya sınırsız büyümez
$log = (string) tempnam(sys_get_temp_dir(), 'log');
ini_set('error_log', $log);
Logger::exception(new RuntimeException('hata: ' . getenv('TEST_DB_SIFRE') . ' ' . str_repeat('x', 16)));
check(str_contains((string) file_get_contents($log), 'RuntimeException: hata: *** *** (guvenlik_testi.php:'), 'gizli değerler günlüğe yazılmaz');
ApiKeys::$directory = sys_get_temp_dir() . '/anahtar' . bin2hex(random_bytes(4));
mkdir(ApiKeys::$directory);
ApiKeys::set('odds_api', 'gizli-anahtar-42');
Logger::exception(new RuntimeException('istek: gizli-anahtar-42 ' . str_repeat('x', 16)));
check(str_contains((string) file_get_contents($log), 'istek: *** ***') && !str_contains((string) file_get_contents($log), 'gizli-anahtar'), 'API anahtarı günlüğe yazılmaz');
file_put_contents(ApiKeys::$directory . '/bet-anahtarlar.php', '<?php return [');
Logger::exception(new RuntimeException('bozuk: ' . getenv('TEST_DB_SIFRE')));
check(str_contains((string) file_get_contents($log), 'bozuk: ***'), 'anahtar dosyası bozukken de şifre silinir');
unlink(ApiKeys::$directory . '/bet-anahtarlar.php');
rmdir(ApiKeys::$directory);
ApiKeys::$directory = null;
ini_set('error_log', '');
unlink($log);
$copy = sys_get_temp_dir() . '/bet' . bin2hex(random_bytes(4));
mkdir("$copy/app/Helpers", 0700, true);
mkdir("$copy/storage/logs", 0700, true);
copy(APP_ROOT . '/app/bootstrap.php', "$copy/app/bootstrap.php");
copy(APP_ROOT . '/app/Helpers/functions.php', "$copy/app/Helpers/functions.php");
file_put_contents("$copy/storage/logs/app.log", str_repeat('x', 2_000_001));
exec(PHP_BINARY . ' -r ' . escapeshellarg("require '$copy/app/bootstrap.php'; error_log('yeni');"));
check(filesize("$copy/storage/logs/app.eski.log") === 2_000_001 && str_ends_with((string) file_get_contents("$copy/storage/logs/app.log"), "yeni\n"), 'dolan günlük bir yedeğe döner');

// Ayar ve bağlantı hataları açıklama verir, ayrıntı sızdırmaz
$problem = static function (string $config) use ($copy): string {
    (new ReflectionProperty(Config::class, 'current'))->setValue(null, null);
    file_put_contents("$copy/ayar.php", "<?php return ['erisim_anahtari' => 'xxxxxxxxxxxxxxxx', 'veritabani' => [$config]];");
    try {
        Database::connect(Config::load("$copy/ayar.php"));
        return '';
    } catch (HttpException $e) {
        return $e->getMessage() . ($e->getPrevious() === null ? '' : ' önceki hata eklenmiş');
    }
};
ini_set('error_log', '/dev/null');
check(str_starts_with($problem("'sifre' => 'ci'GizliParca-1'"), 'Ayar dosyası') && str_starts_with($problem("'ad' => 'x'"), 'Ayar dosyası'), 'bozuk ayar dosyası');
check(str_starts_with($problem("'sunucu' => '127.0.0.1', 'port' => 1, 'ad' => 'x', 'kullanici' => 'x', 'sifre' => 'GizliParca'"), 'Veritabanına bağlanılamadı.'), 'veritabanı kapalı');
exec('rm -r ' . escapeshellarg($copy));
wipe($db);
echo "Tüm güvenlik testleri geçti.\n";
