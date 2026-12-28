<?php
declare(strict_types=1);

/** Futbol tahmin motoru: matematik, bilgi sızıntısı ve kayıt kuralları. Takımlar ve sonuçlar uydurmadır. */
require __DIR__ . '/ortak.php';

use App\Analytics\FootballBacktest;
use App\Core\Migrator;
use App\Football\DataFiles;
use App\Football\MatchData;
use App\Football\MatchImporter;
use App\Prediction\EloModel;
use App\Prediction\FootballPredictor;
use App\Prediction\GoalModel;
use App\Prediction\ScoreMatrix;
use App\Services\FootballAnalysis;
use App\Services\FootballService;
use App\Services\PredictionService;
use App\Services\TeamForm;

$near = static fn (float $a, float $b, float $tolerance = 1e-6): bool => abs($a - $b) <= $tolerance;

// Skor matrisi, elle hesaplanabilen değerlerle
$matrix = new ScoreMatrix(1.5, 1.1);
check($near(array_sum($matrix->outcomes()), 1) && $near($matrix->over(2.5), 1 - exp(-2.6) * (1 + 2.6 + 2.6 ** 2 / 2)), 'Poisson olasılıkları');
check($near($matrix->top(200)['0-0'], exp(-2.6)) && $near($matrix->top(200)['2-1'], exp(-2.6) * 1.5 ** 2 / 2 * 1.1), 'Poisson skorları');
$corrected = new ScoreMatrix(1.5, 1.1, -0.1);
check($near(array_sum($corrected->outcomes()), 1) && $near($corrected->top(200)['0-0'], exp(-2.6) * (1 + 1.65 * 0.1)) && $near($corrected->over(2.5), $matrix->over(2.5)), 'Dixon-Coles düşük skorları kaydırır, toplamı bozmaz');
check($corrected->outcomes()[1] > $matrix->outcomes()[1], 'eksi rho beraberliği artırır');

// Bilinen güçlerden üretilmiş uydurma lig: 12 takım, 3 sezon, her sezon çift devreli
mt_srand(7);
$draw = static function (float $mean): int {
    for ($k = 0, $p = mt_rand() / mt_getrandmax(), $limit = exp(-$mean); $p > $limit; $k++) {
        $p *= mt_rand() / mt_getrandmax();
    }
    return $k;
};
$year = DataFiles::currentSeason();
$today = intdiv(time(), 86400);
$matches = [];
foreach ([2, 1, 0] as $ago) {
    $pairs = [];
    for ($h = 1; $h <= 12; $h++) {
        for ($a = 1; $a <= 12; $a++) {
            if ($h !== $a) {
                $pairs[] = [$h, $a];
            }
        }
    }
    shuffle($pairs);
    foreach ($pairs as $i => [$h, $a]) {
        $strength = static fn (int $t): float => 0.6 + 0.08 * $t;
        $matches[] = ['day' => $today - 1 - $ago * 200 - intdiv(131 - $i, 6) * 5, 'season' => $year - $ago, 'home' => $h, 'away' => $a,
            'h' => $draw(1.5 * $strength($h) / $strength($a)), 'a' => $draw(1.2 * $strength($a) / $strength($h))];
    }
}
$predictor = new FootballPredictor($matches, $today, $year);
$strong = $predictor->predict(12, 1);
$weak = $predictor->predict(1, 12);
check($near(array_sum($strong['result']), 1, 1e-9) && $strong['result'][0] > 0.6 && $weak['result'][2] > 0.5 && $strong['goals'][0] > 2 * $strong['goals'][1], 'güçlü takım öne çıkar');
check($strong['elo'][0] > $strong['elo'][1] + 100 && $strong['attack'][0] > 1.1 && $strong['defence'][0] < 0.95, 'güç değerleri doğru yönde');
$mix = $strong['models'];
check($near($strong['result'][0], ($mix['dixon_coles']['result'][0] + $mix['elo']['result'][0]) / 2) && $near($strong['over'], $mix['dixon_coles']['over']) && $mix['elo']['over'] === null, 'birleştirme ağırlıkları');
check((new GoalModel([], $today, FootballPredictor::DEFAULTS, []))->goals(1, 2) === [1.0, 1.0] && (new EloModel([], FootballPredictor::DEFAULTS))->rating(5) === 1500.0, 'veri yokken hata vermez');
$promoted = $predictor->predict(99, 6);
check($promoted['attack'][0] === 0.8 && $promoted['elo'][0] === 1400.0, 'ligde yeni takım çıkan takım ortalamasından başlar');

// Sızıntı: gelecekteki sonuçlar değişince geçmiş tahmin değişmemeli
$split = 200;
$before = FootballBacktest::run($matches, $year - 1, $year - 1);
$changed = $matches;
foreach ($changed as $i => $m) {
    if ($m['day'] >= $matches[$split]['day']) {
        $changed[$i]['h'] = 9;
    }
}
$after = FootballBacktest::run($changed, $year - 1, $year - 1);
$compared = 0;
foreach ($before as $i => $row) {
    if ($row['match']['day'] <= $matches[$split]['day']) {
        check($row['prediction'] === $after[$i]['prediction'], 'geçmiş tahmin gelecekten etkilenmez');
        $compared++;
    }
}
check($compared > 30 && end($before)['prediction'] !== end($after)['prediction'], 'sızıntı testi iki yönde çalışır');
$score = FootballBacktest::score([[[0.5, 0.3, 0.2], 0], [[0.2, 0.2, 0.6], 1]]);
check($near($score['brier'], (0.38 + 1.04) / 2) && $near($score['log_loss'], -(log(0.5) + log(0.2)) / 2) && $score['calibration'][0]['count'] === 3, 'Brier, Log Loss ve kalibrasyon');
$form = TeamForm::of([['day' => 1, 'season' => 1, 'home' => 1, 'away' => 2, 'h' => 2, 'a' => 0], ['day' => 5, 'season' => 1, 'home' => 2, 'away' => 1, 'h' => 1, 'a' => 1]], 1, true, 9);
check($form['last5'] === ['played' => 2, 'points' => 2.0, 'scored' => 1.5, 'conceded' => 0.5] && $form['venue']['played'] === 1 && $form['rest_days'] === 4, 'form özeti');

// Veritabanı kayıtları
wipe($db);
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$db->run("INSERT INTO users (username, password_hash, created_at) VALUES ('deneme', 'x', ?)", [utc_now()]);
$user = (int) $db->pdo->lastInsertId();
$store = new App\Services\PredictionStore($db);
$stored = $store->parameters((int) $store->version('football')['id']);
ksort($stored);
$defaults = FootballPredictor::DEFAULTS;
ksort($defaults);
check($stored === $defaults, 'veritabanındaki sabitler koddakilerle aynı');

$names = array_keys((require APP_ROOT . '/app/Data/football_teams.php')['E0']);
$date = static fn (int $day): string => gmdate('Y-m-d', $day * 86400);
$import = static fn (array $rows, int $season): string => (new MatchImporter($db))->import($rows, 'openfootball', 'E0', $season);
$analysis = new FootballAnalysis($db);
$filters = ['market' => '', 'min_probability' => 0.5];
$day = $date($today + 3);
$import([new MatchData(30, $names[11], $names[0], $day, "$day 15:00:00", true), new MatchData(30, $names[3], $names[4], $day, "$day 17:00:00", true),
    new MatchData(30, $names[12], $names[13], $day, "$day 17:00:00", true),
    new MatchData(29, $names[5], $names[6], $date($today), gmdate('Y-m-d H:i:s', time() - 60), true)], $year);
$result = $analysis->run($user, $day, ['E0'], $filters);
check($result['matches'] === 0 && str_contains($result['problems'][0], 'yeterli geçmiş sonuç yok') && (int) $db->value('SELECT COUNT(*) FROM predictions') === 0, 'veri yetersizse tahmin üretilmez');
foreach ([$year - 2, $year - 1, $year] as $season) {
    $rows = array_filter($matches, static fn (array $m): bool => $m['season'] === $season && !($season === $year && in_array([$m['home'], $m['away']], [[12, 1], [4, 5], [6, 7]], true)));
    $import(array_values(array_map(static fn (array $m): MatchData => new MatchData(1, $names[$m['home'] - 1], $names[$m['away'] - 1], $date($m['day']), null, true, $m['h'], $m['a']), $rows)), $season);
}
$result = $analysis->run($user, $day, ['E0', 'D1'], $filters);
check($result['matches'] === 2 && $result['saved'] === 2 && str_contains($result['problems'][0], 'yeterli maçı yok'), 'iki maç kaydedilir, tanınmayan takımlar atlanır');
check((int) $db->value('SELECT COUNT(*) FROM predictions') === 14 && (int) $db->value('SELECT COUNT(*) FROM prediction_features') === 2, 'maç başına yedi seçenek ve bir dayanak');
$service = new PredictionService($db);
$row = $service->day($day, ['E0'])[0];
check($near($row['p_home'] + $row['p_draw'] + $row['p_away'], 1, 3e-8) && $near($row['p_over'] + $row['p_under'], 1, 3e-8) && $row['p_home'] > 0.6, 'olasılıklar tutarlı');
check($near((float) $db->value('SELECT MAX(ABS(fair_odds * probability - 1)) FROM predictions'), 0, 1e-3), 'adil oran 1 / olasılık');
check((int) $db->value('SELECT COUNT(*) FROM predictions WHERE passed_filters <> (probability >= 0.5)') === 0, 'filtre işareti');
check($analysis->run($user, $day, ['E0'], $filters)['saved'] === 0 && (int) $db->value('SELECT COUNT(*) FROM predictions') === 14, 'aynı tahmin yeniden kaydedilmez');
check((int) $db->value('SELECT COUNT(*) FROM score_predictions') === 2 && $row['score']['home'] > $row['score']['away'] && $service->match((int) $row['id'])['score'] === $row['score'], 'skor tahmini de bir kez kaydedilir ve favoriyle uyuşur');
$result = $analysis->run($user, $date($today), ['E0'], $filters);
check($result['started'] === 1 && $result['matches'] === 0, 'başlamış maça tahmin yazılmaz');

$old = (float) $row['p_home'];
$import([new MatchData(28, $names[11], $names[1], $date($today - 1), null, true, 0, 5)], $year + 0);
$db->run("UPDATE matches SET home_score_regular = 0, away_score_regular = 6 WHERE match_date >= ? AND status = 'finished' AND home_team_id = (SELECT home_team_id FROM (SELECT home_team_id FROM matches WHERE id = ?) q)", [$date($today - 60), $row['id']]);
check($analysis->run($user, $day, ['E0'], $filters)['saved'] >= 1 && (int) $db->value('SELECT COUNT(*) FROM predictions WHERE match_id = ?', [$row['id']]) === 14, 'yeni bilgiyle yeni kayıt eklenir, eskisi kalır');
$row = $service->day($day, ['E0'])[0];
check((float) $row['p_home'] < $old && count($service->history(null, false, 1)['rows']) === 2, 'listede son tahmin gösterilir');
$detail = $service->match((int) $row['id']);
check($detail['features']['missing_results'] >= 0 && $detail['features']['teams'][0]['last5']['played'] === 5 && $detail['source']['sources'] === 'openfootball', 'tahminin dayanağı saklanır');

$import([new MatchData(30, $names[11], $names[0], $day, "$day 15:00:00", true, 3, 0)], $year);
$summary = $service->summary('E0');
$done = $service->history('E0', true, 1)['rows'];
check($summary['played'] === 1 && count($done) === 1 && PredictionService::outcome($done[0]) === ['home', 'over', 'no'] && $service->summary('D1')['played'] === 0, 'sonuçlanan tahmin');
check(count($store->evaluations((int) $store->version('football')['id'])) === 2 && (new FootballService($db))->matchDays($date($today + 1), $date($today + 9)) === [$day => 2], 'test sonuçları ve maç günleri');
wipe($db);
echo "Tüm tahmin testleri geçti.\n";
