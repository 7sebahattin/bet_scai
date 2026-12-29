<?php
declare(strict_types=1);

/** Göçleri test veritabanında dener. DİKKAT: o veritabanındaki tabloları siler, yalnızca test sunucusunda çalıştırın. */
require __DIR__ . '/ortak.php';

use App\Core\Migrator;

wipe($db);
$real = new Migrator($db, __DIR__ . '/../database/migrations');
check(count($real->pending()) === 19 && count($real->migrate()) === 19, 'tüm göçler uygulanır');
check($real->pending() === [] && $real->migrate() === [], 'ikinci çalıştırma değişiklik yapmaz');
foreach (['users', 'leagues', 'teams', 'players', 'matches', 'match_statistics', 'team_form_snapshots', 'odds_snapshots', 'data_sources',
    'api_request_logs', 'api_usage_daily', 'predictions', 'prediction_features', 'prediction_results', 'bets', 'bankroll', 'bankroll_transactions',
    'model_versions', 'model_parameters', 'model_evaluations', 'analysis_sessions', 'app_settings'] as $table) {
    check($db->tableExists($table), "tablo var: $table");
}
check((int) $db->value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_COLLATION <> 'utf8mb4_unicode_ci'") === 0, 'karakter seti');
check((int) $db->value('SELECT COUNT(*) FROM leagues WHERE is_active = 1') === 6, 'aktif ligler');
check((int) $db->value('SELECT COUNT(*) FROM market_selections') === 11, 'market seçimleri');

// Aynı maç iki kez kaydedilemez, takım kendisiyle oynayamaz.
$db->run("INSERT INTO seasons (league_id, label) SELECT id, '2026/27' FROM leagues WHERE code = 'T1'");
$season = (int) $db->pdo->lastInsertId();
foreach (['a', 'b'] as $name) {
    $db->run("INSERT INTO teams (sport_id, name, normalized_name, country) SELECT id, ?, ?, 'Türkiye' FROM sports WHERE code = 'football'", [$name, $name]);
}
[$home, $away] = array_column($db->rows('SELECT id FROM teams ORDER BY id'), 'id');
$match = static fn (int $h, int $a) => $db->run("INSERT INTO matches (season_id, home_team_id, away_team_id, match_date, data_source_id, fetched_at) SELECT ?, ?, ?, '2026-12-27', id, '2026-12-27' FROM data_sources WHERE code = 'manual'", [$season, $h, $a]);
$match($home, $away);
check(rejects(static fn () => $match($home, $away)), 'aynı maç engellenir');
check(rejects(static fn () => $match($home, $home)), 'takım kendisiyle eşleşmez');

// Yarıda kalan göç kaldığı komuttan sürer; uygulanmış dosya değişirse durur.
$directory = sys_get_temp_dir() . '/goc' . bin2hex(random_bytes(4));
mkdir($directory);
wipe($db);
$partial = new Migrator($db, $directory);
file_put_contents("$directory/001_a.sql", "CREATE TABLE x (id INT);\n\nINSERT INTO y VALUES (1);\n");
check(rejects(static fn () => $partial->migrate()), 'hatalı göç durur');
$db->pdo->exec('CREATE TABLE y (id INT)');
check($partial->migrate() === ['001_a'] && (int) $db->value('SELECT COUNT(*) FROM y') === 1, 'yarım göç sürer');
file_put_contents("$directory/001_a.sql", "CREATE TABLE z (id INT);\n");
check(rejects(static fn () => $partial->pending()), 'değişen göç fark edilir');
unlink("$directory/001_a.sql");
rmdir($directory);
wipe($db);
echo "Tüm göç testleri geçti.\n";
