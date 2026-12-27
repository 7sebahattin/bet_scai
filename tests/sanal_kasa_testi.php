<?php
declare(strict_types=1);

/** Sanal Kelly kasası: tutar, sınırlar, elenen maçlar, sonuçlandırma ve karar. Veriler uydurmadır. */
require __DIR__ . '/ortak.php';

use App\Core\Migrator;
use App\Football\DataFiles;
use App\Football\MatchData;
use App\Football\MatchImporter;
use App\Odds\OddsBook;
use App\Services\Automation;
use App\Services\BackupService;
use App\Services\PaperService;
use App\Services\PredictionStore;

$near = static fn (?float $a, float $b, float $e = 1e-6): bool => $a !== null && abs($a - $b) < $e;

// Kelly: p x b - q bölü b
check($near(PaperService::kelly(0.55, 2.0), 0.10) && $near(PaperService::kelly(0.30, 5.0), 0.125), 'Kelly oranı');
check($near(PaperService::kelly(0.50, 2.0, 0.10), 0.1 / 0.9) && $near(PaperService::kelly(0.45, 2.0, 0.10), 0.0), 'iadeli Kelly');
check(PaperService::kelly(0.45, 2.0) === 0.0 && PaperService::kelly(0.0, 50.0) === 0.0, 'değer yoksa oynanmaz');

wipe($db);
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$db->run("INSERT INTO users (username, password_hash, created_at) VALUES ('deneme', 'x', ?)", [utc_now()]);
$user = (int) $db->pdo->lastInsertId();
$names = array_keys((require APP_ROOT . '/app/Data/football_teams.php')['E0']);
$year = DataFiles::currentSeason();
$import = static function (int $pair, int $hours, ?int $h = null, ?int $a = null) use ($db, $names, $year): int {
    static $start;
    $start ??= time();
    $at = gmdate('Y-m-d H:i:s', $start + $hours * 3600);
    (new MatchImporter($db))->import([new MatchData(1, $names[2 * $pair], $names[2 * $pair + 1], substr($at, 0, 10), $at, true, $h, $a)], 'openfootball', 'E0', $year);
    return (int) $db->value('SELECT id FROM matches WHERE kickoff_at = ?', [$at]);
};
$store = new PredictionStore($db);
$version = $store->version('football');
$book = new OddsBook($db);
$prepare = static function (int $match, float $home, string $confidence = 'medium', string $bookmaker = 'iddaa') use ($store, $version, $user, $book): void {
    $session = $store->open($user, (int) $version['sport_id'], gmdate('Y-m-d'), []);
    $rest = (1 - $home) / 2;
    $store->save($session, (int) $version['id'], $match, [['1X2:HOME', 0.0, $home], ['1X2:DRAW', 0.0, $rest], ['1X2:AWAY', 0.0, $rest], ['TOTAL:OVER', 2.5, 0.5], ['TOTAL:UNDER', 2.5, 0.5]], $confidence, 0, '{}', '{}');
    $book->save($match, $bookmaker, '1X2', 0, ['HOME' => 2.1, 'DRAW' => 3.5, 'AWAY' => 3.7], $bookmaker === 'iddaa' ? 'iddaa' : 'odds_api');
};
$paper = new PaperService($db);
check((float) $paper->account()['balance'] === 10000.0 && $paper->run() === 0 && $paper->report($paper->account())['verdict'] === 'wait', 'kasa hazır, maç yokken oynamaz');

// Altı maç: güçlü değer, küçük değer, verisi az, uzak, bayat oranlı, yalnızca piyasa oranı olan
[$m1, $m2, $low, $far, $stale] = [$import(0, 5), $import(1, 6), $import(2, 7), $import(3, 30), $import(4, 8)];
$prepare($m1, 0.60);
$prepare($m2, 0.50);
$prepare($low, 0.60, 'low');
$prepare($far, 0.60);
$prepare($stale, 0.60);
$prepare($import(10, 20), 0.60, 'medium', 'AVG');
$db->run('UPDATE odds_snapshots SET captured_at = ? WHERE match_id = ?', [gmdate('Y-m-d H:i:s', time() - 10 * 3600), $stale]);
$now = $paper->candidates();
check(array_column($now['bets'], 'match_id') === [$m1, $m2] && $now['matches'] === 5 && $now['priced'] === 3, 'uygun maçlar seçilir');
check($paper->run() === 2 && $paper->run() === 0, 'her maça bir kez oynanır');
$bet = $db->row('SELECT * FROM paper_bets WHERE match_id = ?', [$m1]);
// Marjsız piyasa 0,461347; ortalama 0,530673; değer 0,114414; Kelly 0,104013; dörtte biri %2,6, sınır %2
check($near((float) $bet['probability'], 0.530673, 2e-6) && $near((float) $bet['kelly'], 0.104013, 2e-6) && $bet['stake'] === '200.00' && $bet['odds'] === '2.100', 'tek bahis sınırı');
// Ortalama 0,480673; Kelly 0,008558; dörtte biri x 10.000 = 21,39
check($db->value('SELECT stake FROM paper_bets WHERE match_id = ?', [$m2]) === '21.39', 'çeyrek Kelly tutarı');

// 24 saatlik toplam %10: 1000 - 221,39 = 778,61
foreach ([5, 6, 7, 8, 9] as $pair) {
    $prepare($import($pair, 4 + $pair), 0.60);
}
check($paper->run() === 4 && $near((float) $db->value('SELECT SUM(stake) FROM paper_bets'), 1000.0) && $db->value('SELECT MIN(stake) FROM paper_bets WHERE match_id > ?', [$stale]) === '178.61', 'günlük sınır');
$account = $paper->account();
check((float) $account['balance'] === 9000.0 && (float) $account['waiting'] === 1000.0, 'bekleyen bahisler kasadan ayrılır');

// Sonuç, son oran, erteleme ve düzelen skor
$book->save($m1, 'AVG', '1X2', 0, ['HOME' => 2.0, 'DRAW' => 4.0, 'AWAY' => 4.0], 'odds_api');
$import(0, 5, 2, 0);
$db->run("UPDATE matches SET status = 'postponed' WHERE id = ?", [$m2]);
$paper->settle();
$report = $paper->report($paper->account());
check($report['count'] === 1 && $report['won'] === 1 && $near($report['flat']['mean'], 1.1) && $near($report['closing']['mean'], 0.05) && end($report['points'])[1] === 10220.0, 'kazanan bahis ve son orana üstünlük');
check($db->row('SELECT status, payout FROM paper_bets WHERE match_id = ?', [$m2]) === ['status' => 'void', 'payout' => '21.39'], 'ertelenen maç iade');
$db->run('UPDATE matches SET home_score = 0, home_score_regular = 0, fetched_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() + 60), $m1]);
$paper->settle();
$report = $paper->report($paper->account());
check($db->value('SELECT status FROM paper_bets WHERE match_id = ?', [$m1]) === 'lost' && $near($report['drop'], 0.02) && end($report['points'])[1] === 9800.0, 'düzelen skor ve düşüş');
check((int) $db->value('SELECT (SELECT COUNT(*) FROM bets) + (SELECT COUNT(*) FROM bankroll) + (SELECT COUNT(*) FROM bankroll_transactions)') === 0, 'gerçek kasaya dokunulmaz');

// Durdurma, yeniden başlatma ve otomatik çalışma
check($paper->restart(50.0) !== null && $paper->restart(null) !== null && $paper->restart(500.0) === null, 'yeniden başlatma sınırları');
$paper->pause(true);
check($paper->run() === 0 && (int) $paper->account()['attempt'] === 2 && (float) $paper->account()['balance'] === 500.0, 'durdurulan kasa oynamaz');
$paper->pause(false);
BackupService::$directory = sys_get_temp_dir() . '/yedek' . bin2hex(random_bytes(4));
Automation::process($db);
check((int) $db->value('SELECT COUNT(*) FROM paper_bets b WHERE b.paper_account_id = ?', [$paper->account()['id']]) === 5, 'otomatik çalışma oynar');
check((float) $db->value('SELECT SUM(stake) FROM paper_bets WHERE paper_account_id = ?', [$paper->account()['id']]) <= 50.0 && (int) $db->value('SELECT COUNT(*) FROM paper_bets') === 11, 'eski denemenin kayıtları kalır');
array_map(unlink(...), glob(BackupService::$directory . '/*') ?: []);
rmdir(BackupService::$directory);

// Karar: yalnızca iki işaret de belirgin artıdaysa olumlu
$verdict = static fn (int $count, float $flat, float $closing, int $priced = 300): string => (new ReflectionMethod(PaperService::class, 'verdict'))->invoke(null, ['count' => $count, 'flat' => ['mean' => $flat, 'error' => 0.05], 'closing' => ['count' => $priced, 'mean' => $closing, 'error' => 0.01]]);
check([$verdict(299, 0.2, 0.05), $verdict(300, 0.2, 0.05), $verdict(300, 0.04, 0.05), $verdict(300, 0.2, 0.0), $verdict(300, 0.2, 0.05, 100)] === ['wait', 'good', 'bad', 'bad', 'bad'], 'karar kuralı');
wipe($db);
echo "Tüm sanal kasa testleri geçti.\n";
