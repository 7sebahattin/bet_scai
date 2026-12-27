<?php
declare(strict_types=1);

/** Veritabanı testlerinin ortak kısmı. DİKKAT: test veritabanındaki tabloları siler, yalnızca test sunucusunda çalıştırın. */
require __DIR__ . '/../app/bootstrap.php';
ini_set('error_log', ''); // Testlerde uyarılar ekranda görünsün

use App\Core\Config;
use App\Core\Database;

if (getenv('TEST_DB_SIFRE') === false || in_array(getenv('BET_DB_SUNUCU'), [false, '', 'localhost'], true)) {
    fwrite(STDERR, "TEST_DB_SIFRE ve BET_DB_SUNUCU gerekli.\n");
    exit(1);
}
$configFile = (string) tempnam(sys_get_temp_dir(), 'bet');
file_put_contents($configFile, '<?php return ' . var_export(['erisim_anahtari' => str_repeat('x', 16), 'veritabani' => [
    'sunucu' => getenv('BET_DB_SUNUCU'), 'ad' => 'derspros_bets', 'kullanici' => 'derspros_sebahattin', 'sifre' => getenv('TEST_DB_SIFRE'),
]], true) . ';');
$db = Database::connect(Config::load($configFile));
unlink($configFile);

function check(bool $ok, string $name): void
{
    if (!$ok) {
        fwrite(STDERR, "BAŞARISIZ: $name\n");
        exit(1);
    }
}
function wipe(Database $db): void
{
    $db->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($db->rows('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') as $row) {
        $db->pdo->exec('DROP TABLE `' . $row['t'] . '`');
    }
    $db->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}
function rejects(callable $work): bool
{
    try {
        $work();
        return false;
    } catch (Throwable) {
        return true;
    }
}
