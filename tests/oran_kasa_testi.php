<?php
declare(strict_types=1);

/** Oran kaynağı, değer hesabı, gerçek bahisler ve kasa. Boş test veritabanı ister; bütün veriler uydurmadır. */
require __DIR__ . '/ortak.php';

use App\Basketball\NbaGame;
use App\Basketball\NbaImporter;
use App\Core\ApiKeys;
use App\Core\Migrator;
use App\Football\DataFiles;
use App\Football\DownloadError;
use App\Football\Downloader;
use App\Football\FormatError;
use App\Football\MatchData;
use App\Football\MatchImporter;
use App\Football\SyncService;
use App\Odds\OddsBook;
use App\Odds\OddsFiles;
use App\Prediction\ScoreMatrix;
use App\Odds\Decision;
use App\Odds\OddsImporter;
use App\Odds\TempobetReader;
use App\Odds\OddsReader;
use App\Odds\Value;
use App\Services\BetService;
use App\Services\PredictionStore;
use App\Services\ValueService;

$near = static fn (?float $a, float $b, float $e = 1e-6): bool => $a !== null && abs($a - $b) < $e;

// Hesaplar (elle doğrulanabilir sayılar)
$m = Value::market(['HOME' => 2.0, 'DRAW' => 4.0, 'AWAY' => 3.2]);
$k = static fn (float $fair, float $odds): float => log($fair) / log(1 / $odds);
check($near($m['margin'], 0.0625) && $near(array_sum($m['fair']), 1) && $near($k($m['fair']['HOME'], 2.0), $k($m['fair']['AWAY'], 3.2)) && $near($k($m['fair']['HOME'], 2.0), $k($m['fair']['DRAW'], 4.0)), 'marj ve marjsız olasılık: bütün seçeneklerde aynı üs');
// 1/1,25 = 0,8 ve 1/2,5 = 0,4: 0,8^k + 0,4^k = 1 denkleminin kökü k = 1,421586 (orantılı yöntem 0,6667 derdi)
check($near(Value::market(['OVER' => 1.25, 'UNDER' => 2.5])['fair']['OVER'], 0.728172, 2e-6) && $near(Value::market(['OVER' => 1.9, 'UNDER' => 1.9])['fair']['OVER'], 0.5), 'marjın çoğu düşük ihtimalli seçenektedir');
$odd = [Value::market(['OVER' => 1000.0, 'UNDER' => 1000.0])['fair'], Value::market(['OVER' => 1.001, 'UNDER' => 1.001])['fair'], Value::market(['OVER' => 2.1, 'UNDER' => 2.1])['fair']];
check($odd == array_fill(0, 3, ['OVER' => 0.5, 'UNDER' => 0.5]) && $near(array_sum(Value::market(['HOME' => 1.01, 'DRAW' => 500.0, 'AWAY' => 1000.0])['fair']), 1), 'uç oranlarda da sonuç verir');
check($near(Value::expected(0.55, 2.0), 0.10) && $near(Value::expected(0.45, 2.0, 0.10), 0.0), 'değer ve iade payı');
check($near(Value::blend(0.6, 0.5), 0.55) && $near(Value::blend(0.45, 0.5, 0.10), 0.45), 'temkinli olasılık');
foreach ([['1X2:HOME', 0, 2, 1, 'won'], ['1X2:DRAW', 0, 1, 1, 'won'], ['1X2:AWAY', 0, 2, 1, 'lost'], ['TOTAL:OVER', 2.5, 2, 1, 'won'], ['TOTAL:UNDER', 3, 2, 1, 'void'], ['TOTAL:UNDER', 2.5, 2, 1, 'lost'],
    ['HANDICAP:HOME', -4.5, 100, 96, 'lost'], ['HANDICAP:HOME', -4, 100, 96, 'void'], ['HANDICAP:AWAY', 4.5, 100, 96, 'won'], ['HANDICAP:AWAY', 0, 100, 96, 'lost']] as [$code, $line, $h, $a, $expected]) {
    check(Value::outcome($code, (float) $line, $h, $a) === $expected, "sonuç $code $line");
}

// Kaynağın yanıtı
$offer = static fn (string $key, array $markets): array => ['key' => $key, 'title' => $key, 'markets' => $markets];
$h2h = static fn (string $home, string $away, float $h, ?float $d, float $a): array => ['key' => 'h2h', 'outcomes' => array_values(array_filter([['name' => $away, 'price' => $a], ['name' => $home, 'price' => $h], $d === null ? null : ['name' => 'Draw', 'price' => $d]]))];
$totals = static fn (float $line, float $over, float $under): array => ['key' => 'totals', 'outcomes' => [['name' => 'Over', 'price' => $over, 'point' => $line], ['name' => 'Under', 'price' => $under, 'point' => $line]]];
$spreads = static fn (string $home, string $away, float $line, float $h, float $a): array => ['key' => 'spreads', 'outcomes' => [['name' => $home, 'price' => $h, 'point' => $line], ['name' => $away, 'price' => $a, 'point' => -$line]]];
$event = static fn (string $home, string $away, int $start, array $bookmakers): array => ['id' => 'x', 'commence_time' => gmdate('Y-m-d\TH:i:s\Z', $start), 'home_team' => $home, 'away_team' => $away, 'bookmakers' => $bookmakers];
$soon = time() + 5 * 3600;
$football = [
    $event('Brighton and Hove Albion', 'Tottenham Hotspur', $soon, [
        $offer('pinnacle', [$h2h('Brighton and Hove Albion', 'Tottenham Hotspur', 2.0, 3.6, 3.8), $totals(2.75, 1.9, 1.95)]),
        $offer('a', [$h2h('Brighton and Hove Albion', 'Tottenham Hotspur', 2.1, 3.5, 3.7), $totals(2.5, 1.8, 2.0)]),
        $offer('b', [$h2h('Brighton and Hove Albion', 'Tottenham Hotspur', 2.2, 3.4, 3.6), $totals(2.5, 1.9, 1.9)]),
        $offer('c', [$totals(2.5, 1.7, 2.1), ['key' => 'h2h', 'outcomes' => [['name' => 'Draw', 'price' => 3]]]]),
        $offer('betfair_ex_eu', [$h2h('Brighton and Hove Albion', 'Tottenham Hotspur', 9, 9, 9), ['key' => 'h2h_lay', 'outcomes' => []]]),
    ]),
    $event('Leeds United', 'Bilinmeyen FC', $soon, [$offer('pinnacle', [$h2h('Leeds United', 'Bilinmeyen FC', 2, 3, 4)])]),
];
$quotes = OddsReader::events(json_encode($football), true)[0]['quotes'];
check(count($quotes) === 3 && $quotes[0] === ['bookmaker' => 'pinnacle', 'market' => '1X2', 'line' => 0.0, 'odds' => ['AWAY' => 3.8, 'HOME' => 2.0, 'DRAW' => 3.6]], 'Pinnacle oranı, 2,5 dışı çizgi alınmaz');
check($quotes[1]['bookmaker'] === 'AVG' && $near($quotes[1]['odds']['HOME'], 2.1) && $near($quotes[2]['odds']['OVER'], 1.8), 'ortalama: eksik market ve borsa sayılmaz');
$nba = [$event('Los Angeles Clippers', 'Philadelphia 76ers', $soon, [
    $offer('pinnacle', [$h2h('Los Angeles Clippers', 'Philadelphia 76ers', 1.6, null, 2.45), $spreads('Los Angeles Clippers', 'Philadelphia 76ers', -4, 1.95, 1.93), $totals(221.5, 1.9, 1.95)]),
    $offer('a', [$spreads('Los Angeles Clippers', 'Philadelphia 76ers', -4.5, 2.0, 1.8)]), $offer('b', [$spreads('Los Angeles Clippers', 'Philadelphia 76ers', -4.5, 1.9, 1.9)]), $offer('c', [$spreads('Los Angeles Clippers', 'Philadelphia 76ers', -4.5, 1.95, 1.85)]),
])];
$quotes = OddsReader::events(json_encode($nba), false)[0]['quotes'];
check(array_column($quotes, 'line') === [0.0, -4.0, -4.5, 221.5] && $near($quotes[2]['odds']['HOME'], 1.95), 'NBA: kazanan ile handikap ayrı, ortalama en yaygın çizgide');
check(rejects(static fn () => OddsReader::events('{"message":"x"}', true)) && OddsReader::events('[]', true) === [], 'bozuk yanıt reddedilir');

// 1xBet ayrıca saklanır; karşılıklı gol izlenir ama önerilmez
$quotes = OddsReader::events(json_encode([$event('A', 'B', $soon, [$offer('onexbet', [$h2h('A', 'B', 2.2, 3.4, 3.3)])])]), true)[0]['quotes'];
check($quotes === [['bookmaker' => 'onexbet', 'market' => '1X2', 'line' => 0.0, 'odds' => $quotes[0]['odds']]] && $quotes[0]['odds']['HOME'] === 2.2, '1xBet ayrı kaynak');
check(Value::outcome('BTTS:YES', 0, 1, 1) === 'won' && Value::outcome('BTTS:YES', 0, 3, 0) === 'lost' && Value::outcome('BTTS:NO', 0, 0, 0) === 'won', 'karşılıklı gol sonucu');
check(abs((new ScoreMatrix(1.4, 1.1))->bothScore() - (1 - exp(-1.4)) * (1 - exp(-1.1))) < 1e-6, 'karşılıklı gol olasılığı');
check(OddsBook::model(['p_home' => 0.5, 'p_yes' => null], 'BTTS', 'YES', 0.0) === null && OddsBook::model(['p_home' => 0.5, 'p_yes' => '0.6'], 'BTTS', 'YES', 0.0)['win'] === 0.6, 'eski tahminde karşılıklı gol yok');
check(Decision::groups([['code' => 'iddaa', 'is_manual' => false, 'market' => 'BTTS', 'line' => 0.0, 'captured_at' => '2026-01-01']], 'iddaa') === [], 'karşılıklı gol karara katılmaz');

// Eşleştirme ve kredi
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$season = DataFiles::currentSeason();
$at = static fn (int $time): string => gmdate('Y-m-d H:i:s', $time);
$pair = static fn (int $round, string $h, string $a, int $time, ?int $hs = null, ?int $as = null): MatchData => new MatchData($round, $h, $a, gmdate('Y-m-d', $time), $at($time), true, $hs, $as);
(new MatchImporter($db))->import([$pair(20, 'Brighton & Hove Albion FC', 'Tottenham Hotspur FC', $soon), $pair(20, 'Leeds United FC', 'Everton FC', $soon), $pair(38, 'Tottenham Hotspur FC', 'Brighton & Hove Albion FC', $soon + 90 * 86400)], 'openfootball', 'E0', $season);
(new NbaImporter($db))->import([new NbaGame(1, gmdate('Y-m-d', $soon), $at($soon), ['id' => 13, 'name' => 'LA Clippers', 'conference' => 'West'], ['id' => 23, 'name' => 'Philadelphia 76ers', 'conference' => 'East'], 'scheduled', false, null, null, null, null)], $season);
$football_match = (int) $db->value("SELECT m.id FROM matches m JOIN teams t ON t.id = m.home_team_id WHERE t.name = 'Brighton'");
$nba_match = (int) $db->value("SELECT m.id FROM matches m JOIN teams t ON t.id = m.home_team_id WHERE t.name = 'LA Clippers'");

// Tempobet: yapıştırılan sayfa (yapısı gerçek, veriler uydurma)
$months = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
$page = static function (int $now, array $games, array $change = []) use ($months): string {
    $days = [];
    foreach ($games as [$name, $start, $home, $draw, $away]) {
        $local = $start + 3 * 3600;
        $days['Salı ' . gmdate('d', $local) . ' ' . $months[(int) gmdate('n', $local)]]['e' . count($days, COUNT_RECURSIVE)] = ['n' => $name, 't' => gmdate('H:i', $local), 'l' => 1, 'o' => ['1' => ['i' => 1, 'v' => $home], 'X' => ['i' => 2, 'v' => $draw], '2' => ['i' => 3, 'v' => $away]]];
    }
    $data = $change + ['tbt' => ['h' => '<a href="/x">}{ \\" </a>'], 'sport_id' => 1, 'markets' => ['m5' => ['n' => 'Maç Sonucu', 'leagues' => ['l303' => ['mn' => 'İngiltere', 'ln' => 'Premier Lig', 'e' => $days], 'l9' => ['mn' => 'Portekiz', 'ln' => 'Liga', 'e' => $days]]]], 't' => gmdate('H:i', $now + 3 * 3600) . ' (GMT+3)'];
    return "<html><script>\$(function() {\n var d = " . json_encode($data) . ";\n if (d.x) { init(d); } });</script></html>";
};
$minute = intdiv($soon, 60) * 60;
$games = [['Brighton - Tottenham', $minute, 2.1, 3.5, 3.6], ['Leeds - Everton', $minute, 2, 1, 3.6], ['Leeds - Bilinmeyen', $minute, 2, 3.5, 3.6]];
$read = TempobetReader::events($page(time(), $games), time());
check(array_keys($read) === ['E0'] && count($read['E0']) === 3 && $read['E0'][0]['start'] === $minute && $read['E0'][0]['quotes'][0]['odds'] === ['HOME' => 2.1, 'DRAW' => 3.5, 'AWAY' => 3.6] && $read['E0'][1]['quotes'] === [], 'Tempobet: saat, oran ve kapalı market');
$eve = gmmktime(20, 0, 0, 12, 31, 2026);
check(TempobetReader::events($page($eve, [['A - B', $eve + 2 * 86400, 2.1, 3.5, 3.6]]), $eve)['E0'][0]['start'] === $eve + 2 * 86400, 'Tempobet: yılbaşından sonraki maç yeni yıldadır');
foreach (['yazı' => '<p>Hull - Leeds 4.35</p>', 'yarım' => substr($page(time(), $games), 0, 400), 'eski' => $page(time() - 2 * 3600, $games), 'başka spor' => $page(time(), $games, ['sport_id' => 7]), 'Hong Kong oranı' => $page(time(), [['A - B', $minute, 1.1, 2.5, 2.6]]), 'boş' => $page(time(), [])] as $name => $bad) {
    check(rejects(static fn () => TempobetReader::events($bad, time())), "Tempobet reddeder: $name");
}
$message = (new OddsImporter($db))->import($read['E0'], 'E0', TempobetReader::code());
$groups = (new OddsBook($db))->read([$football_match => null])[$football_match];
check(str_starts_with($message, '1 maçın') && str_contains($message, 'Leeds - Bilinmeyen') && array_column($groups, 'code') === ['tempobet'], 'Tempobet oranı doğru maça yazılır: ' . $message);
check(Decision::groups($groups, 'iddaa') === [] && Decision::groups($groups, 'piyasa') === [] && (new OddsBook($db))->closing([$football_match]) === [], 'Tempobet oranı karara karışmaz');
$db->run('DELETE FROM odds_snapshots');
$site = new class () extends Downloader {
    public int $calls = 0;

    public function get(string $url, array $headers = [], ?callable $enough = null): string
    {
        $this->calls++;
        throw new DownloadError('Ret', 'ROBOT', 403);
    }
};
$sync = new SyncService($db, $site, 0);
// Sayısal genel adres, testin ad sunucusuna bağlı kalmaması içindir.
check(rejects(static fn () => $sync->page('tempobet', 'https://10.0.0.1/a')) && $site->calls === 0, 'iç adrese istek gitmez');
check(rejects(static fn () => $sync->page('tempobet', 'https://93.184.216.34/lig.html')) && rejects(static fn () => $sync->page('tempobet', 'https://93.184.216.34/lig.html')) && $site->calls === 1, 'ret sonrası yeniden istenmez');
$db->run('DELETE FROM api_request_logs');
$db->run('DELETE FROM api_usage_daily');
$fake = new class () extends Downloader {
    /** @var list<array{string, list<string>}> */
    public array $calls = [];
    /** @var array<string, string> */
    public array $answers = [];
    public int $left = 480;

    public function get(string $url, array $headers = [], ?callable $enough = null): string
    {
        $this->calls[] = [$url, $headers];
        $cost = str_contains($url, 'spreads') ? 3 : 2;
        $this->left -= $cost;
        $this->responseHeaders = ['x-requests-last' => (string) $cost, 'x-requests-remaining' => (string) $this->left];
        return $this->answers[explode('/', (string) parse_url($url, PHP_URL_PATH))[3]];
    }
};
$fake->answers = ['soccer_epl' => json_encode($football), 'basketball_nba' => json_encode($nba)];
$records = static fn (): array => array_column($db->rows('SELECT * FROM data_files'), null, 'file_key');
ApiKeys::$directory = sys_get_temp_dir() . '/bet-anahtar-' . bin2hex(random_bytes(4));
mkdir(ApiKeys::$directory);
check(OddsFiles::due($db, []) === [], 'anahtarsız istek yok');
ApiKeys::set(OddsFiles::SOURCE, 'gizli-deneme-anahtari');
check(array_diff_key(['oran-E0' => 1, 'oran-NBA' => 1], $files = OddsFiles::due($db, [])) === [] && count($files) === 2, 'yalnızca yakında maçı olan ligler');
$db->run("UPDATE data_sources SET is_active = (code = 'odds_api')");
$sync = new SyncService($db, $fake, 0);
// Öteki dosyalar alınmış sayılsın
foreach ($sync->due() as $key => $f) {
    if ($f['source'] !== OddsFiles::SOURCE) {
        $db->run('INSERT INTO data_files (file_key, data_source_id, imported_at) SELECT ?, id, ? FROM data_sources WHERE code = ?', [$key, utc_now(), $f['source']]);
    }
}
// Aynı saatte başlayan liglerin sırası önemsiz; önce futbol istensin
$db->run('UPDATE matches SET kickoff_at = kickoff_at + INTERVAL 1 MINUTE WHERE id = ?', [$nba_match]);
$step = $sync->next();
check($step['ok'] && str_contains($step['message'], '1 maçın oranı kaydedildi. Eşleşmeyen: Leeds United - Bilinmeyen FC'), 'maç eşleşir, bilinmeyen takım bildirilir: ' . $step['message']);
check(str_contains($sync->next()['message'], '1 maçın') && $sync->next()['done'] && count($fake->calls) === 2, 'aynı oran sekiz saat dolmadan istenmez');
check($fake->calls[0][1] === ['x-api-key: gizli-deneme-anahtari'] && !str_contains($fake->calls[0][0], 'gizli') && !str_contains(json_encode($db->rows('SELECT * FROM api_request_logs')), 'gizli'), 'anahtar yalnızca başlıkta');
check(OddsFiles::remaining($db) === 475 && (int) $db->value('SELECT SUM(credits_used) FROM api_usage_daily') === 5, 'kalan kredi');
$db->run("UPDATE data_files SET imported_at = '2000-01-01' WHERE file_key LIKE 'oran-%'");
$db->run('UPDATE api_usage_daily SET remaining_reported = 1');
check(OddsFiles::due($db, $records()) === [], 'kredi yetmezse istek yok');
$db->run('UPDATE api_usage_daily SET remaining_reported = 400, credits_used = 400');
check(OddsFiles::due($db, $records()) === [], 'günlük pay dolunca beklenir');

// Tahmin ve değer
$db->run("INSERT INTO users (username, password_hash, created_at) VALUES ('test', 'x', ?)", [utc_now()]);
$user = (int) $db->pdo->lastInsertId();
$store = new PredictionStore($db);
$version = $store->version('football');
$session = $store->open($user, (int) $version['sport_id'], gmdate('Y-m-d'), []);
$store->save($session, (int) $version['id'], $football_match, [['1X2:HOME', 0.0, 0.55], ['1X2:DRAW', 0.0, 0.25], ['1X2:AWAY', 0.0, 0.20], ['TOTAL:OVER', 2.5, 0.5], ['TOTAL:UNDER', 2.5, 0.5]], 'medium', 0, '{}', '{}');
$book = new OddsBook($db);
$read = static fn (int $id): array => $book->read([$id => $book->prediction($id)])[$id];
$groups = $read($football_match);
check(array_column($groups, 'code') === ['AVG', 'pinnacle', 'AVG'], 'oran takımları');
$home = $groups[0]['options']['HOME'];
$fair = Value::market(['HOME' => 2.0, 'DRAW' => 3.6, 'AWAY' => 3.8])['fair']['HOME'];
check($near($home['ev'], 0.55 * 2.1 - 1) && $near($home['market'], $fair) && $near($home['safe_ev'], (0.55 + $fair) / 2 * 2.1 - 1), 'değer modelden, temkinli değer Pinnacle ile');
$book->attach($football_match);
check((int) $db->value('SELECT COUNT(*) FROM predictions WHERE offered_odds IS NOT NULL') === 0 && (new ValueService($db))->find(['spor' => '', 'en_az' => null, 'en_cok' => null, 'olasilik' => 0, 'deger' => -100])['rows'] === [], 'piyasa ortalaması oynanabilir oran sayılmaz');
$book->save($football_match, 'iddaa', '1X2', 0.0, ['HOME' => 2.1, 'DRAW' => 3.4, 'AWAY' => 3.7], 'iddaa');
$book->save($football_match, 'iddaa', 'TOTAL', 2.5, ['OVER' => 1.7, 'UNDER' => 2.0], 'iddaa');
$book->attach($football_match);
$stored = $db->row("SELECT p.* FROM predictions p JOIN market_selections x ON x.id = p.market_selection_id WHERE p.match_id = ? AND x.code = 'HOME'", [$football_match]);
check($near((float) $stored['expected_value'], 0.155) && $near((float) $stored['offered_odds'], 2.1), 'tahmine ilk oran yazılır');
$book->save($football_match, $book->manualBookmaker('Sitem'), '1X2', 0.0, ['HOME' => 2.4], 'manual');
$book->attach($football_match);
check($book->manualBookmaker(' sitem') === $book->manualBookmaker('Sitem') && $book->manualNames() === ['Sitem'], 'bahis sitesi bir kez kaydedilir');
$groups = $read($football_match);
check($groups[0]['is_manual'] && $groups[0]['margin'] === null && $groups[0]['options']['HOME']['fair'] === null && $near($groups[0]['options']['HOME']['market'], $fair), 'eksik markette marj yok, piyasa Pinnacle');
check((float) $db->value('SELECT offered_odds FROM predictions WHERE id = ?', [$stored['id']]) === 2.1, 'yazılan oran değişmez');
// Yabancı oran 12 saatten eskiyse piyasa sayılmaz; şirketin kendi oranı da kendisini doğrulamaz
$foreign = "bookmaker_id IN (SELECT id FROM bookmakers WHERE code IN ('pinnacle', 'AVG'))";
$db->run("UPDATE odds_snapshots SET captured_at = captured_at - INTERVAL 13 HOUR WHERE $foreign");
$alone = array_find($read($football_match), static fn (array $g): bool => $g['code'] === 'iddaa' && $g['market'] === '1X2');
check($alone['options']['HOME']['market'] === null && $alone['options']['HOME']['safe_ev'] === null && $alone['options']['HOME']['fair'] !== null && $alone['options']['HOME']['ev'] > 0 && Decision::make($read($football_match), 'medium', 'iddaa')['state'] === 'alone', 'bağımsız piyasa oranı yoksa bahis yok');
$db->run("UPDATE odds_snapshots SET captured_at = captured_at + INTERVAL 13 HOUR WHERE $foreign");
$book->save($football_match, 'AVG', '1X2', 0.0, ['HOME' => 1.9, 'DRAW' => 3.7, 'AWAY' => 4.0], 'odds_api');
check(array_column($read($football_match), 'code')[1] === 'iddaa' && $read($football_match)[2]['options']['HOME']['odds'] === 1.9, 'son oran geçerlidir');
$filters = ['spor' => '', 'en_az' => null, 'en_cok' => null, 'olasilik' => 0, 'deger' => 0];
$found = (new ValueService($db))->find($filters);
check($found['matches'] === 1 && $found['priced'] === 1 && array_column($found['rows'], 'odds') === [2.4], 'değer listesi: elle girilen oran öncelikli, piyasaya göre ekside olan girmez');
check((new ValueService($db))->find(['en_cok' => 2.3, 'deger' => -100] + $filters)['rows'][0]['side'] === 'UNDER', 'oran sınırı');

// NBA olasılıkları
$p = ['features' => ['margin' => 4.0, 'sd_margin' => 14.4, 'total' => 221.5, 'sd_total' => 18.7, 'home_win' => 0.61]];
$h = OddsBook::model($p, 'HANDICAP', 'HOME', -4.0);
$a = OddsBook::model($p, 'HANDICAP', 'AWAY', 4.0);
check($near($h['win'], $a['win'], 1e-6) && $h['push'] > 0.02 && $near($h['win'] + $a['win'] + $h['push'], 1) && $near(OddsBook::model($p, 'TOTAL', 'OVER', 221.5)['win'], 0.5), 'NBA çizgileri');
check(OddsBook::label('HANDICAP', 'AWAY', 4.5, 'A', 'B') === 'B +4,5' && OddsBook::label('HANDICAP', 'HOME', 0.0, 'A', 'B') === 'A kazanır' && OddsBook::label('TOTAL', 'UNDER', 221.0, 'A', 'B') === '221 Alt', 'seçenek adları');
$away = array_find($book->read([$nba_match => null])[$nba_match], static fn (array $g): bool => $g['line'] === -4.5);
check($away['options']['AWAY']['line'] === 4.5 && $away['options']['AWAY']['ev'] === null, 'deplasman çizgisi ters işaretli, tahminsiz değer yok');

// Kasa ve bahisler
$bets = new BetService($db);
$match = $bets->match($football_match);
check($bets->add($match, '1X2:HOME', null, 2.4, 10.0, '') !== null, 'kasasız bahis yok');
check($bets->open($user, 100.0, 200.0) !== null && $bets->open($user, 1000.0, 10.0) === null && $bets->open($user, 5.0, 1.0) !== null, 'kasa bir kez açılır');
$balance = static fn (): float => (float) $bets->bankroll()['balance'];
check($bets->add($match, '1X2:HOME', null, 2.4, 1000.01, '') !== null && $bets->add($match, 'HANDICAP:HOME', 0.0, 2.0, 1.0, '') !== null && $bets->add($match, 'TOTAL:OVER', 2.25, 2.0, 1.0, '') !== null && $bets->add($match, '1X2:HOME', null, 1.0, 1.0, '') !== null, 'geçersiz bahisler');
check($bets->add($match, '1X2:HOME', 7.0, 2.4, 10.0, 'Sitem') === null && $bets->add($match, 'TOTAL:UNDER', 2.5, 2.05, 20.0, '') === null && $bets->add($match, 'TOTAL:OVER', 3.0, 3.0, 5.0, '') === null, 'bahis eklenir');
check($near($balance(), 965.0) && $near((float) $bets->bankroll()['waiting'], 35.0), 'tutar kasadan düşer');
$rows = $bets->bets(false, 1)['rows'];
check($near((float) $rows[0]['model_probability'], 0.55) && $rows[0]['prediction_id'] !== null && $rows[0]['bookmaker'] === 'Sitem' && (float) $rows[0]['line_value'] === 0.0 && $rows[2]['model_probability'] === null, 'model olasılığı not edilir');
check($bets->settle() === 0, 'maç bitmeden sonuçlanmaz');
$db->run("UPDATE matches SET status = 'finished', home_score = 3, away_score = 0, home_score_regular = 2, away_score_regular = 1 WHERE id = ?", [$football_match]);
check($bets->settle() === 3 && $bets->settle() === 0, 'maç bitince bir kez sonuçlanır');
check($near($balance(), 965 + 24 + 0 + 5) && array_column($db->rows('SELECT status FROM bets ORDER BY id'), 'status') === ['won', 'lost', 'void'], 'kazanan, kaybeden, iade');
$s = $bets->summary();
check($s['count'] === 2 && $s['won'] === 1 && $near($s['profit'], -6.0) && $near($s['roi'], -0.2) && $near($s['expected'], 1.05) && $s['error'] > 0, 'özet: iade sayılmaz');
$first = (int) $rows[0]['id'];
check($bets->setStatus($first, 'lost') && $near($balance(), 970.0) && !$bets->setStatus($first, 'lost') && $bets->setStatus($first, 'void') && $near($balance(), 980.0), 'düzeltme farkı işler');
check($bets->transfer(false, 980.01, '') !== null && $bets->transfer(false, 80.0, 'çekim') === null && $bets->transfer(true, 50.5, '') === null && $near($balance(), 950.5), 'para ekleme ve çekme');
$moves = $bets->transactions((int) $bets->bankroll()['id'], 50);
check($near((float) $moves[0]['balance_after'], 950.5) && $near(array_sum(array_column($moves, 'amount')), 950.5) && end($moves)['type'] === 'opening', 'hareketler bakiyeyi verir');
check((int) $db->value('SELECT COUNT(*) FROM predictions') === 5, 'bahisler tahminlere karışmaz');

unlink(ApiKeys::$directory . '/bet-anahtarlar.php');
rmdir(ApiKeys::$directory);
wipe($db);
echo "Tüm oran ve kasa testleri geçti.\n";
