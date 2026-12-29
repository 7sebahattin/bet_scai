<?php
declare(strict_types=1);

/** OddsPapi bağlantısı, geçmiş oran arşivi ve Oran Laboratuvarı. Boş test veritabanı ister; bütün veriler uydurmadır. */
require __DIR__ . '/ortak.php';

use App\Core\ApiKeys;
use App\Core\Migrator;
use App\Football\DataFiles;
use App\Football\DownloadError;
use App\Football\Downloader;
use App\Football\MatchData;
use App\Football\MatchImporter;
use App\Football\SyncService;
use App\Odds\OddsBook;
use App\Odds\OddsPapi;
use App\Odds\OddsPapiReader;
use App\Services\ArchiveModel;
use App\Services\LabService;

const KEY = 'gizli-anahtar-1234-5678';
$near = static fn (?float $a, float $b, float $e = 1e-6): bool => $a !== null && abs($a - $b) < $e;
$at = static fn (int $time): string => gmdate('Y-m-d H:i:s', $time);
$iso = static fn (int $time): string => gmdate('Y-m-d\TH:i:s', $time) . '.000Z';

// Hesap ve market listesi
$account = static fn (int $used, array $books = ['pinnacle+30', '1xbet', 'bet365', 'tipico', 'unibet']): string => json_encode(['api_key' => KEY, 'current_subscription_id' => 'b', 'subscriptions' => [
    ['subscription_id' => 'a', 'is_active' => false, 'request_limit' => 9, 'request_count' => 9, 'bookmakers' => []],
    ['subscription_id' => 'b', 'is_active' => true, 'request_limit' => 250, 'request_count' => $used, 'bookmakers' => array_fill_keys($books, ['has_live_odds' => false])]]]);
check(OddsPapiReader::account($account(12))['limit'] === 250 && OddsPapiReader::account($account(12))['used'] === 12, 'etkin plan okunur');
check(rejects(static fn () => OddsPapiReader::account('{"subscriptions":[]}')) && rejects(static fn () => OddsPapiReader::account('<html>')), 'bozuk hesap yanıtı reddedilir');
$market = static fn (int $id, int $sport, string $name, float $line, array $outcomes, string $period = 'fulltime'): array => ['marketId' => $id, 'marketLength' => count($outcomes), 'marketName' => $name, 'playerProp' => false, 'sportId' => $sport, 'handicap' => $line, 'period' => $period, 'marketType' => 'totals',
    'outcomes' => array_map(static fn (string $n, int $o): array => ['outcomeId' => $o, 'outcomeName' => $n], array_keys($outcomes), $outcomes)];
$markets = json_encode([$market(101, 10, 'Full Time Result', 0, ['1' => 101, 'X' => 102, '2' => 103]) , $market(106, 10, 'Over Under Full Time', 0.5, ['Over' => 106, 'Under' => 107]), $market(555, 11, 'Over Under Full Time', 2.5, ['Over' => 555, 'Under' => 556]),
    $market(600, 10, 'Over Under First Half', 2.5, ['Over' => 600, 'Under' => 601], 'p1'), $market(700, 10, 'Over Under Full Time', 2.5, ['Under' => 701, 'Over' => 700]), $market(800, 10, 'Over Under Full Time', 3.5, ['Over' => 800, 'Under' => 801])], JSON_PRESERVE_ZERO_FRACTION);
check(OddsPapiReader::total($markets) === [700, 701], '2.5 çizgisi ada, spora ve devreye göre bulunur');
check(OddsPapiReader::total(substr($markets, 0, strpos($markets, '"marketId":800') + 20)) === [700, 701] && OddsPapiReader::total(substr($markets, 0, 400)) === null, 'yarım listede de aranır');

// Oran geçmişi: açılış, 24 saat önce, kapanış
$start = strtotime('2026-11-01T15:00:00Z');
$row = static fn (int $before, float $price, bool $active = true): array => ['createdAt' => gmdate('Y-m-d\TH:i:s', $start - $before) . '.5+00:00', 'price' => $price, 'limit' => 100, 'active' => $active, 'exchangeMeta' => null];
$book = static fn (array $outcomes): array => ['markets' => array_map(static fn (array $m): array => ['outcomes' => array_map(static fn (array $rows): array => ['players' => ['0' => $rows]], $m)], $outcomes)];
$both = ['BTTS' => ['market' => 'BTTS', 'line' => 0.0, 'outcomes' => ['YES' => 104, 'NO' => 105]]];
$read = static fn (array $yes, array $no): ?array => OddsPapiReader::history(json_encode(['fixtureId' => 'x', 'bookmakers' => ['pinnacle+30' => $book([104 => [104 => $yes, 105 => $no]])]]), $both, $start)['pinnacle+30'][0] ?? null;
$h = $read([$row(-600, 3.0), $row(60, 1.85), $row(3600, 1.8), $row(100_000, 1.9), $row(500_000, 1.95)], [$row(60, 2.05), $row(90_000, 2.0), $row(400_000, 1.93)]);
check($h['first'] === ['YES' => 1.95, 'NO' => 1.93] && $h['first_at'] === $start - 400_000, 'açılış: bütün seçenekler açıldığında');
check($h['day'] === ['YES' => 1.9, 'NO' => 2.0] && $h['closing'] === ['YES' => 1.85, 'NO' => 2.05], '24 saat önce ve kapanış; maç başladıktan sonraki oran sayılmaz');
$h = $read([$row(400_000, 1.9), $row(90_000, 1.9, false), $row(80_000, 1.88), $row(120, 1.88, false)], [$row(400_000, 2.0)]);
check($h['day'] === null && $h['closing'] === ['YES' => 1.88, 'NO' => 2.0], 'o an kapalı market alınmaz, maça dakikalar kala kapanan kapanış sayılır');
$h = $read([$row(400_000, 1.9), $row(7200, 1.9, false)], [$row(400_000, 2.0)]);
check($h['closing'] === null && $h['day'] !== null, 'saatler önce kapanan marketin kapanış oranı yoktur');
check($read([$row(400_000, 1.9)], []) === null && $read([$row(400_000, 1.2)], [$row(400_000, 1.2)]) === null, 'eksik ya da bozuk market atlanır');
check(OddsPapiReader::history('{"fixtureId":"x","bookmakers":{}}', $both, $start) === [] && rejects(static fn () => OddsPapiReader::history('{"error":{}}', $both, $start)), 'boş geçmiş ve bozuk yanıt');

// Zamanlama
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
ApiKeys::$directory = sys_get_temp_dir() . '/bet-anahtar-' . bin2hex(random_bytes(4));
mkdir(ApiKeys::$directory);
$season = DataFiles::currentSeason();
$soon = time() + 5 * 3600;
$past = intdiv(time(), 3600) * 3600 - 3 * 86400;
$pair = static fn (int $round, string $h, string $a, int $time, ?int $hs = null, ?int $as = null): MatchData => new MatchData($round, $h, $a, gmdate('Y-m-d', $time), $at($time), true, $hs, $as);
(new MatchImporter($db))->import([$pair(19, 'Wolverhampton Wanderers FC', 'Everton FC', $past, 2, 1), $pair(18, 'Leeds United FC', 'Chelsea FC', $past - 7 * 86400, 0, 0), $pair(20, 'Brighton & Hove Albion FC', 'Tottenham Hotspur FC', $soon)], 'openfootball', 'E0', $season);
$id = static fn (string $home): int => (int) $db->value('SELECT m.id FROM matches m JOIN teams t ON t.id = m.home_team_id WHERE t.name LIKE ?', ["%$home%"]);

$fake = new class () extends Downloader {
    /** @var list<string> */
    public array $calls = [];
    /** @var callable(string): (string|int) */
    public $answer;

    public function get(string $url, array $headers = [], ?callable $enough = null): string
    {
        $this->calls[] = $url;
        $answer = ($this->answer)($url);
        return is_int($answer) ? throw new DownloadError('Reddedildi.', 'HTTP_' . $answer, $answer) : $answer;
    }
};
$sync = new SyncService($db, $fake, 0);
$due = static fn (): array => array_filter($sync->due(), static fn (array $f): bool => $f['source'] === OddsPapi::SOURCE);
check($due() === [] && $sync->archive(time() + 9) === 0, 'anahtarsız istek yok');
$fake->answer = static fn (): int => 401;
check($sync->checkKey(OddsPapi::SOURCE, KEY) !== null, 'yanlış anahtar kabul edilmez');
$db->run('DELETE FROM api_request_logs');
$fake->answer = static fn (): string => $account(240);
check($sync->checkKey(OddsPapi::SOURCE, KEY) === null && OddsPapi::remaining($db) === 10, 'doğru anahtar ve kalan hak');
ApiKeys::set(OddsPapi::SOURCE, KEY);
check(count($due()) === 5 + 1, 'kalan hak azsa istekler sınırlanır, son 5 istek saklanır: ' . implode(' ', array_keys($due())));
$fake->answer = static fn (): string => $account(12);
$sync->checkKey(OddsPapi::SOURCE, KEY);
check(array_keys($due()) === ['papi-hesap', 'papi-marketler', 'papi-mac-E0', 'papi-mac-SP1', 'papi-mac-I1', 'papi-mac-D1', 'papi-mac-F1', 'papi-mac-NBA'], 'ilk kurulumun sırası: ' . implode(' ', array_keys($due())));
check(str_contains($due()['papi-mac-E0']['path'], 'tournamentId=17&from=2026-01-13'), 'ilk maç listesi arşivin başından');

$fixture = static fn (string $id, array $home, array $away, int $start, int $status): array => ['fixtureId' => $id, 'startTime' => $iso($start), 'statusId' => $status, 'participant1Name' => $home[0], 'participant1ShortName' => $home[1], 'participant2Name' => $away[0], 'participant2ShortName' => $away[1]];
$fixtures = json_encode([
    $fixture('id1', ['Wolverhampton Wanderers', 'Wolves'], ['Everton FC', 'Everton'], $past, 2), $fixture('id2', ['Leeds United', 'Leeds'], ['Bilinmeyen FC', 'Bilinmeyen'], $past - 7 * 86400, 2),
    $fixture('id3', ['Brighton & Hove Albion', 'Brighton'], ['Tottenham Hotspur', 'Spurs'], $soon, 0), $fixture('id4', ['Yok A', 'A'], ['Yok B', 'B'], $soon, 0), $fixture('id5', ['Everton FC', 'Everton'], ['Leeds United', 'Leeds'], $soon, 3),
]);
$price = static fn (float $p, bool $active = true): array => ['players' => ['0' => ['active' => $active, 'price' => $p, 'mainLine' => true]]];
$live = json_encode([['fixtureId' => 'id3', 'startTime' => $iso($soon), 'statusId' => 0, 'bookmakerOdds' => ['pinnacle+30' => ['bookmakerIsActive' => true, 'suspended' => false, 'markets' => [
    '101' => ['marketActive' => true, 'outcomes' => ['101' => $price(2.0), '102' => $price(3.6), '103' => $price(3.9)]], '104' => ['marketActive' => true, 'outcomes' => ['104' => $price(1.8), '105' => $price(2.1)]],
    '700' => ['marketActive' => true, 'outcomes' => ['700' => $price(1.9, false), '701' => $price(1.95)]]]]]], ['fixtureId' => 'id9', 'startTime' => $iso($soon), 'statusId' => 0]]);
$fake->answer = static fn (string $url): string => match (true) {
    str_contains($url, '/account') => $account(12), str_contains($url, '/markets') => $markets, str_contains($url, 'tournamentId=17&') => $fixtures, str_contains($url, '/fixtures') => '[]', str_contains($url, '/odds-by-tournaments') => $live,
};
foreach (array_diff_key($sync->due(), $due()) as $key => $f) { // Öteki kaynakların dosyaları alınmış sayılsın.
    $db->run('INSERT INTO data_files (file_key, data_source_id, imported_at) SELECT ?, id, ? FROM data_sources WHERE code = ?', [$key, utc_now(), $f['source']]);
}
$fake->calls = [];
for ($i = 0; !$sync->next()['done']; $i++) {
    check($i < 20, 'indirme biter');
}
check($sync->failures() === [] && count($fake->calls) === 9 && $due() === [], 'hesap, marketler, altı liste ve oranlar bir kez istenir: ' . count($fake->calls) . json_encode($sync->failures()));
check(str_contains(end($fake->calls), 'bookmaker=pinnacle%2B30&apiKey=' . KEY), 'izin verilen Pinnacle kodu');
check(OddsPapi::remaining($db) === 250 - 12 - 8, 'hesap isteği haktan düşmez, ötekiler düşer');
check(array_column($db->rows('SELECT external_id, match_id FROM odds_archive ORDER BY external_id'), 'match_id', 'external_id') == ['id1' => $id('Wolves') ?: $id('Wolverhampton'), 'id2' => $id('Leeds'), 'id3' => $id('Brighton')], 'maçlar bağlanır; tanınmayan ve iptal edilen bağlanmaz');
$groups = (new OddsBook($db))->read([$id('Brighton') => null])[$id('Brighton')];
check(array_column($groups, 'market') === ['1X2', 'BTTS'] && $groups[1]['code'] === 'pinnacle' && $near($groups[1]['options']['YES']['odds'], 1.8) && $near($groups[1]['options']['YES']['market'], $groups[1]['options']['YES']['fair']), 'Pinnacle maç sonucu ve KG oranı; kapalı seçeneği olan market alınmaz');

// Arşiv
$history = static function (string $url) use ($past): string {
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $rows = static fn (float $p): array => ['players' => ['0' => [['createdAt' => gmdate('Y-m-d\TH:i:sP', $past - 10 * 86400), 'price' => $p, 'active' => true]]]];
    $books = array_fill_keys(explode(',', $q['bookmakers']), ['markets' => ['101' => ['outcomes' => ['101' => $rows(2.0), '102' => $rows(3.6), '103' => $rows(3.9)]], '104' => ['outcomes' => ['104' => $rows(1.8), '105' => $rows(2.1)]], '700' => ['outcomes' => ['700' => $rows(1.9), '701' => $rows(1.95)]]]]);
    // Kaynağın davranışı: toplu istekte şirketlerden biri okunamazsa hepsi boş
    return json_encode(['fixtureId' => $q['fixtureId'], 'bookmakers' => str_contains($q['bookmakers'], ',') && isset($books['tipico']) ? new stdClass() : $books]);
};
$fake->calls = [];
$fake->answer = $history;
check($sync->archive(time()) === 0 && $sync->archive(time() + 60) === 4, 'iki maç, iki şirket takımı');
check(count($fake->calls) === 2 + 2 * 3 && str_contains($fake->calls[0], 'fixtureId=id1&bookmakers=pinnacle%2B30,1xbet,bet365&outcomeId=101,102,103,104,105,700,701&') && str_contains($fake->calls[2], 'bookmakers=tipico,unibet&') && str_contains($fake->calls[3], 'bookmakers=tipico&'), 'izinsiz şirket sorulmaz, boş toplu yanıtta tek tek sorulur: ' . count($fake->calls));
check((int) $db->value('SELECT COUNT(*) FROM odds_history') === 2 * 5 * 3 && $db->value("SELECT h.closing_odds FROM odds_history h JOIN markets k ON k.id = h.market_id JOIN bookmakers b ON b.id = h.bookmaker_id WHERE k.code = '1X2' AND b.code = 'pinnacle' LIMIT 1") === '2|3.6|3.9', 'beş şirket, üç market');
check(OddsPapi::remaining($db) === 230 && $sync->archive(time() + 60) === 0, 'geçmiş oranlar haktan düşmez, biten maç yeniden sorulmaz');

$reset = static fn () => $db->run('UPDATE odds_archive SET step = 0, attempts = 0, checked_at = NULL');
$reset();
$fake->calls = [];
$fake->answer = static fn (): int => 404;
$sync->archive(time() + 60);
$state = static fn (string $external): array => array_values($db->row('SELECT step, attempts FROM odds_archive WHERE external_id = ?', [$external]));
check(count($fake->calls) === 3 && $state('id1') == [0, 1] && $state('id2') == [2, 0] && $sync->archive(time() + 60) === 0 && count($fake->calls) === 3, 'geçmişi olmayan yeni maç ertesi güne kalır, eski maç bırakılır');
for ($i = 0; $i < 2; $i++) {
    $db->run('UPDATE odds_archive SET checked_at = ?', [$at(time() - 2 * 86400)]);
    $sync->archive(time() + 60);
}
check($state('id1')[0] == 1, 'üç denemeden sonra o şirketler atlanır');
$reset();
$db->run('DELETE FROM api_request_logs');
$fake->calls = [];
$fake->answer = static fn (): int => 429;
$sync->archive(time() + 60);
check(count($fake->calls) === 1 && (int) $db->value('SELECT SUM(attempts) FROM odds_archive') === 0 && count($sync->failures()) === 1, 'sınır dolunca tur biter, maç sırada kalır, sorun görünür');

// Anahtar hiçbir yere yazılmaz
foreach ($db->rows("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'") as $t) {
    check(!str_contains((string) json_encode($db->rows("SELECT * FROM `{$t['t']}`")), KEY), "anahtar veritabanında yok: {$t['t']}");
}
check((int) $db->value("SELECT COUNT(*) FROM api_request_logs WHERE endpoint LIKE '%apiKey%'") === 0, 'anahtar istek kaydında yok');
unlink(ApiKeys::$directory . '/bet-anahtarlar.php');
rmdir(ApiKeys::$directory);

// Laboratuvar: sonucu bilinen uydurma sezon
$lab = new LabService($db);
$empty = $lab->report('nba');
check($empty['matches'] === 0 && $empty['books'] === [] && $empty['rules']['pinnacle']['state'] === 'few' && $empty['accuracy']['weight'] === null, 'veri yokken');
require __DIR__ . '/ornek_arsiv.php';
fill_archive($db, 1200);
(new ArchiveModel($db))->update(time() + 60);
check((int) $db->value('SELECT COUNT(*) FROM odds_archive a JOIN matches m ON m.id = a.match_id WHERE m.status = \'finished\' AND a.step > 0 AND a.model_version_id IS NULL') === 0, 'bütün maçlara bakıldı');
$p = json_decode((string) $db->value('SELECT model_probabilities FROM odds_archive WHERE model_probabilities IS NOT NULL ORDER BY starts_at DESC LIMIT 1'), true);
check($near(array_sum($p['1X2']), 1, 1e-5) && $near(array_sum($p['BTTS']), 1, 1e-5) && $p['BTTS'][0] > 0.2 && $p['BTTS'][0] < 0.8, 'geriye dönük olasılıklar');
$r = $lab->report('kg');
$books = $r['books'];
// Uydurma veride 1xBet'in oranı dağınıktır ve ara sıra gerçekten yüksektir, Tipico hep düşüktür.
check($r['matches'] >= 1200 && $r['accuracy']['count'] > 400 && $r['accuracy']['closing'] < $r['accuracy']['pinnacle'] && $r['accuracy']['pinnacle'] < $r['accuracy']['model'] && $r['accuracy']['weight'] < 0.3, 'isabet sırası: kapanış, Pinnacle, model');
check($books['tipico']['margin'] > $books['pinnacle']['margin'] && $books['tipico']['above'] < $books['onexbet']['above'] && $books['pinnacle']['above'] == 0 && array_key_first($books) === 'best', 'şirket karnesi');
$rule = $r['rules']['pinnacle'];
check(in_array($rule['state'], ['good', 'taxed'], true) && $rule['exam']['clv'] > 0 && $rule['choice']['clv'] === max(array_column(array_filter($rule['tried'], static fn (array $t): bool => $t['measured'] >= 50), 'clv')), 'işe yarayan kural sınavı geçer');
check($r['all']['clv'] < $rule['exam']['clv'] && $r['all']['count'] >= 2 * $r['accuracy']['count'], 'kural, hepsine oynamaktan iyidir');
check(count($rule['points']) === $rule['exam']['measured'] && $near(end($rule['points'])[2], $rule['exam']['clv'] * $rule['exam']['measured'], 0.01), 'grafik tabloyla aynı toplamı verir');
// Kapanış alınan oranın aleyhine dönerse aynı kural sınıfta kalır.
$db->run("UPDATE odds_history h JOIN bookmakers b ON b.id = h.bookmaker_id SET h.closing_odds = h.day_odds WHERE b.code = 'pinnacle'");
$db->run("UPDATE odds_history h JOIN bookmakers b ON b.id = h.bookmaker_id JOIN odds_archive a ON a.match_id = h.match_id SET h.closing_odds = '2.3|1.7' WHERE b.code = 'pinnacle' AND a.starts_at >= ? AND h.line_value = 0", [LabService::SPLIT]);
$db->run("UPDATE odds_history h JOIN bookmakers b ON b.id = h.bookmaker_id SET h.day_odds = '1.9|1.6' WHERE b.code <> 'pinnacle'");
$db->run("UPDATE odds_history h JOIN bookmakers b ON b.id = h.bookmaker_id SET h.day_odds = '2.15|1.5' WHERE b.code = 'onexbet'");
$db->run("UPDATE odds_history h JOIN bookmakers b ON b.id = h.bookmaker_id SET h.day_odds = '2.0|1.85' WHERE b.code = 'pinnacle'");
check($lab->report('kg')['rules']['pinnacle']['state'] === 'bad', 'kapanışı geçemeyen kural elenir');
$progress = $lab->progress();
check($progress['linked'] >= 1200 && $progress['first'] <= $progress['linked'] && $progress['hours'] > 0, 'arşivin ilerlemesi');

wipe($db);
echo "Laboratuvar testleri geçti.\n";
