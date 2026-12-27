<?php
declare(strict_types=1);

/** Skor tahminleri: seçim, uydurma, kayıt ve karşılaştırma. Veriler uydurmadır. */
require __DIR__ . '/ortak.php';

use App\Core\Migrator;
use App\Football\DataFiles;
use App\Football\MatchData;
use App\Football\MatchImporter;
use App\Prediction\NbaModel;
use App\Prediction\ScoreMatrix;
use App\Services\PredictionStore;
use App\Services\ScoreService;

$near = static fn (float $a, float $b, float $e = 1e-6): bool => abs($a - $b) < $e;

// Uydurma: istenen olasılıklar çıkar, aynı gruptaki skorların oranı değişmez
$plain = new ScoreMatrix(1.5, 1.1);
$fitted = $plain->fitted([0.6, 0.22, 0.18], 0.55, 2.5);
[$h, $d, $a] = $fitted->outcomes();
check($near($h, 0.6) && $near($d, 0.22) && $near($a, 0.18) && $near($fitted->over(2.5), 0.55) && $near(array_sum($fitted->top(200)), 1), 'skorlar maç sonucu ve toplam golle uyuşur');
$ratio = static fn (ScoreMatrix $m): float => $m->top(200)['2-1'] / $m->top(200)['3-1'];
check($near($ratio($plain), $ratio($fitted)) && $near($plain->fitted($plain->outcomes(), $plain->over(2.5), 2.5)->top(1)['1-1'] ?? 0.0, $plain->top(1)['1-1'] ?? 0.0), 'grup içi oranlar korunur');

// Seçim: en olası skor 1-1 olsa da favorinin içinden seçilir
$score = ScoreService::football($plain, $plain->outcomes(), [1.5, 1.1]);
check(array_key_first($plain->top(1)) === '1-1' && $score['home'] === 1 && $score['away'] === 0 && $near($score['probability'], $plain->top(200)['1-0']) && count($score['scores']) === 40, 'ev sahibi favoriyken 1-0');
check(array_slice(ScoreService::football($fitted, [0.2, 0.5, 0.3], [1.5, 1.1]), 0, 2) === ['home' => 1, 'away' => 1], 'beraberlik favoriyken beraberlik skoru');
$p = ['points' => [113.6, 114.4], 'margin' => -0.8, 'sd_margin' => 14.4, 'sd_total' => 18.7];
check(array_slice(ScoreService::basketball($p), 0, 2) === ['home' => 114, 'away' => 115] && array_slice(ScoreService::basketball(['points' => [94.2, 87.6], 'margin' => 6.6] + $p), 0, 2) === ['home' => 94, 'away' => 88], 'basketbolda beraberlik olmaz');
// Rastgele denemeyle: fark ve toplam hatalarından iki takımın hatası
mt_srand(3);
$u = static fn (): float => mt_rand(1, mt_getrandmax()) / mt_getrandmax();
for ($i = $hit = 0; $i < 200000; $i++) {
    [$r, $t] = [sqrt(-2 * log($u())), 2 * M_PI * $u()];
    $hit += (int) (abs(14.4 * $r * cos($t)) + abs(18.7 * $r * sin($t)) <= 11);
}
check($near(NbaModel::near(14.4, 18.7), $hit / 200000, 0.004), 'beş sayı yakınlık olasılığı: ' . NbaModel::near(14.4, 18.7));

// Kayıt
wipe($db);
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$db->run("INSERT INTO users (username, password_hash, created_at) VALUES ('deneme', 'x', ?)", [utc_now()]);
$user = (int) $db->pdo->lastInsertId();
$names = array_keys((require APP_ROOT . '/app/Data/football_teams.php')['E0']);
$year = DataFiles::currentSeason();
$import = static fn (int $i, int $days, ?int $h = null, ?int $a = null) => (new MatchImporter($db))->import([new MatchData(1, $names[$i], $names[$i + 1], gmdate('Y-m-d', time() + $days * 86400), null, true, $h, $a)], 'openfootball', 'E0', $year);
$id = static fn (int $i): int => (int) $db->value('SELECT m.id FROM matches m JOIN teams t ON t.id = m.home_team_id ORDER BY m.id LIMIT 1 OFFSET ' . $i);
$service = new ScoreService($db);
check($service->report('football', 0) === null && ScoreService::attach($db, []) === [], 'kayıt yokken boş');
foreach ([[0, 0, 0], [2, 0, 0], [4, 1, 0]] as [$i, $h, $a]) { // önceki sonuçlar: en sık skor 0-0, ortalama 0,33 - 0
    $import($i, -5, $h, $a);
}
$import(6, 1);
$import(8, 1);
$store = new PredictionStore($db);
$version = $store->version('football');
$open = static fn (): int => $store->open($user, (int) $version['sport_id'], gmdate('Y-m-d'), []);
$guess = static fn (int $h, int $a, float $p, array $scores): array => ['home' => $h, 'away' => $a, 'probability' => $p, 'expected' => [1.6, 1.0], 'scores' => $scores];
$service->save($open(), (int) $version['id'], $id(3), $guess(1, 0, 0.12, ['1-1' => 0.13, '1-0' => 0.12]));
$service->save($open(), (int) $version['id'], $id(3), $guess(1, 0, 0.12, ['1-1' => 0.13, '1-0' => 0.12]));
check((int) $db->value('SELECT COUNT(*) FROM score_predictions') === 1, 'aynı tahmin yeniden yazılmaz');
$service->save($open(), (int) $version['id'], $id(3), $guess(2, 1, 0.10, ['1-1' => 0.12, '2-1' => 0.10]));
$service->save($open(), (int) $version['id'], $id(4), $guess(1, 0, 0.11, ['1-1' => 0.13, '1-0' => 0.11]));
$rows = ScoreService::attach($db, [['id' => $id(3)], ['id' => $id(0)]]);
check((int) $db->value('SELECT COUNT(*) FROM score_predictions') === 3 && $rows[0]['score'] === ['home' => 2, 'away' => 1, 'probability' => 0.1, 'scores' => ['1-1' => 0.12, '2-1' => 0.1]] && $rows[1]['score'] === null, 'değişen tahmin yeni kayıt, son kayıt okunur');

// Karşılaştırma: biri tam tuttu, biri ev sahibi yerine deplasman
$import(6, 1, 2, 1);
$import(8, 1, 0, 2);
$r = $service->report('football', 0);
check($r['count'] === 2 && $r['hits'] === 1 && $near($r['expected'], 0.21) && $r['winners'] === 1 && $r['base'] === '0 - 0' && $r['base_hits'] === 0, 'isabet sayıları');
// Hatalar: (0,4 + 0) / 2 ve (1,6 + 1) / 2; ortalama 0,75. Kıyas: (1,667 + 1) / 2 ve (0,333 + 2) / 2; ortalama 1,25
check($near($r['error'], 0.75) && $near($r['base_error'], 1.25), 'gol hatası');
// 2-1: ln(0,10) - ln(0,3 / 18); 0-2 listede yok: ln(0,0005) - ln(0,3 / 18)
check($near($r['test']['mean'], (log(0.10) + log(0.0005)) / 2 - log(0.3 / 18)), 'skor olasılığı karşılaştırması');
wipe($db);
echo "Tüm skor testleri geçti.\n";
