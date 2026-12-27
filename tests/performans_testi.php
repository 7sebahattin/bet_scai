<?php
declare(strict_types=1);

/** Tahminlerin sonuçlandırılması, başarı ölçüleri ve model araması. Takımların sonuçları uydurmadır, yalnızca testte kullanılır. */
require __DIR__ . '/ortak.php';

use App\Analytics\FootballBacktest;
use App\Analytics\FootballSearch;
use App\Analytics\NbaSearch;
use App\Analytics\Paired;
use App\Core\Migrator;
use App\Football\DataFiles;
use App\Football\MatchData;
use App\Football\MatchImporter;
use App\Odds\OddsBook;
use App\Prediction\FootballPredictor;
use App\Prediction\NbaModel;
use App\Services\Automation;
use App\Services\BetService;
use App\Services\LearningService;
use App\Services\PerformanceService;
use App\Services\PredictionStore;
use App\Services\ResultService;

$near = static fn (float $a, float $b, float $e = 1e-6): bool => abs($a - $b) < $e;

// Eşli karşılaştırma: ortalama 0.2, standart hata 0.1 / sqrt(4) x ...
$t = Paired::test([0.1, 0.3, 0.1, 0.3]);
check($near($t['mean'], 0.2) && $near($t['error'], 1.96 * sqrt(0.04 / 3 / 4)) && $near($t['p'], 0.000532, 1e-5), 'eşli test');
check(Paired::test([1.0]) === null && Paired::test([0.0, 0.0])['p'] === 1.0, 'eşli testin sınırları');

// Uydurma lig: güçleri bilinen 16 takım, üç yıl
mt_srand(11);
$draw = static function (float $mean): int {
    for ($k = 0, $p = mt_rand() / mt_getrandmax(), $limit = exp(-$mean); $p > $limit; $k++) {
        $p *= mt_rand() / mt_getrandmax();
    }
    return min(9, $k);
};
$today = intdiv(time(), 86400);
$year = DataFiles::currentSeason();
$games = [];
foreach ([2, 1, 0] as $ago) {
    $pairs = [];
    for ($h = 1; $h <= 16; $h++) {
        for ($a = 1; $a <= 16; $a++) {
            if ($h !== $a) {
                $pairs[] = [$h, $a];
            }
        }
    }
    shuffle($pairs);
    foreach ($pairs as $i => [$h, $a]) {
        $strength = static fn (int $x): float => 0.6 + 0.05 * $x;
        $games[] = ['day' => $today - 1 - $ago * 250 - intdiv(239 - $i, 8) * 6, 'season' => $year - $ago, 'home' => $h, 'away' => $a, 'h' => $draw(1.5 * $strength($h) / $strength($a)), 'a' => $draw(1.2 * $strength($a) / $strength($h))];
    }
}
usort($games, static fn (array $x, array $y): int => $x['day'] <=> $y['day']);

// Seçim ve sınav dönemi
$space = new FootballSearch();
$split = $today - 100;
$score = $space->score($games, FootballPredictor::DEFAULTS, $today - 300, $split);
$changed = array_map(static fn (array $m): array => $m['day'] >= $split ? ['h' => 9] + $m : $m, $games);
check($score['count'] > 100 && $space->score($changed, FootballPredictor::DEFAULTS, $today - 300, $split) === $score, 'seçim puanı sınav dönemini görmez');
$rows = $space->compare($games, FootballPredictor::DEFAULTS, $space->change(FootballPredictor::DEFAULTS, 'elo_k', 1.3, true), $split, $today);
$direct = FootballBacktest::days($games, $split, $today, FootballPredictor::DEFAULTS);
check(count($rows) === count($direct) && $rows[0]['1X2']['old'] === $direct[0]['prediction']['result'] && $rows[9]['1X2']['new'] !== $rows[9]['1X2']['old'], 'iki sürüm aynı maçlarda sınanır');
check($space->change(FootballPredictor::DEFAULTS, 'weight_elo', 0.6, false) === null && $space->change(FootballPredictor::DEFAULTS, 'weight_elo', 0.2, false)['weight_dixon_coles'] === 0.3, 'ayar sınırları ve paylar');
$nba = [];
for ($i = 0; $i < 1500; $i++) {
    $h = mt_rand(1, 30);
    $nba[] = ['day' => $today - 300 + intdiv($i, 5), 'season' => $year, 'home' => $h, 'away' => $h % 30 + 1, 'h' => 110 + $h % 7 + mt_rand(-12, 12), 'a' => 109 + mt_rand(-12, 12)];
    $nba[$i]['a'] += (int) ($nba[$i]['h'] === $nba[$i]['a']);
}
$finished = (new NbaSearch())->finish($nba, NbaModel::DEFAULTS, $today - 200, $split);
$rows = (new NbaSearch())->compare($nba, NbaModel::DEFAULTS, $finished, $split, $today);
check($finished['sd_margin'] > 8 && $finished['sd_margin'] < 14 && $near(array_sum($rows[0]['TOTAL']['new']), 1) && $rows[0]['HANDICAP']['errors'][0] === $rows[0]['HANDICAP']['errors'][1], 'NBA tipik hatası seçim döneminden bulunur');

// Sonuçlandırma: elle hesaplanan değerler
wipe($db);
(new Migrator($db, __DIR__ . '/../database/migrations'))->migrate();
$db->run("INSERT INTO users (username, password_hash, created_at) VALUES ('deneme', 'x', ?)", [utc_now()]);
$user = (int) $db->pdo->lastInsertId();
$names = array_keys((require APP_ROOT . '/app/Data/football_teams.php')['E0']);
$date = static fn (int $day): string => gmdate('Y-m-d', $day * 86400);
$import = static fn (array $list, int $season): string => (new MatchImporter($db))->import($list, 'openfootball', 'E0', $season);
$soon = gmdate('Y-m-d H:i:s', time() + 5 * 3600);
$import([new MatchData(1, $names[0], $names[1], substr($soon, 0, 10), $soon, true), new MatchData(1, $names[2], $names[3], substr($soon, 0, 10), $soon, true)], $year);
[$m1, $m2] = array_map(intval(...), array_column($db->rows('SELECT id FROM matches ORDER BY id'), 'id'));
$store = new PredictionStore($db);
$version = $store->version('football');
$book = new OddsBook($db);
$predict = static function (int $match, array $p, float $over) use ($store, $version, $user): void {
    $session = $store->open($user, (int) $version['sport_id'], gmdate('Y-m-d'), []);
    $store->save($session, (int) $version['id'], $match, [['1X2:HOME', 0.0, $p[0]], ['1X2:DRAW', 0.0, $p[1]], ['1X2:AWAY', 0.0, $p[2]], ['TOTAL:OVER', 2.5, $over], ['TOTAL:UNDER', 2.5, 1 - $over]], 'medium', 0, '{}', '{}');
};
$predict($m1, [0.2, 0.2, 0.6], 0.5);
$predict($m1, [0.5, 0.3, 0.2], 0.6);
$predict($m2, [0.4, 0.3, 0.3], 0.5);
$book->save($m1, 'AVG', '1X2', 0, ['HOME' => 2.5, 'DRAW' => 3.0, 'AWAY' => 3.0], 'odds_api');
$book->attach($m1);
$bets = new BetService($db);
$bets->open($user, 1000, 10);
check($bets->add($bets->match($m1), '1X2:HOME', null, 2.5, 10, '') === null, 'bahis kaydı');
$book->save($m1, 'AVG', '1X2', 0, ['HOME' => 2.0, 'DRAW' => 4.0, 'AWAY' => 4.0], 'odds_api');
$results = new ResultService($db);
check($results->settle() === 0, 'bitmemiş maç sonuçlanmaz');
$import([new MatchData(1, $names[0], $names[1], substr($soon, 0, 10), $soon, true, 2, 0), new MatchData(1, $names[2], $names[3], substr($soon, 0, 10), $soon, true, 1, 3)], $year);
check($results->settle() === 2 && $results->settle() === 0 && (int) $db->value('SELECT COUNT(*) FROM prediction_results') === 10, 'yalnızca son tahmin, bir kez sonuçlanır');
$home = $db->row("SELECT r.* FROM prediction_results r JOIN predictions p ON p.id = r.prediction_id JOIN market_selections x ON x.id = p.market_selection_id WHERE p.match_id = ? AND x.code = 'HOME'", [$m1]);
check($home['outcome'] === 'won' && $near((float) $home['brier'], 0.25) && $near((float) $home['log_loss'], log(2)) && (float) $home['closing_odds'] === 2.0 && $near((float) $home['closing_probability'], 0.5) && $near((float) $home['market_brier'], 0.25), 'Brier, Log Loss ve maç öncesi son oran');
$bets->settle();
$report = (new PerformanceService($db))->report('football', 0);
$m = $report['markets']['1X2'];
check($report['matches'] === 2 && $m['count'] === 2 && $m['hits'] === 1 && $near($m['expected'], 0.9), 'tutan ve beklenen');
check($near($m['log_loss'], -(log(0.5) + log(0.3)) / 2) && $near($m['brier'], (0.25 + 0.09 + 0.04 + 0.16 + 0.09 + 0.49) / 2), 'üç seçenekli Log Loss ve Brier');
check($m['priced'] === 1 && $near($m['market_log_loss'], log(2)) && $near($m['base_log_loss'], log(3)), 'piyasa ve geçmiş ortalama kıyası');
check($report['markets']['TOTAL']['priced'] === 0 && $report['markets']['TOTAL']['hits'] === 1, 'oransız market piyasayla karşılaştırılmaz');
check($report['paper']['value']['count'] === 1 && $near($report['paper']['value']['profit'], 1.5) && $report['paper']['odds'][0]['from'] === 2, 'kâğıt üzerinde bahis, tahmin anındaki oranla');
$clv = $bets->closingValue();
check($clv['count'] === 1 && $near($clv['mean'], 0.25) && (float) $bets->bankroll()['balance'] === 1015.0, 'CLV; tahminler kasayı değiştirmez');
$db->run('UPDATE matches SET home_score = 0, home_score_regular = 0, fetched_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() + 60), $m1]);
$results->settle();
check($db->value('SELECT outcome FROM prediction_results WHERE id = ?', [$home['id']]) === 'lost', 'düzelen skor yeniden değerlendirilir');
check((new PerformanceService($db))->report('basketball', 30)['markets'] === [], 'NBA tahmini yokken boş rapor');

// Model araması
$learning = new LearningService($db);
check(str_contains((string) $learning->start('football'), 'Yeterli sonuç yok') && $learning->running() === null, 'az veriyle arama başlamaz');
$db->run('DELETE FROM bets WHERE match_id = ?', [$m2]);
foreach ([$year - 2, $year - 1, $year] as $season) {
    $import(array_values(array_map(static fn (array $g): MatchData => new MatchData(1, $names[$g['home'] + 3], $names[$g['away'] + 3], $date($g['day']), null, true, $g['h'], $g['a']), array_filter($games, static fn (array $g): bool => $g['season'] === $season))), $season);
}
$db->run("UPDATE leagues SET is_active = 0 WHERE code <> 'E0' AND sport_id = ?", [$version['sport_id']]);
// Etkin sürüme bilerek kötü ayar verilir; arama bunu düzeltmeli
$db->run("UPDATE model_parameters SET param_value = 60 WHERE param_key = 'elo_k' AND model_version_id = ?", [$version['id']]);
check(($message = $learning->start('football')) === null, 'arama başlar: ' . $message);
check($learning->start('football') === 'Bir arama zaten sürüyor.', 'ikinci arama başlamaz');
$steps = 0;
$progress = 0.0;
do {
    $step = $learning->advance(0);
    check($step['progress'] >= $progress && !$step['busy'], 'ilerleme geri gitmez');
    $progress = $step['progress'];
} while (!$step['done'] && ++$steps < 40);
check($step['done'] && $steps >= 7 && $learning->running() === null, 'arama adım adım biter');
$last = $learning->last('football');
$candidate = $learning->versions('football')[0];
check($candidate['version'] === '1.1' && $candidate['parameters']['elo_k'] === 45.0 && (int) $last['candidate_version_id'] === (int) $candidate['id'], 'kötü ayar düzelir');
check(isset($candidate['tests']['1X2']['calibration']['old_log_loss'], $candidate['tests']['TOTAL']['calibration']['bins']) && $candidate['overall']['baseline'] === '1.0', 'sınav sonuçları kaydedilir');
check((int) $store->version('football')['id'] === (int) $version['id'], 'etkin sürüm kendiliğinden değişmez');
check(str_contains((string) $learning->start('football'), 'Son aramadan beri 0 yeni sonuç'), 'aynı maçlarla yeniden aranmaz');
$db->run("UPDATE model_versions SET status = 'candidate' WHERE id = ?", [$candidate['id']]);
check($learning->approve((int) $candidate['id'], $user) && (int) $store->version('football')['id'] === (int) $candidate['id'] && (int) $db->value("SELECT COUNT(*) FROM model_versions WHERE sport_id = ? AND status = 'active'", [$version['sport_id']]) === 1, 'onaylanan sürüm etkinleşir');
check($learning->approve((int) $version['id'], $user) && (int) $store->version('football')['id'] === (int) $version['id'], 'önceki sürüme dönülür');
$db->run("UPDATE model_versions SET status = 'candidate', approved_at = NULL WHERE id = ?", [$candidate['id']]);
check($learning->reject((int) $candidate['id']) && !$learning->reject((int) $candidate['id']) && !$learning->approve((int) $candidate['id'], $user) && !$learning->approve(999, $user), 'elenen sürüm etkinleştirilemez');
check((float) $db->value("SELECT e.brier FROM model_evaluations e JOIN model_versions v ON v.id = e.model_version_id JOIN markets k ON k.id = e.market_id WHERE v.name LIKE 'NBA%' AND k.code = 'HANDICAP'") > 0.44, 'NBA Brier tanımı futbolla aynı');

// Kendiliğinden analiz
$before = (int) $db->value('SELECT COUNT(*) FROM analysis_sessions');
$import([new MatchData(2, $names[5], $names[0], substr($soon, 0, 10), $soon, true), new MatchData(2, $names[10], $names[11], substr($soon, 0, 10), $soon, true)], $year + 1);
$db->run("UPDATE matches SET status = 'scheduled', home_score_regular = NULL, away_score_regular = NULL WHERE kickoff_at > ? AND home_team_id IN (SELECT id FROM teams WHERE name = ?)", [utc_now(), $names[10]]);
Automation::process($db);
$count = (int) $db->value('SELECT COUNT(*) FROM analysis_sessions');
check($count === $before + 1 && (int) $db->value('SELECT COUNT(*) FROM predictions WHERE analysis_session_id = (SELECT MAX(id) FROM analysis_sessions)') === 5, 'yaklaşan maç kendiliğinden analiz edilir, verisi az olan atlanır');
Automation::process($db);
check((int) $db->value('SELECT COUNT(*) FROM analysis_sessions') === $count, 'üç saat dolmadan yeniden analiz edilmez');
wipe($db);
echo "Tüm performans testleri geçti.\n";
