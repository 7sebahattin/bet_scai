<?php
declare(strict_types=1);

/** Yedek alınır, tablolar silinir, geri yüklenir ve her satır karşılaştırılır. DİKKAT: test veritabanındaki tabloları siler. */
require __DIR__ . '/ortak.php';

use App\Core\Migrator;
use App\Services\Automation;
use App\Services\BackupService;
use App\Services\HealthService;

wipe($db);
$migrator = new Migrator($db, __DIR__ . '/../database/migrations');
$migrator->migrate();
BackupService::$directory = sys_get_temp_dir() . '/yedek' . bin2hex(random_bytes(4));
$dir = BackupService::$directory;
$service = new BackupService($db);
$hard = "Tırnak ' \" ters \\ satır\r\n\t; -- yorum /* */ \\' ğüşıöç 🏀 \0 son;\n";
$db->run("INSERT INTO users (username, password_hash, created_at) VALUES ('deneme', ?, ?)", [$hard, utc_now()]);
$db->run("INSERT INTO app_settings (setting_key, setting_value, updated_at) VALUES ('zor', ?, ?), ('bos', '', ?), ('yok', NULL, ?)", [$hard, utc_now(), utc_now(), utc_now()]);
for ($i = 0; $i < 60; $i++) { // Birden çok INSERT parçası oluşsun
    $db->run('INSERT INTO app_settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)', ["uzun$i", str_repeat("x'\\", 6000), utc_now()]);
}
$db->run("INSERT INTO login_attempts (ip_hash, attempted_at) VALUES (?, ?)", [str_repeat('a', 64), utc_now()]);

$content = static function () use ($db): array {
    $all = [];
    foreach ($db->rows('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY 1') as $r) {
        $create = $db->row("SHOW CREATE TABLE `{$r['t']}`")['Create Table'];
        $all[$r['t']] = [preg_replace('/ AUTO_INCREMENT=\d+/', '', $create), hash('sha256', serialize($db->rows("SELECT * FROM `{$r['t']}` ORDER BY 1")))];
    }
    return $all;
};
$before = $content();
$name = $service->create();
$path = (string) $service->path($name);
check(is_file($path) && (fileperms($path) & 0777) === 0600 && (fileperms($dir) & 0777) === 0700, 'yedek dosyası yalnızca sahibine açık');
$sql = (string) gzdecode((string) file_get_contents($path));
check(substr_count($sql, 'INSERT INTO `app_settings`') >= 2 && !str_contains($sql, 'INSERT INTO `login_attempts`'), 'parçalı yazım, günlük tabloları boş');
check($db->pdo->inTransaction() === false && (int) $db->value('SELECT COUNT(*) FROM app_settings') >= 63, 'bağlantı yedekten sonra kullanılabilir');

// Geri yükleme, phpMyAdmin gibi ayrı bir istemciyle
wipe($db);
file_put_contents("$dir/geri.sql", $sql);
putenv('MYSQL_PWD=' . getenv('TEST_DB_SIFRE'));
$client = trim((string) shell_exec('command -v mariadb || command -v mysql'));
check($client !== '', 'mariadb istemcisi kurulu olmalı');
exec($client . (str_ends_with($client, 'mariadb') ? ' --skip-ssl' : '') . ' -h ' . escapeshellarg((string) getenv('BET_DB_SUNUCU')) . ' -u derspros_sebahattin derspros_bets < ' . escapeshellarg("$dir/geri.sql") . ' 2>&1', $output, $code);
check($code === 0, 'yedek geri yüklenir: ' . implode(' ', $output));
unlink("$dir/geri.sql");
$after = $content();
foreach ($before as $table => $expected) {
    check($expected[0] === ($after[$table][0] ?? null), "tablo yapısı aynı: $table");
    check($table === 'login_attempts' || $expected[1] === $after[$table][1], "satırlar aynı: $table");
}
check(count($after) === count($before) && $migrator->pending() === [], 'bütün tablolar geri gelir, göç beklemez');
check($db->value("SELECT password_hash FROM users WHERE username = 'deneme'") === $hard, 'zor karakterler bozulmaz');

// Saklama sınırı, günlük tekrar ve hata
for ($i = 1; $i <= 12; $i++) {
    file_put_contents(sprintf('%s/bet-202001%02d-000000-abcdef.sql.gz', $dir, $i), 'x');
}
touch("$dir/bet-eski.sql.gz.tmp", time() - 7200);
file_put_contents("$dir/baska.txt", 'x');
$service->create();
$list = $service->all();
check(count($list) === BackupService::KEEP && $list[9]['name'] === 'bet-20200105-000000-abcdef.sql.gz', 'en yeni on yedek kalır');
check(!is_file("$dir/bet-eski.sql.gz.tmp") && is_file("$dir/baska.txt"), 'yarım dosya silinir, başka dosyaya dokunulmaz');
$service->daily();
check($service->all() === $list, 'günde bir yedek');
foreach ($list as $b) {
    unlink("$dir/{$b['name']}");
}
Automation::process($db);
check(count($service->all()) === 1, 'otomatik çalışma yedek alır');
$checks = array_column((new HealthService($db))->checks(), 'ok', 'name');
check($checks['Son yedek'] && !$checks['Zamanlayıcı'] && !$checks['Son veri'], 'site durumu');
unlink($dir . '/' . $service->all()[0]['name']);
unlink("$dir/baska.txt");
rmdir($dir);
file_put_contents($dir, ''); // Klasör açılamaz
ini_set('error_log', $dir);
$db->run("UPDATE app_settings SET updated_at = '2020-01-01' WHERE setting_key = 'yedek_denemesi'");
Automation::process($db);
$log = (string) file_get_contents($dir);
check(str_contains($log, 'Yedek klasörü açılamadı') && count((new HealthService($db))->log()) === 1, 'yedek hatası diğer işleri durdurmaz, durumda görünür');
Automation::process($db);
clearstatcache();
check((string) file_get_contents($dir) === $log, 'başarısız yedek hemen yinelenmez');
ini_set('error_log', '');
unlink($dir);
wipe($db);
echo "Tüm yedek testleri geçti.\n";
