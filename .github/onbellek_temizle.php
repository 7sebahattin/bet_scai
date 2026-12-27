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
    foreach ([__DIR__, dirname(__DIR__) . '/bet_app'] as $kok) {
        if (!is_dir($kok)) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($kok, FilesystemIterator::SKIP_DOTS)) as $dosya) {
            if ($dosya->getExtension() === 'php') {
                @opcache_invalidate($dosya->getPathname(), true) ? $temizlenen++ : $basarisiz++;
            }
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
