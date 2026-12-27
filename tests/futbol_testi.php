<?php
declare(strict_types=1);

/** Futbol veri motoru: dosya okuma, eşleştirme, tekrar çalıştırma ve indirme kuralları. Ağ kullanmaz. Örnek maçlar uydurmadır. */
require __DIR__ . '/ortak.php';

use App\Core\Migrator;
use App\Football\DataFiles;
use App\Football\Downloader;
use App\Football\DownloadError;
use App\Football\ResultsImporter;
use App\Football\ScheduleImporter;
use App\Football\SyncService;
use App\Services\FootballService;

wipe($db);
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$csv = (string) file_get_contents(__DIR__ . '/ornek/sonuclar.csv');
$count = static fn (string $table): int => (int) $db->value("SELECT COUNT(*) FROM $table");

// Sonuç dosyası
check(str_contains((new ResultsImporter($db))->import("\xEF\xBB\xBF" . $csv), '3 yeni, 0 güncellendi, 1 hatalı'), 'sonuçlar okunur, bozuk satır atlanır');
check($count('matches') === 3 && $count('teams') === 3, 'başka lig alınmaz');
$first = $db->row('SELECT m.*, h.name AS home, a.name AS away FROM matches m JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id ORDER BY m.id LIMIT 1');
check($first['away'] === 'Göztepe' && $first['kickoff_at'] === '2026-08-15 18:30:00', 'takım adı ve yaz saati');
check($db->value("SELECT MAX(kickoff_at) FROM matches WHERE status = 'finished'") === '2026-12-19 17:00:00', 'kış saati');
check((int) $db->value("SELECT COUNT(*) FROM match_statistics WHERE match_id = ?", [$first['id']]) === 16, 'istatistikler');
check((int) $db->value('SELECT COUNT(*) FROM odds_snapshots WHERE match_id = ?', [$first['id']]) === 20, 'oranlar');
check($db->value('SELECT MIN(captured_at) FROM odds_snapshots WHERE match_id = ?', [$first['id']]) === '2026-08-14 14:00:00', 'ilk oranın yaklaşık anı maçtan önceki cumadır');
check((int) $db->value('SELECT COUNT(*) FROM odds_snapshots o JOIN matches m ON m.id = o.match_id WHERE o.captured_at > m.kickoff_at') === 0, 'maçtan sonraya ait oran yok');
check((int) $db->value('SELECT COUNT(*) FROM odds_snapshots WHERE match_id = ?', [(int) $first['id'] + 1]) === 18, 'eksik market kaydedilmez');

$before = [$count('matches'), $count('match_statistics'), $count('odds_snapshots')];
check(str_contains((new ResultsImporter($db))->import($csv), '0 yeni, 0 güncellendi'), 'aynı dosya değişiklik yapmaz');
(new ResultsImporter($db))->import(str_replace('Galatasaray,Goztep,2,1,H', 'Galatasaray,Goztep,3,1,H', $csv));
check((int) $db->value('SELECT home_score FROM matches WHERE id = ?', [$first['id']]) === 3, 'düzeltilen skor güncellenir');
check($before === [$count('matches'), $count('match_statistics'), $count('odds_snapshots')], 'tekrar çalıştırma kopya oluşturmaz');
check(rejects(static fn () => (new ResultsImporter($db))->import("a,b\n1,2")), 'yanlış biçim reddedilir');

// Sezon programı (metin): skor alınmaz, kesin kaydın üzerine yazılmaz, tanınmayan takım listelenir
$text = <<<'TXT'
= Turkey | Süper Lig 2026/27

▪ Regular Season - 1
Sat Aug 15 2026
  21:30   Galatasaray  9-9 (0-0)  Göztepe
                  (Biri 53', 90';
                   Diğeri 59')
▪ Regular Season - 30
Sun Apr 11
  19:00   Göztepe   v   Galatasaray
          Galatasaray   v   Fenerbahçe
          Yeni Takım   v   Galatasaray
TXT;
check(str_contains((new ScheduleImporter($db))->import($text, 'T1', 2026), '4 maç okundu: 2 yeni, 0 güncellendi, 1 maç'), 'program okunur');
check((int) $db->value('SELECT home_score FROM matches WHERE id = ?', [$first['id']]) === 3, 'programdaki skor kullanılmaz');
$planned = $db->rows("SELECT kickoff_at, date_confirmed FROM matches WHERE status = 'scheduled'");
check(count($planned) === 2 && $planned[1]['kickoff_at'] === '2027-04-11 16:00:00' && (int) $planned[1]['date_confirmed'] === 0, 'program tarihi ve saati');
check($db->value('SELECT external_name FROM unmatched_teams') === 'Yeni Takım', 'tanınmayan takım bildirilir');
$json = json_encode(['name' => 'x', 'matches' => [['date' => '2027-01-09', 'time' => '15:30', 'team1' => 'FC Bayern München', 'team2' => 'VfB Stuttgart', 'score' => [0, 0]]]]);
(new ScheduleImporter($db))->import((string) $json, 'D1', 2026);
check($db->value("SELECT kickoff_at FROM matches m JOIN teams t ON t.id = m.home_team_id WHERE t.name = 'Bayern Münih'") === '2027-01-09 14:30:00', 'JSON programı');

// Program maçı kesin tarihle gelince aynı kayıt güncellenir
$head = strtok($csv, "\n");
$n = $count('matches');
(new ResultsImporter($db))->import($head . "\nT1,10/04/2027,18:00,Goztep,Galatasaray" . str_repeat(',', substr_count($head, ',') - 4));
check($count('matches') === $n && $db->value("SELECT match_date FROM matches WHERE kickoff_at = '2027-04-10 17:00:00' AND date_confirmed = 1") === '2027-04-10', 'ertelenen maç kopyalanmaz');

// Hesaplar
$football = new FootballService($db);
$season = (int) $football->seasons('T1')[0]['id'];
$table = $football->standings($season);
check([$table[0]['name'], (int) $table[0]['points'], (int) $table[0]['difference']] === ['Galatasaray', 6, 4], 'puan durumu');
$stats = $football->teamAverages((int) $table[0]['id'], $season);
check($stats['played'] === ['all' => 2, 'home' => 1, 'away' => 1] && $stats['averages']['GOALS']['all'] === [3.0, 1.0] && $stats['averages']['SHOTS']['all'] === [11.0, 6.5], 'takım ortalamaları');

// İndirme kuralları
$fake = new class () extends Downloader {
    public int $calls = 0;
    public string $body = '';
    public ?DownloadError $error = null;

    public function get(string $url): string
    {
        $this->calls++;
        return $this->error === null ? $this->body : throw $this->error;
    }
};
$cache = APP_ROOT . '/storage/cache/yaklasan.dat';
@unlink($cache);
$sync = new SyncService($db, $fake);
check(count($sync->files()) === count(DataFiles::LEAGUES) * (DataFiles::SEASON_COUNT + 1) + 1, 'dosya listesi');
$fake->error = new DownloadError('Kaynak isteği kabul etmedi (HTTP 403).', 'HTTP_403', 403, true);
check($sync->sync('yaklasan') === ['ok' => false, 'message' => 'Kaynak isteği kabul etmedi (HTTP 403).', 'stop' => true], 'ret yanıtı güncellemeyi durdurur');
check(!$sync->sync('yaklasan')['ok'] && $fake->calls === 1, 'hatadan hemen sonra yeniden istek gitmez');
$fake->error = null;
$fake->body = 'bozuk';
$db->run('UPDATE data_files SET failed_at = NULL, imported_at = NULL');
check(!$sync->sync('yaklasan')['ok'] && $fake->calls === 2, 'bozuk dosya işlenmez');
file_put_contents($cache, $csv);
$db->run('UPDATE data_files SET failed_at = NULL');
check($sync->sync('yaklasan')['ok'] && $fake->calls === 2, 'bugün inen dosya ikinci kez indirilmez');
check($sync->sync('yaklasan')['message'] === 'Zaten güncel.' && $fake->calls === 2, 'günde bir kez');
check((int) $db->value('SELECT SUM(request_count) FROM api_usage_daily') === 2 && $count('api_request_logs') === 3, 'istek sayacı');
check($sync->sync('../../etc/passwd')['message'] === 'Böyle bir dosya yok.', 'liste dışı dosya istenemez');
unlink($cache);
check(!isset(array_filter($sync->files(), static fn (array $f): bool => !$f['due'])['sonuc-T1-2627']), 'yüklemeden önce bekliyor');
$sync->importUpload($csv);
check(!$sync->files()['sonuc-T1-2627']['due'] && $sync->files()['sonuc-E0-2627']['due'], 'elle yüklenen dosya güncel sayılır');
$labels = array_map(static fn (array $f): string => $f['path'], DataFiles::all(2027));
check($labels['sonuc-E0-2728'] === '/mmz4281/2728/E0.csv' && $labels['program-T1'] === '/europe/master/turkey/2027-28_tr1.txt', 'yeni sezon adresleri');
wipe($db);
echo "Tüm futbol testleri geçti.\n";
