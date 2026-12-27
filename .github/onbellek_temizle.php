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

// Sunucudan veri kaynaklarına çıkış var mı? Yalnızca bilgi verir, dağıtımı durdurmaz.
$kaynaklar = [];
foreach (['www.thesportsdb.com' => '/api/v1/json/123/eventsnextleague.php?id=4339', 'raw.githubusercontent.com' => '/openfootball/football.json/master/LICENSE.md'] as $alan => $yol) {
    $c = curl_init('https://' . $alan . $yol);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 8, CURLOPT_USERAGENT => 'PHP-cURL']);
    curl_exec($c);
    $kaynaklar[$alan] = curl_errno($c) === 0 ? 'HTTP ' . curl_getinfo($c, CURLINFO_RESPONSE_CODE) : 'cURL ' . curl_errno($c);
}
echo json_encode([
    'ok' => !$acik || ($temizlenen > 0 && $basarisiz === 0),
    'php' => PHP_VERSION,
    'temizlenen' => $temizlenen,
    'basarisiz' => $basarisiz,
    'kaynaklar' => $kaynaklar,
    'betik_silindi' => !file_exists(__FILE__),
]), "\n";
