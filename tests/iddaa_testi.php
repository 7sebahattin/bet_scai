<?php
declare(strict_types=1);

/** iddaa bülteni: okuma, Türkçe adla eşleştirme, okuma saatleri ve değer listesi. Boş test veritabanı ister; veriler uydurmadır. */
require __DIR__ . '/ortak.php';

use App\Basketball\NbaGame;
use App\Basketball\NbaImporter;
use App\Core\Migrator;
use App\Football\DataFiles;
use App\Football\DownloadError;
use App\Football\Downloader;
use App\Football\MatchData;
use App\Football\MatchImporter;
use App\Football\SyncService;
use App\Odds\IddaaBulletin;
use App\Odds\OddsBook;
use App\Odds\Value;
use App\Services\PredictionStore;
use App\Services\ValueService;

$wrap = static fn (array $data): string => json_encode(['isSuccess' => true, 'data' => $data, 'message' => ''], JSON_THROW_ON_ERROR);
$market = static fn (int $t, int $st, ?string $line, array $odds, int $status = 1): array => ['i' => 1, 't' => $t, 'st' => $st, 's' => $status, 'mbc' => 1]
    + ($line === null ? [] : ['sov' => $line]) + ['o' => array_map(static fn (string|int $n, float $v): array => ['no' => 1, 'n' => (string) $n, 'odd' => round($v + 0.05, 2), 'wodd' => $v], array_keys($odds), $odds)];
$event = static fn (int $league, string $home, string $away, int $start, array $markets): array => ['i' => 1, 'hn' => $home, 'an' => $away, 'ci' => $league, 'd' => $start, 'm' => $markets];
$soon = time() + 5 * 3600;
$competitions = $wrap([['i' => 45, 'n' => 'Almanya Bundesliga'], ['i' => 777, 'n' => 'İngiltere Premier Lig'], ['i' => 138, 'n' => 'ABD Amerika Basketbol Ligi'], ['i' => 1, 'n' => 'Nijerya Ligi']]);
$result = static fn (float $h, float $d, float $a): array => $market(1, 1, null, ['1' => $h, '0' => $d, '2' => $a]);
$football = $wrap(['events' => [
    $event(45, 'Bayern Münih', 'Köln', $soon, [$market(2, 101, '1.5', ['Alt' => 3.0, 'Üst' => 1.2]), $market(2, 101, '2.5', ['Alt' => 2.2, 'Üst' => 1.35]), $result(1.2, 4.5, 7.0), $market(2, 89, null, ['Var' => 1.5, 'Yok' => 1.9])]),
    $event(45, 'Dortmund', 'M\'gladbach', $soon, [$result(1.0, 4.5, 7.0), $market(2, 101, '2.5', ['Alt' => 2.2, 'Üst' => 1.35], 0)]),
    $event(45, 'Dortmund (K)', 'Başka', $soon + 5 * 3600, [$result(1.5, 3.0, 3.0)]),
    $event(777, 'Arsenal', 'Chelsea', $soon, [$result(1.8, 3.0, 3.1)]),
    $event(1, 'Arsenal', 'Chelsea', $soon, [$result(9, 9, 9)]),
]]);
$nba = $wrap(['events' => [$event(138, 'LA Lakers', 'Memphis', $soon, [$market(1, 2, null, ['1' => 1.46, '2' => 1.76]), $market(2, 113, '-3.5', ['1' => 1.73, '2' => 1.49]), $market(2, 114, '222.5', ['Alt' => 1.6, 'Üst' => 1.6]), $market(2, 116, '110.5', ['Alt' => 1.6, 'Üst' => 1.6])])]]);

// Okuma
$codes = IddaaBulletin::competitions($competitions);
check($codes === [45 => 'D1', 777 => 'E0', 138 => 'NBA'], 'ligler numaradan ya da addan tanınır');
$events = IddaaBulletin::events($football, $codes, true);
check(array_keys($events) === ['D1', 'E0'] && $events['D1'][0]['quotes'] === [
    ['bookmaker' => 'iddaa', 'market' => 'TOTAL', 'line' => 2.5, 'odds' => ['UNDER' => 2.2, 'OVER' => 1.35]],
    ['bookmaker' => 'iddaa', 'market' => '1X2', 'line' => 0.0, 'odds' => ['HOME' => 1.2, 'DRAW' => 4.5, 'AWAY' => 7.0]],
    ['bookmaker' => 'iddaa', 'market' => 'BTTS', 'line' => 0.0, 'odds' => ['YES' => 1.5, 'NO' => 1.9]]], 'standart oran: maç sonucu, 2,5 çizgisi ve karşılıklı gol');
check($events['D1'][1]['quotes'] === [], '1.00 oran ve kapalı oyun alınmaz');
check(array_map(static fn (array $q): array => [$q['market'], $q['line']], IddaaBulletin::events($nba, $codes, false)['NBA'][0]['quotes']) === [['HANDICAP', 0.0], ['HANDICAP', -3.5], ['TOTAL', 222.5]], 'NBA kazanan, handikap ve toplam');
foreach (['<html>', '{"isSuccess":false,"data":[]}', '{"isSuccess":true,"data":{"events":[{"x":1}]}}', '{"isSuccess":true,"data":{}}'] as $bad) {
    check(rejects(static fn () => IddaaBulletin::events($bad, $codes, true)), 'bozuk bülten reddedilir');
}

// Veritabanı
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$season = DataFiles::currentSeason();
$at = static fn (int $time): string => gmdate('Y-m-d H:i:s', $time);
$pair = static fn (string $h, string $a, int $time): MatchData => new MatchData(20, $h, $a, gmdate('Y-m-d', $time), $at($time), true, null, null);
(new MatchImporter($db))->import([$pair('FC Bayern München', '1. FC Köln', $soon), $pair('Borussia Dortmund', 'Borussia Mönchengladbach', $soon)], 'openfootball', 'D1', $season);
(new MatchImporter($db))->import([$pair('Arsenal FC', 'Chelsea FC', $soon)], 'openfootball', 'E0', $season);
(new NbaImporter($db))->import([new NbaGame(1, gmdate('Y-m-d', $soon), $at($soon), ['id' => 14, 'name' => 'Los Angeles Lakers', 'conference' => 'West'], ['id' => 15, 'name' => 'Memphis Grizzlies', 'conference' => 'West'], 'scheduled', false, null, null, null, null)], $season);
$fake = new class () extends Downloader {
    /** @var list<string> */
    public array $calls = [];
    /** @var array<string, string> */
    public array $answers = [];
    public int $refuse = 0;

    public function get(string $url, array $headers = [], ?callable $enough = null): string
    {
        $this->calls[] = $url;
        if ($this->refuse !== 0) {
            throw new DownloadError('Reddedildi.', 'HTTP_' . $this->refuse, $this->refuse);
        }
        return $this->answers[substr($url, strlen('https://sportsbookv2.iddaa.com'))];
    }
};
$fake->answers = [IddaaBulletin::COMPETITIONS => $competitions, IddaaBulletin::EVENTS['football'] => $football, IddaaBulletin::EVENTS['basketball'] => $nba];

// Zamanlama: maçlar taşınarak herhangi bir saatte denenebilir
$first = (new DateTimeImmutable('today 12:20', new DateTimeZone('Europe/Istanbul')))->getTimestamp();
$db->run('UPDATE matches SET kickoff_at = ?', [$at($first + 20 * 3600)]);
$records = static fn (): array => array_column($db->rows('SELECT * FROM data_files'), null, 'file_key');
$due = static fn (int $now): bool => IddaaBulletin::due($db, $records(), $now) !== [];
check($due($first - 60) && $due($first + 60), 'ilk okuma saat beklemez');
$save = static fn (string $column, int $time) => $db->run("REPLACE INTO data_files (file_key, data_source_id, $column) SELECT ?, id, ? FROM data_sources WHERE code = 'iddaa'", [IddaaBulletin::KEY, $at($time)]);
$save('imported_at', $first - 13 * 3600);
check(!$due($first - 60) && $due($first), 'gece okunduysa sonraki okuma 12.20 beklenir');
$reads = [];
for ($t = $first - 60; $t < $first + 19 * 3600; $t += 60) {
    if ($due($t)) {
        $reads[] = (new DateTimeImmutable("@$t"))->setTimezone(new DateTimeZone('Europe/Istanbul'))->format('H:i');
        $save('imported_at', $t);
    }
}
check($reads === IddaaBulletin::TIMES, 'her saatte bir kez okunur, gece okunmaz: ' . implode(' ', $reads));
check(IddaaBulletin::timesText() === '12.20, 15.20, 16.50, 18.20, 21.21 ve 22.22', 'saatlerin yazısı');
// Gece 02.00, 02.30 ve 05.00 maçları: her birinden yarım saat önce. 22.40 maçına 22.22 okuması yeter.
$games = array_map(intval(...), array_column($db->rows('SELECT id FROM matches ORDER BY id'), 'id'));
$basket = (int) $db->value("SELECT m.id FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id WHERE l.code = 'NBA'");
$rest = array_values(array_diff($games, [$basket]));
check(count($rest) === 3, 'üç futbol maçı');
$night = static fn (string $time): int => (new DateTimeImmutable('today', new DateTimeZone('Europe/Istanbul')))->modify('+1 day ' . $time)->getTimestamp();
$move = static fn (int $match, int $time) => $db->run('UPDATE matches SET kickoff_at = ? WHERE id = ?', [$at($time), $match]);
$move($rest[0], $night('22:40') - 86400);
$move($rest[1], $night('02:00'));
$move($rest[2], $night('02:30'));
$move($basket, $night('05:00'));
$late = $night('22:22') - 86400;
$save('imported_at', $late);
$reads = [];
for ($t = $late; $t < $night('12:00'); $t += 60) {
    $file = IddaaBulletin::due($db, $records(), $t);
    if ($file !== []) {
        $reads[(new DateTimeImmutable("@$t"))->setTimezone(new DateTimeZone('Europe/Istanbul'))->format('H:i')] = count($file[IddaaBulletin::KEY]['leagues']);
        $save('imported_at', $t);
    }
}
check(array_keys($reads) === ['01:30', '02:00', '04:30'] && $reads['04:30'] === 1, 'maçtan yarım saat önce okunur: ' . json_encode($reads));
$db->run('UPDATE matches SET kickoff_at = ?', [$at($first + 20 * 3600)]);
$save('imported_at', $first - 86400);
check($due($first + 60), 'ertesi gün yeniden okunur');
$save('failed_at', $first);
check(!$due($first + 1800) && $due($first + 2 * 3600), 'hatadan sonra bir saat beklenir');
$db->run("INSERT INTO api_request_logs (data_source_id, endpoint, params_hash, http_status, error_code, requested_at) SELECT id, 'x', REPEAT('0', 64), 403, 'HTTP_403', ? FROM data_sources WHERE code = 'iddaa'", [$at($first)]);
check(!$due($first + 4 * 3600), 'reddedilince gün boyu sorulmaz');
$db->run('DELETE FROM api_request_logs');
$db->run('DELETE FROM data_files');
$db->run("UPDATE data_sources SET is_active = 0 WHERE code = 'iddaa'");
check(!$due($first + 60), 'kapatılabilir');
$db->run("UPDATE data_sources SET is_active = 1 WHERE code = 'iddaa'");
$db->run('UPDATE matches SET kickoff_at = ?', [$at($first + 25 * 3600)]);
check(!$due($first + 60), 'yakında maç yoksa istek yok');
$db->run('UPDATE matches SET kickoff_at = ?', [$at($soon)]);

// Tam okuma
$sync = new SyncService($db, $fake, 0);
$process = new ReflectionMethod($sync, 'process');
$file = ['source' => 'iddaa', 'leagues' => ['E0', 'D1', 'NBA'], 'title' => 'iddaa oranları'];
[$ok, $message] = $process->invoke($sync, IddaaBulletin::KEY, $file);
check($ok && count($fake->calls) === 3 && (int) $db->value('SELECT COUNT(*) FROM api_request_logs') === 3, 'üç istek');
$id = static fn (string $home): int => (int) $db->value('SELECT m.id FROM matches m JOIN teams t ON t.id = m.home_team_id WHERE t.name LIKE ?', ["%$home%"]);
$count = static fn (string $home): int => (int) $db->value("SELECT COUNT(*) FROM odds_snapshots o JOIN bookmakers b ON b.id = o.bookmaker_id WHERE b.code = 'iddaa' AND o.match_id = ?", [$id($home)]);
check($count('Bayern') === 7 && $count('Arsenal') === 3 && $count('Lakers') === 6, 'oranlar doğru maçlara yazılır: ' . $message);
check($count('Dortmund') === 0 && str_contains($message, 'Eşleşmeyen: Dortmund (K) - Başka'), 'saati uymayan benzer ad eşleşmez');
check(!str_contains($message, 'bulunamayan'), 'bütün ligler bültende');

// Tek takımdan tanıma
$fake->answers[IddaaBulletin::EVENTS['football']] = $wrap(['events' => [$event(45, 'Dortmund', 'Gladbah', $soon, [$result(1.5, 3.4, 4.0)]), $event(45, 'Yabancı', 'Gladbah', $soon, [$result(1.5, 3.4, 4.0)])]]);
[, $message] = $process->invoke($sync, IddaaBulletin::KEY, ['leagues' => ['E0', 'D1']] + $file);
check($count('Dortmund') === 3 && str_contains($message, 'Tek takımdan tanınan: Dortmund - Gladbah') && str_contains($message, 'Eşleşmeyen: Yabancı - Gladbah'), 'aynı saatte tek takım yeter, hiçbiri tutmazsa alınmaz: ' . $message);
check(str_contains($message, 'Bültende bulunamayan lig: E0, NBA') || str_contains($message, 'Bültende bulunamayan lig: E0'), 'bültende olmayan lig bildirilir');
$fake->refuse = 403;
[$ok] = $process->invoke($sync, IddaaBulletin::KEY, $file);
check(!$ok && count($fake->calls) === 6, 'ret halinde tek istekte durulur');

// Değer listesi: elle girilen, iddaa, piyasa sırasıyla
$db->run("INSERT INTO users (username, password_hash, created_at) VALUES ('test', 'x', ?)", [utc_now()]);
$store = new PredictionStore($db);
$version = $store->version('football');
$session = $store->open((int) $db->value('SELECT id FROM users LIMIT 1'), (int) $version['sport_id'], gmdate('Y-m-d'), []);
$store->save($session, (int) $version['id'], $id('Arsenal'), [['1X2:HOME', 0.0, 0.5], ['1X2:DRAW', 0.0, 0.25], ['1X2:AWAY', 0.0, 0.25], ['TOTAL:OVER', 2.5, 0.5], ['TOTAL:UNDER', 2.5, 0.5]], 'medium', 0, '{}', '{}');
$book = new OddsBook($db);
$book->save($id('Arsenal'), 'AVG', '1X2', 0.0, ['HOME' => 2.1, 'DRAW' => 3.5, 'AWAY' => 3.7], 'odds_api');
$find = static fn (): array => (new ValueService($db))->find(['spor' => 'futbol', 'en_az' => null, 'en_cok' => null, 'olasilik' => 0, 'deger' => -100]);
$sites = static fn (): array => array_values(array_unique(array_column($find()['rows'], 'bookmaker')));
check($sites() === ['iddaa'] && $find()['rows'][0]['average'] !== null, 'değer iddaa oranından, piyasa oranı yanında');
check($find()['above'] === [] && $find()['compared'] === 3, 'iddaa piyasanın altındayken ayrı liste boş');
// iddaa 1.8 / 3.0 / 3.1 idi. Deplasman oranı 4.0 olursa piyasa oranını (3.7) geçer; değeri marjsız piyasa olasılığıyla hesaplanır
$book->save($id('Arsenal'), 'iddaa', '1X2', 0.0, ['HOME' => 1.8, 'DRAW' => 3.0, 'AWAY' => 4.0], 'iddaa');
$above = $find()['above'];
check(count($above) === 1 && $above[0]['side'] === 'AWAY' && $above[0]['average'] === 3.7 && abs($above[0]['market_ev'] - (4.0 * Value::market(['HOME' => 2.1, 'DRAW' => 3.5, 'AWAY' => 3.7])['fair']['AWAY'] - 1)) < 1e-9 && (new ValueService($db))->strong() === 1, 'piyasanın üstündeki oran ayrı listede');
$db->run("UPDATE odds_snapshots o JOIN bookmakers b ON b.id = o.bookmaker_id SET o.captured_at = ? WHERE b.code = 'AVG'", [$at(time() - 25 * 3600)]);
check($find()['above'] === [] && $find()['compared'] === 0, 'eski piyasa oranıyla karşılaştırılmaz');
$book->save($id('Arsenal'), $book->manualBookmaker('Sitem'), '1X2', 0.0, ['HOME' => 1.9], 'manual');
check($sites() === ['Sitem'], 'elle girilen oran önceliklidir');

wipe($db);
echo "Tüm iddaa testleri geçti.\n";
