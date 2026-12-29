<?php
declare(strict_types=1);

/** NBA verisi, modeli ve ekran verileri. Boş test veritabanı ister; maçlar uydurmadır, yalnızca testte kullanılır. */
require __DIR__ . '/ortak.php';

use App\Analytics\NbaBacktest;
use App\Basketball\NbaFiles;
use App\Basketball\NbaImporter;
use App\Basketball\NbaReader;
use App\Core\ApiKeys;
use App\Core\Migrator;
use App\Football\DataFiles;
use App\Football\Downloader;
use App\Football\DownloadError;
use App\Football\FormatError;
use App\Football\SyncService;
use App\Prediction\NbaModel;
use App\Services\BasketballAnalysis;
use App\Services\BasketballService;
use App\Services\PredictionStore;

$near = static fn (float $a, float $b, float $e = 1e-6): bool => abs($a - $b) < $e;
$game = static fn (int $id, string $date, int $home, int $away, ?int $h = null, ?int $a = null, array $more = []): array => $more + [
    'id' => $id, 'date' => $date, 'season' => (int) substr($date, 0, 4), 'status' => $h === null ? '7:00 pm ET' : 'Final', 'status_state' => $h === null ? 'scheduled' : 'final', 'period' => $h === null ? 0 : 4,
    'postseason' => false, 'postponed' => false, 'home_team_score' => $h ?? 0, 'visitor_team_score' => $a ?? 0, 'datetime' => $date . 'T23:30:00.000Z',
    'home_team' => ['id' => $home, 'conference' => $home <= 15 ? 'East' : 'West', 'full_name' => "Takım $home"], 'visitor_team' => ['id' => $away, 'conference' => $away <= 15 ? 'East' : 'West', 'full_name' => "Takım $away"],
];
$json = static fn (array $games, ?int $next = null): string => json_encode(['data' => $games, 'meta' => ['per_page' => 100] + ($next === null ? [] : ['next_cursor' => $next])]);

// Okuma
[$games, $next] = NbaReader::games($json([
    $game(1, '2025-01-05', 1, 2, 120, 118, ['period' => 5, 'home_q1' => 30, 'home_q2' => 25, 'home_q3' => 25, 'home_q4' => 28, 'visitor_q1' => 27, 'visitor_q2' => 27, 'visitor_q3' => 27, 'visitor_q4' => 27]),
    $game(2, '2025-01-06', 3, 4), $game(3, '2025-01-06', 5, 6, null, null, ['postponed' => true]), $game(4, '2025-01-06', 7, 45, 100, 90), $game(5, '2025-01-06', 7, 8, 0, 0),
], 77));
check(count($games) === 4 && $next === 77, 'eski takımlar atlanır, sonraki sayfa okunur');
check([$games[0]->status, $games[0]->homeScore, $games[0]->homeRegular, $games[0]->awayRegular, $games[0]->kickoff] === ['finished', 120, 108, 108, '2025-01-05 23:30:00'], 'uzatmalı maç: tam skor ve dört çeyrek ayrı');
check([$games[1]->status, $games[2]->status, $games[3]->status, $games[3]->homeScore] === ['scheduled', 'postponed', 'scheduled', null], 'durumlar; skorsuz "bitti" kaydı sonuç sayılmaz');
foreach (['error code: 1015', '{"data":null}', '{"data":[{"id":1}]}'] as $bad) {
    try {
        NbaReader::games($bad);
        check(false, 'bozuk yanıt kabul edildi');
    } catch (FormatError) {
    }
}

// Model
check($near(NbaModel::handicap(0, 14, 0)['win'], 0.5) && $near(NbaModel::handicap(7, 14, 7)['win'] + NbaModel::handicap(7, 14, 7)['push'] + NbaModel::handicap(7, 14, 7)['lose'], 1), 'olasılıklar 1 eder');
check($near(NbaModel::handicap(14.4, 14.4, 0)['win'], 0.8413447, 1e-5) && NbaModel::handicap(3, 14, 0)['push'] === 0.0 && NbaModel::handicap(3, 14, -3)['push'] > 0.02 && NbaModel::handicap(3, 14, -3.5)['push'] === 0.0, 'normal dağılım ve iade');
check($near(NbaModel::total(230, 18, 230.5)['win'], 1 - NbaModel::total(230, 18, 229.5)['win']) && $near(NbaModel::fairOdds(0.4, 0.2), 2.0), 'toplam ve iadeli adil oran');
$model = new NbaModel();
$even = $model->predict(1, 2, 2025, false, false);
check($even['margin'] > 1.5 && $even['margin'] < 2.5 && $near($even['total'], 228), 'eşit takımlarda ev sahibi az farkla favori');
check($near($model->predict(1, 2, 2025, true, false)['margin'], $even['margin'] - 2.2) && $near($model->predict(1, 2, 2025, false, true)['margin'], $even['margin'] + 2.6), 'dün oynayan takım zayıflar');
mt_srand(5);
$strength = $matches = [];
for ($t = 1; $t <= 30; $t++) {
    $strength[$t] = ($t - 15.5) * 0.6;
}
for ($i = 0; $i < 4000; $i++) {
    [$h, $a] = array_rand($strength, 2);
    if (mt_rand(0, 1) === 1) {
        [$h, $a] = [$a, $h];
    }
    $noise = 13 * sqrt(-2 * log(mt_rand(1, 1000000) / 1000001)) * cos(2 * M_PI * mt_rand() / mt_getrandmax());
    $margin = (int) round($strength[$h] - $strength[$a] + 2 + $noise) ?: 1;
    $matches[] = ['day' => 20000 + intdiv($i, 8), 'season' => 2024 + intdiv($i, 1400), 'home' => $h, 'away' => $a, 'h' => 115 + intdiv($margin, 2) + $margin % 2, 'a' => 115 - intdiv($margin, 2)];
}
$model = new NbaModel();
array_walk($matches, static fn (array $m) => $model->learn($m));
check($model->predict(30, 1, 2026, false, false)['margin'] > 12 && $model->predict(1, 30, 2026, false, false)['margin'] < -9, 'bilinen güç farkı geri bulunur');
$rows = NbaBacktest::run($matches, 20250);
$score = NbaBacktest::score(array_map(static fn (array $r): array => [$r['home_win'], (int) ($r['actual_margin'] > 0)], $rows));
check($score['n'] === 2000 && $score['log_loss'] < 0.66, 'geçmiş sınavı yazı turadan iyi');
$changed = $matches;
$changed[3999]['h'] = 200;
check(NbaBacktest::run($changed, 20250)[1999]['margin'] === $rows[1999]['margin'], 'maçın kendi sonucu tahminine sızmaz');

// Kayıt
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$store = new PredictionStore($db);
$version = (int) $store->version('basketball')['id'];
check($store->parameters($version) == NbaModel::DEFAULTS && count($store->evaluations($version)) === 2, 'veritabanındaki sabitler koddakilerle aynı');
$read = static fn (array $list): array => NbaReader::games($json($list))[0];
$import = new NbaImporter($db);
check(str_contains($import->import($read([$game(10, '2025-01-05', 1, 2, 120, 118), $game(11, '2025-01-07', 1, 2), $game(12, '2025-01-09', 3, 16)]), 2024), '3 yeni kayıt, 0 güncelleme, 1 yeni sonuç'), 'aynı takımlar bir sezonda birkaç kez oynar');
check(str_contains($import->import($read([$game(10, '2025-01-05', 1, 2), $game(11, '2025-02-20', 1, 2), $game(12, '2025-01-09', 3, 16, 99, 101)]), 2024), '0 yeni kayıt, 2 güncelleme, 1 yeni sonuç'), 'ertelenen maç aynı kayıtta kalır, sonuç geri alınmaz');
$service = new BasketballService($db);
$seasonId = (int) $service->seasons()[0]['id'];
$table = $service->standings($seasonId);
check($table['Doğu'][0]['name'] === 'Takım 1' && $table['Batı'][0]['name'] === 'Takım 16' && (int) $table['Batı'][0]['won'] === 1, 'konferans sıralaması');
check($service->teamStats((int) $table['Doğu'][0]['id'], $seasonId)['home'] === ['played' => 1, 'won' => 1, 'scored' => 120.0, 'conceded' => 118.0], 'takım özeti');

// İndirme: anahtar yoksa istek yok; anahtar yalnızca başlıkta gider
$fake = new class () extends Downloader {
    /** @var list<array{string, list<string>}> */
    public array $calls = [];
    /** @var callable(string): string */
    public $answer;

    public function get(string $url, array $headers = [], ?callable $enough = null): string
    {
        $this->calls[] = [$url, $headers];
        return ($this->answer)($url);
    }
};
ApiKeys::$directory = sys_get_temp_dir() . '/bet-anahtar-' . bin2hex(random_bytes(4));
mkdir(ApiKeys::$directory);
$sync = new SyncService($db, $fake, 0);
$nba = static fn (array $due): array => array_filter($due, static fn (array $f): bool => $f['source'] === NbaFiles::SOURCE);
check($nba($sync->due()) === [], 'anahtarsız NBA isteği yok');
ApiKeys::set(NbaFiles::SOURCE, 'deneme-anahtari-1234');
$file = ApiKeys::$directory . '/bet-anahtarlar.php';
check(ApiKeys::get(NbaFiles::SOURCE) === 'deneme-anahtari-1234' && (fileperms($file) & 0777) === 0600, 'anahtar dosyası yalnızca sahibine açık');
$due = $nba($sync->due());
$files = NbaFiles::season(2024);
check(count($due) === count($files) * 4 && end($files)['to'] === '2025-06-30', 'dört sezonun bütün günleri sırada');
$db->run('UPDATE data_files SET imported_at = NULL');
$db->run("UPDATE data_sources SET is_active = (code <> 'iddaa')");
foreach (array_diff_key($sync->due(), $due) as $key => $f) { // Futbol dosyaları alınmış sayılsın.
    $db->run('INSERT INTO data_files (file_key, data_source_id, imported_at) SELECT ?, id, ? FROM data_sources WHERE code = ?', [$key, utc_now(), $f['source']]);
}
$fake->answer = static fn (string $url): string => str_contains($url, 'cursor=5') ? $json([$game(901, '2025-03-02', 5, 6, 100, 99)]) : $json([$game(900, '2025-03-01', 5, 6, 100, 98)], 5);
$first = $sync->next();
check($first['ok'] && count($fake->calls) === 2 && $fake->calls[1][1] === ['Authorization: deneme-anahtari-1234'] && !str_contains($fake->calls[0][0], 'deneme'), 'sonraki sayfa da alınır');
$fake->answer = static fn (string $url): string => $json([]);
for ($i = 0; !$sync->next()['done']; $i++) {
    check($i < 200, 'indirme biter');
}
check($nba($sync->due()) === [] && $sync->failures() === [], 'güncelken NBA isteği gitmez');
$closed = $db->value("SELECT COUNT(*) FROM data_files WHERE file_key LIKE 'nba-%'");
$db->run("UPDATE data_files SET imported_at = '2000-01-01' WHERE file_key LIKE 'nba-%'");
check(count($nba($sync->due())) === (int) $closed, 'maçlar oynanmadan alınan günler yeniden istenir');
check(str_contains(json_encode($db->rows('SELECT * FROM api_request_logs')), 'deneme') === false, 'anahtar günlüğe yazılmaz');
$paced = new SyncService($db, $fake, 3);
$before = count($fake->calls);
$step = $paced->next();
check($step['wait'] > 5 && $step['wait'] <= 13 && count($fake->calls) === $before, 'dakikada beş istek sınırı için beklenir');
$fake->answer = static fn (string $url): string => throw new DownloadError('Kaynak, API anahtarını kabul etmedi.', 'HTTP_401', 401);
check($sync->checkKey(NbaFiles::SOURCE, 'yanlis') === 'Kaynak, API anahtarını kabul etmedi.' && $nba($sync->due()) === [], 'geçersiz anahtarla istek sürmez');

// Tahmin
wipe($db);
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$db->run("INSERT INTO users (username, password_hash, created_at) VALUES ('test', 'x', ?)", [utc_now()]);
$user = (int) $db->pdo->lastInsertId();
$today = new DateTimeImmutable(NbaFiles::today());
$date = static fn (int $days): string => $today->modify(sprintf('%+d days', $days))->format('Y-m-d');
$current = DataFiles::currentSeason();
$past = [];
for ($i = 0; $i < 400; $i++) {
    $m = $matches[$i];
    $past["{$m['day']}-{$m['home']}-{$m['away']}"] = $game(1000 + $i, $date(-70 + intdiv($i, 8)), $m['home'], $m['away'], $m['h'], $m['a']);
}
$analysis = new BasketballAnalysis($db);
$service = new BasketballService($db);
$import = new NbaImporter($db);
$import->import($read([$game(1, $date(3), 1, 2), $game(2, $date(3), 3, 4), $game(3, $date(2), 2, 9), $game(4, $date(0), 5, 6, null, null, ['datetime' => gmdate('Y-m-d\TH:i:s\Z', time() - 600)])]), $current);
check(str_contains($analysis->run($user, $date(3), 0)['problems'][0], 'yeterli geçmiş sonuç yok') && (int) $db->value('SELECT COUNT(*) FROM predictions') === 0, 'sonuç azken tahmin yok');
$import->import($read(array_values($past)), $current);
check($service->matchDays($date(1), $date(9)) === [$date(2) => 1, $date(3) => 2], 'maç geceleri');
$import->import($read([$game(5, $date(-60), 1, 7)]), $current); // Hiç oynanmamış eski maç güveni düşürmez
$result = $analysis->run($user, $date(3), 60);
check($result['matches'] === 2 && $result['saved'] === 2 && $result['problems'] === [], 'iki maç analiz edilir');
$predictions = $service->dayPredictions($date(3));
$first = array_values($predictions)[0];
$f = $first['features'];
check($f['missing_results'] === 0, 'eski oynanmamış maç eksik sayılmaz');
check($f['tired'] === [false, true] && $near($f['rest'], 2.6) && $near($f['margin'], ($f['margins']['points'] + $f['margins']['elo']) / 2), 'dün oynayacak takım programdan bilinir');
$rows = $db->rows('SELECT k.code AS market, s.code, p.line_value, p.probability, p.fair_odds FROM predictions p JOIN market_selections s ON s.id = p.market_selection_id JOIN markets k ON k.id = s.market_id WHERE p.match_id = ? ORDER BY p.id', [$first['id']]);
check(count($rows) === 14 && $near((float) $rows[0]['probability'], $f['home_win'], 1e-6), 'kazanan, üç handikap ve üç toplam çizgisi');
for ($i = 0; $i < 14; $i += 2) {
    check($near($rows[$i]['probability'] + $rows[$i + 1]['probability'], 1, 1e-6) && $near($rows[$i]['probability'] * $rows[$i]['fair_odds'], 1, 1e-3), 'iki taraf 1 eder, adil oran tutar');
}
check($analysis->run($user, $date(3), 60)['saved'] === 0, 'aynı tahmin yeniden yazılmaz');
check((int) $db->value('SELECT COUNT(*) FROM score_predictions') === count($predictions) && array_all($predictions, static fn (array $p): bool => ($p['score']['home'] > $p['score']['away']) === ($p['features']['margin'] >= 0)), 'skor tahmini de kaydedilir');
$started = $analysis->run($user, $date(0), 0);
check($started['started'] === 1 && $started['matches'] === 0, 'başlamış maça tahmin yazılmaz');
$db->run("UPDATE matches SET status = 'finished', home_score = 120, away_score = 100 WHERE id = ?", [$first['id']]);
$summary = $service->summary();
check($summary['played'] === 1 && $near($summary['margin_error'], abs($f['margin'] - 20)) && $service->history(true, 1)['rows'][0]['id'] === $first['id'], 'sonuçlanan tahmin özeti');
unlink($file);
rmdir(ApiKeys::$directory);
wipe($db);
echo "Tüm basketbol testleri geçti.\n";
