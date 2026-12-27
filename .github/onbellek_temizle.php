<?php
declare(strict_types=1);

/**
 * Dağıtımdan sonra PHP önbelleğini (OPcache) temizler. Sunucuya rastgele bir adla
 * yüklenir, bir kez çağrılır ve kendini siler.
 */
@unlink(__FILE__);
clearstatcache(true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$temizlenen = 0;
$basarisiz = 0;
$acik = function_exists('opcache_invalidate') && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL);
if ($acik) {
    foreach (['', '/bet-kontrol', '/bet-kontrol/inc'] as $klasor) {
        foreach (glob(__DIR__ . $klasor . '/*.php') ?: [] as $dosya) {
            @opcache_invalidate($dosya, true) ? $temizlenen++ : $basarisiz++;
        }
    }
}
echo json_encode([
    'ok' => !$acik || ($temizlenen > 0 && $basarisiz === 0),
    'php' => PHP_VERSION,
    'temizlenen' => $temizlenen,
    'basarisiz' => $basarisiz,
    'betik_silindi' => !file_exists(__FILE__),
]), "\n";
