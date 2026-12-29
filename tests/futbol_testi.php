<?php
declare(strict_types=1);

/** Futbol veri motoru: okuma, eşleştirme, tekrar çalıştırma ve indirme kuralları. Ağ kullanmaz. Örnek maçlar uydurmadır. */
require __DIR__ . '/ortak.php';

use App\Core\Migrator;
use App\Football\DataFiles;
use App\Football\Downloader;
use App\Football\DownloadError;
use App\Football\FormatError;
use App\Football\MatchImporter;
use App\Football\SourceReader;
use App\Football\SyncService;
use App\Services\Automation;
use App\Services\FootballService;

wipe($db);
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$year = DataFiles::currentSeason();
$season = $year . '-' . ($year + 1);
$count = static fn (string $table): int => (int) $db->value("SELECT COUNT(*) FROM $table");
$of = static fn (int $round, string $date, ?string $time, string $home, string $away, mixed $score = null): array =>
    array_filter(['round' => "Matchday $round", 'date' => $date, 'time' => $time, 'team1' => $home, 'team2' => $away, 'score' => $score], static fn (mixed $v): bool => $v !== null);
$ts = static fn (int $round, string $time, string $home, string $away, ?string $h, ?string $a, string $status = 'FT', string $postponed = 'no'): array =>
    ['idLeague' => '4335', 'strSeason' => $season, 'intRound' => (string) $round, 'strTimestamp' => $time, 'strHomeTeam' => $home, 'strAwayTeam' => $away,
        'intHomeScore' => $h, 'intAwayScore' => $a, 'strStatus' => $status, 'strPostponed' => $postponed];
$program = static fn (array $matches): string => (string) json_encode(['name' => 'x', 'matches' => $matches]);
$events = static fn (array $list): string => (string) json_encode(['events' => $list]);
$import = static fn (string $source, string $json): string => (new MatchImporter($db))->import(
    $source === 'openfootball' ? SourceReader::openfootball($json, 'SP1') : SourceReader::theSportsDb($json, 'SP1', $year), $source, 'SP1', $year);
$match = static fn (string $home, string $away): array => (array) $db->row('SELECT m.* FROM matches m JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id WHERE h.name = ? AND a.name = ?', [$home, $away]);

// Sezon dosyası
$y = $year;
$z = $year + 1;
$first = $program([
    $of(1, "$y-08-15", '21:00', 'Real Madrid CF', 'Sevilla FC', ['ht' => [1, 0], 'ft' => [2, 1]]),
    $of(1, "$y-08-16", '21:00', 'Club Atlético de Madrid', 'FC Barcelona', [0, 0]),
    $of(2, "$y-12-20", '21:00', 'Sevilla FC', 'FC Barcelona', []),
    $of(3, "$z-04-10", null, 'FC Barcelona', 'Real Madrid CF'),
    ['round' => 'Matchday 3', 'date' => 'bozuk', 'team1' => 'a', 'team2' => 'b'],
]);
check(str_contains($import('openfootball', $first), '4 maç okundu: 4 yeni kayıt, 0 güncelleme, 2 yeni sonuç'), 'sezon dosyası okunur, bozuk satır atlanır');
$m = $match('Atlético Madrid', 'Barcelona');
check($m['status'] === 'finished' && (int) $m['home_score'] === 0 && (int) $m['round'] === 1, 'golsüz beraberlik biten maç sayılır');
check($match('Real Madrid', 'Sevilla')['kickoff_at'] === "$y-08-15 19:00:00" && $match('Sevilla', 'Barcelona')['kickoff_at'] === "$y-12-20 20:00:00", 'yaz ve kış saati UTC olur');
check($match('Sevilla', 'Barcelona')['status'] === 'scheduled' && (int) $match('Barcelona', 'Real Madrid')['date_confirmed'] === 0, 'skorsuz maç oynanmamış sayılır');
check(str_contains($import('openfootball', $first), '0 yeni kayıt, 0 güncelleme, 0 yeni sonuç') && $count('matches') === 4, 'tekrar çalıştırma değişiklik yapmaz');

// Haftalık sonuçlar
$message = $import('thesportsdb', $events([
    $ts(2, "$y-12-21T20:00:00", 'Sevilla', 'Barcelona', '1', '3'),
    $ts(1, "$y-08-15T19:00:00", 'Real Madrid', 'Sevilla', '9', '9'),
    $ts(3, "$z-04-11T18:30:00", 'Barcelona', 'Real Madrid', null, null, 'NS'),
    $ts(3, "$z-04-11T18:30:00", 'Bilinmeyen', 'Real Madrid', null, null, 'NS'),
    ['idLeague' => '1'] + $ts(3, "$z-04-11T18:30:00", 'Sevilla', 'Real Madrid', '1', '1'),
]));
check(str_contains($message, '4 maç okundu: 0 yeni kayıt, 2 güncelleme, 1 yeni sonuç. 1 maç, takım adı'), 'haftalık sonuçlar: ' . $message);
$m = $match('Sevilla', 'Barcelona');
check($m['match_date'] === "$y-12-21" && (int) $m['away_score'] === 3 && $count('matches') === 4, 'tarihi değişen maç kopyalanmaz');
check((int) $match('Real Madrid', 'Sevilla')['home_score'] === 2, 'kayıtlı sonucu başka kaynak değiştirmez');
check((int) $match('Barcelona', 'Real Madrid')['date_confirmed'] === 1, 'kesin tarih');
$import('openfootball', $first);
check($match('Barcelona', 'Real Madrid')['match_date'] === "$z-04-11" && $match('Sevilla', 'Barcelona')['status'] === 'finished', 'yaklaşık program, kesin tarihi ve sonucu bozmaz');
$import('thesportsdb', $events([$ts(3, "$z-04-11T18:30:00", 'Barcelona', 'Real Madrid', '1', '0', '2H')]));
check($match('Barcelona', 'Real Madrid')['home_score'] === null, 'süren maçın skoru sonuç sayılmaz');
check($db->value('SELECT external_name FROM unmatched_teams') === 'Bilinmeyen', 'tanınmayan takım bildirilir');
foreach (['bozuk', '{}', '{"events":null}'] as $bad) {
    try {
        SourceReader::theSportsDb($bad, 'SP1', $year);
        check(false, 'bozuk yanıt reddedilir');
    } catch (FormatError) {
    }
}

// Ad listesi iki kaynakta da tekil
foreach (require APP_ROOT . '/app/Data/football_teams.php' as $league => $names) {
    $other = array_merge(...array_column($names, 1));
    check(isset(DataFiles::LEAGUES[$league]) && count($other) === count(array_unique($other)) && count(array_unique(array_column($names, 0))) === count($names), "takım adları tekil: $league");
    check(count(array_filter(array_column($names, 1))) >= ($league === 'D1' || $league === 'F1' ? 18 : 20), "bu sezonun takımları tam: $league");
}

// Hesaplar
$football = new FootballService($db);
$seasonId = (int) $football->seasons('SP1')[0]['id'];
$table = $football->standings($seasonId);
check([$table[0]['name'], (int) $table[0]['points'], (int) $table[0]['difference']] === ['Barcelona', 4, 2], 'puan durumu');
$stats = $football->teamStats((int) $table[0]['id'], $seasonId);
check([$stats['all']['played'], $stats['all']['scored'], $stats['all']['conceded'], $stats['all']['over'], $stats['home']['played'], $stats['home']['scored']] === [2, 1.5, 0.5, 0.5, 0, null], 'takım özeti');
check($football->teamStats((int) $table[0]['id'], $seasonId, "$y-12-21")['all']['played'] === 1, 'maç öncesi özet o günü ve sonrasını içermez');

// İndirme kuralları
wipe($db);
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$db->run("UPDATE data_sources SET is_active = 0 WHERE code = 'iddaa'"); // Kendi testi var
$fake = new class () extends Downloader {
    /** @var list<string> */
    public array $urls = [];
    /** @var callable(string): string */
    public $answer;

    public function get(string $url, array $headers = [], ?callable $enough = null): string
    {
        $this->urls[] = $url;
        return ($this->answer)($url);
    }
};
$sync = new SyncService($db, $fake, 0);
check(count($sync->due()) === 20, 'ilk güncellemede 5 lig x 4 sezon');
$today = local_time(utc_now(), 'Y-m-d');
$fake->answer = static fn (string $url): string => str_contains($url, 'thesportsdb')
    ? $events([$ts(7, "{$today}T01:00:00", 'Sevilla', 'Barcelona', '1', '3')])
    : $program([$of(7, $today, null, 'Sevilla FC', 'FC Barcelona', str_contains($url, "$year-" . substr((string) ($year + 1), 2) . "/es") ? null : [1, 1])]);
$steps = 0;
while (!($result = $sync->next())['done']) {
    check($result['ok'] && ++$steps < 30, 'adım başarılı: ' . $result['title'] . ' ' . $result['message']);
}
check($steps === 21 && $result['ok'] && str_ends_with($fake->urls[5], "/eventsround.php?id=4335&r=7&s=$season"), 'program iner inmez açık hafta alınır');
check($sync->next()['done'] && count($fake->urls) === 21, 'güncelken istek gitmez');
check((int) $db->value('SELECT SUM(request_count) FROM api_usage_daily') === 21 && $count('api_request_logs') === 21, 'istek sayacı');

$db->run('DELETE FROM api_request_logs');
$db->run("DELETE FROM data_files WHERE file_key LIKE 'sezon-%'");
$fake->urls = [];
$fake->answer = static fn (string $url): string => throw new DownloadError('Kaynak isteği kabul etmedi (HTTP 403).', 'HTTP_403', 403);
$result = $sync->next();
check(!$result['ok'] && !$result['done'] && $result['left'] === 0 && $sync->next()['done'] && count($fake->urls) === 1, 'reddeden kaynağa hemen yeniden istek gitmez');
check(count($sync->failures()) === 1, 'hata listelenir');
$db->run('DELETE FROM api_request_logs');
$fake->answer = static fn (string $url): string => throw new DownloadError('Kaynağa bağlanılamadı.', 'CURL_7');
while (!$sync->next()['done']) {
}
check(count($fake->urls) === 4, 'yanıt vermeyen kaynak üç denemeden sonra bırakılır');

// İstek sınırı: dosya sırada kalır, bekleme bitmeden istek gitmez, dört denemeden sonra durulur
$db->run('DELETE FROM api_request_logs');
$db->run('UPDATE data_files SET failed_at = NULL');
$fake->urls = [];
$fake->answer = static fn (string $url): string => throw new DownloadError('Sınır doldu.', 'HTTP_429', 429);
$before = count($sync->due());
$result = $sync->next();
check($result['ok'] && !$result['done'] && $result['wait'] > 60 && $result['left'] === $before && $sync->failures() === [], 'sınır dolunca beklenir');
check($sync->next()['wait'] > 55 && count($fake->urls) === 1, 'beklerken istek gitmez');
for ($i = 0; $i < 3; $i++) {
    $db->run('UPDATE api_request_logs SET requested_at = ?', [gmdate('Y-m-d H:i:s', time() - 70)]);
    $result = $sync->next();
}
check(!$result['ok'] && $result['wait'] === 0 && $sync->next()['done'] && count($fake->urls) === 4 && count($sync->failures()) === 1, 'dördüncü kez dolunca durulur');
$db->run('UPDATE data_files SET failed_at = NULL');
$db->run('UPDATE api_request_logs SET requested_at = ?', [gmdate('Y-m-d H:i:s', time() - 70)]);
$db->run("INSERT INTO api_request_logs (data_source_id, endpoint, params_hash, http_status, requested_at) SELECT data_source_id, '/x', params_hash, 200, requested_at FROM api_request_logs LIMIT 1");
$result = $sync->next();
check($result['ok'] && $result['wait'] > 60, 'arada veri alındıysa sayaç sıfırlanır, indirme sürer');

// Zamanlayıcı turu
$db->run('DELETE FROM api_request_logs');
$db->run('DELETE FROM data_files');
$fake->answer = static fn (string $url): string => str_contains($url, 'thesportsdb') ? $events([$ts(7, "{$today}T01:00:00", 'Sevilla', 'Barcelona', '1', '3')]) : $program([$of(7, $today, null, 'Sevilla FC', 'FC Barcelona', [1, 1])]);
check(Automation::lastRun($db) === null, 'zamanlayıcı henüz çalışmadı');
$db->run("INSERT INTO api_request_logs (data_source_id, endpoint, params_hash, http_status, requested_at) SELECT id, '/eski', REPEAT('0', 64), 200, ? FROM data_sources WHERE code = 'openfootball'", [gmdate('Y-m-d H:i:s', time() - 91 * 86400)]);
$result = Automation::run($db, $sync, 30);
check($result['done'] === 20 && $result['failed'] === 0 && $result['left'] === 0 && Automation::lastRun($db) !== null && $db->value("SELECT COUNT(*) FROM api_request_logs WHERE endpoint = '/eski'") == 0, 'zamanlayıcı bütün sırayı bitirir');
$db->run("DELETE FROM data_files WHERE file_key LIKE 'sezon-%'");
$fake->answer = static fn (string $url): string => throw new DownloadError('Sınır doldu.', 'HTTP_429', 429);
$start = time();
check(Automation::run($db, $sync, 5)['left'] === 20 && time() - $start < 4, 'bekleme tura sığmazsa sonraki tura bırakılır');
wipe($db);
echo "Tüm futbol testleri geçti.\n";
