<?php
declare(strict_types=1);

/** Laboratuvar testi ve yerel önizleme için uydurma sezon ve oran geçmişi. */

use App\Core\Database;

/**
 * Gerçek olasılığı bilinen maçlar yazar. Kapanış oranı gerçeğin kendisidir, Pinnacle'ın önceki oranı ona yakındır, 1xBet'inki daha dağınıktır; bu yüzden ara sıra gerçekten yüksek oran verir.
 */
function fill_archive(Database $db, int $count): void
{
    mt_srand(7);
    $random = static fn (): float => mt_rand(1, 999_999) / 1_000_000;
    $normal = static fn (): float => sqrt(-2 * log($random())) * cos(2 * M_PI * $random());
    $league = (int) $db->value("SELECT id FROM leagues WHERE code = 'SP1'");
    $sport = (int) $db->value("SELECT id FROM sports WHERE code = 'football'");
    $source = (int) $db->value("SELECT id FROM data_sources WHERE code = 'openfootball'");
    $seasons = [];
    foreach ([2025, 2026] as $year) {
        $db->run('INSERT IGNORE INTO seasons (league_id, label, starts_on, ends_on) VALUES (?, ?, ?, ?)', [$league, sprintf('%d/%02d', $year, $year % 100 + 1), "$year-08-01", ($year + 1) . '-06-30']);
        $seasons[$year] = (int) $db->value('SELECT id FROM seasons WHERE league_id = ? AND label LIKE ?', [$league, "$year%"]);
    }
    $teams = [];
    for ($i = 0; $i < 40; $i++) {
        $db->run('INSERT INTO teams (sport_id, name, normalized_name, country) VALUES (?, ?, ?, ?)', [$sport, "Takım $i", "takim $i", 'İspanya']);
        $teams[] = (int) $db->pdo->lastInsertId();
    }
    $market = array_map(intval(...), array_column($db->rows('SELECT code, id FROM markets WHERE sport_id = ?', [$sport]), 'id', 'code'));
    $book = array_map(intval(...), array_column($db->rows('SELECT code, id FROM bookmakers'), 'id', 'code'));
    $day = strtotime('2026-01-14 18:00:00 UTC');
    $quote = static fn (array $p, float $margin): string => implode('|', array_map(static fn (float $x): string => number_format(max(1.02, 1 / ($x * (1 + $margin))), 3, '.', ''), $p));
    $shift = static fn (float $p, float $by): float => 1 / (1 + exp(-(log($p / (1 - $p)) + $by)));
    $db->transaction(static function () use ($db, $count, $random, $normal, $seasons, $teams, $market, $book, $day, $quote, $shift, $source): void {
        for ($i = 0; $i < $count; $i++) {
            // Haziran ve temmuzda maç yok
            $start = $day + intdiv($i, 5) * 86400;
            $start += $start >= strtotime('2026-05-25 UTC') ? 75 * 86400 : 0;
            [$home, $away] = [$teams[$i % 40], $teams[($i + 1 + intdiv($i, 40) * 2 % 38) % 40]];
            $yes = $shift(0.52, 0.35 * $normal());
            $both = $random() < $yes;
            [$h, $a] = $both ? [mt_rand(1, 3), mt_rand(1, 2)] : (mt_rand(0, 1) === 1 ? [mt_rand(0, 3), 0] : [0, mt_rand(0, 2)]);
            $year = $start < strtotime('2026-08-01 UTC') ? 2025 : 2026;
            $db->run("INSERT INTO matches (season_id, round, home_team_id, away_team_id, match_date, kickoff_at, status, home_score, away_score, home_score_regular, away_score_regular, data_source_id, fetched_at) VALUES (?, ?, ?, ?, ?, ?, 'finished', ?, ?, ?, ?, ?, ?)",
                [$seasons[$year], intdiv($i, 20) + 1, $home, $away, gmdate('Y-m-d', $start), gmdate('Y-m-d H:i:s', $start), $h, $a, $h, $a, $source, utc_now()]);
            $match = (int) $db->pdo->lastInsertId();
            $db->run('INSERT INTO odds_archive (match_id, external_id, starts_at, step) VALUES (?, ?, ?, 1)', [$match, "ornek$i", gmdate('Y-m-d H:i:s', $start)]);
            $early = $shift($yes, 0.1 * $normal());
            foreach (['pinnacle' => [$early, 0.03, $yes], 'onexbet' => [$shift($yes, 0.2 * $normal()), 0.045, $yes], 'tipico' => [$shift($early, 0.05 * $normal()), 0.06, $yes], 'bet365' => [$shift($early, 0.09 * $normal()), 0.055, $yes]] as $code => [$then, $margin, $close]) {
                $db->run('INSERT INTO odds_history (match_id, bookmaker_id, market_id, line_value, first_odds, first_at, day_odds, closing_odds) VALUES (?, ?, ?, 0, ?, ?, ?, ?)',
                    [$match, $book[$code], $market['BTTS'], $quote([$then, 1 - $then], $margin), gmdate('Y-m-d H:i:s', $start - 5 * 86400), $quote([$then, 1 - $then], $margin), $quote([$close, 1 - $close], $margin)]);
            }
        }
    });
}
