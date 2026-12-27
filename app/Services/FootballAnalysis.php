<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Football\DataFiles;
use App\Prediction\FootballPredictor;
use RuntimeException;

/** Maç öncesi futbol tahminlerini üretir ve kaydeder. Eski tahminler değiştirilmez, değişen tahmin yeni kayıt olur. */
final class FootballAnalysis
{
    /** Bundan az sonucu olan ligde veya takımda tahmin üretilmez. */
    private const MIN_LEAGUE_MATCHES = 100;
    private const MIN_TEAM_MATCHES = 3;
    /** Bundan az maçı olan takımın tahmini düşük güvenlidir. */
    private const FEW_TEAM_MATCHES = 10;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Seçilen günün başlamamış maçlarını analiz eder. Filtreler yalnızca listeyi daraltır; bütün maçların bütün seçenekleri kaydedilir.
     *
     * @param list<string> $leagues
     * @param array<string, mixed> $filters
     * @return array{matches: int, saved: int, started: int, problems: list<string>}
     */
    public function run(int $userId, string $date, array $leagues, array $filters): array
    {
        $version = $this->version();
        $params = array_map(floatval(...), array_column($this->db->rows('SELECT param_key, param_value FROM model_parameters WHERE model_version_id = ? AND league_id IS NULL', [$version['id']]), 'param_value', 'param_key'));
        $selections = array_column($this->db->rows("SELECT s.id, s.code FROM market_selections s JOIN markets k ON k.id = s.market_id WHERE k.sport_id = ? AND k.code IN ('1X2', 'TOTAL')", [$version['sport_id']]), 'id', 'code');

        return $this->db->transaction(function () use ($userId, $date, $leagues, $filters, $version, $params, $selections): array {
            $this->db->run('INSERT INTO analysis_sessions (user_id, sport_id, target_date, filters, started_at) VALUES (?, ?, ?, ?, ?)',
                [$userId, $version['sport_id'], $date, json_encode(['leagues' => $leagues] + $filters, JSON_THROW_ON_ERROR), utc_now()]);
            $session = (int) $this->db->pdo->lastInsertId();
            $result = ['matches' => 0, 'saved' => 0, 'started' => 0, 'problems' => []];
            foreach ($leagues as $league) {
                $this->league($league, $date, $session, (int) $version['id'], $params, $selections, (float) $filters['min_probability'], $result);
            }
            $this->db->run("UPDATE analysis_sessions SET status = 'completed', match_count = ?, finished_at = ? WHERE id = ?", [$result['matches'], utc_now(), $session]);
            return $result;
        });
    }

    /** @return array<string, mixed> Kullanılan model sürümü */
    public function version(): array
    {
        return $this->db->row("SELECT v.* FROM model_versions v JOIN sports s ON s.id = v.sport_id WHERE s.code = 'football' AND v.status = 'active' ORDER BY v.id DESC LIMIT 1")
            ?? throw new RuntimeException('Etkin futbol modeli yok.');
    }

    /** @return array<string, array<string, mixed>> Sürümün test sonuçları: market kodu => sonuç */
    public function evaluations(int $versionId): array
    {
        $rows = $this->db->rows('SELECT k.code, e.test_from, e.test_to, e.sample_size, e.brier, e.log_loss, e.calibration FROM model_evaluations e JOIN markets k ON k.id = e.market_id
            WHERE e.model_version_id = ? AND e.league_id IS NULL ORDER BY e.id', [$versionId]);
        return array_map(static fn (array $r): array => ['calibration' => json_decode($r['calibration'], true)] + $r, array_column($rows, null, 'code'));
    }

    /**
     * @param array<string, float> $params
     * @param array<string, int> $selections
     * @param array{matches: int, saved: int, started: int, problems: list<string>} $result
     */
    private function league(string $league, string $date, int $session, int $versionId, array $params, array $selections, float $minimum, array &$result): void
    {
        $upcoming = $this->db->rows("SELECT m.id, m.home_team_id AS home, m.away_team_id AS away, h.name AS home_name, a.name AS away_name, m.match_date, m.kickoff_at, s.label, l.id AS league_id
            FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id
            WHERE p.code = 'football' AND l.code = ? AND m.match_date = ? AND m.status = 'scheduled' ORDER BY m.kickoff_at, m.id", [$league, $date]);
        // Başlamış maça tahmin yazılmaz. Saati bilinmeyen maç, gününden önce analiz edilebilir.
        $open = array_values(array_filter($upcoming, static fn (array $m): bool => $m['kickoff_at'] !== null ? $m['kickoff_at'] > utc_now() : $m['match_date'] > local_time(utc_now(), 'Y-m-d')));
        $result['started'] += count($upcoming) - count($open);
        if ($open === []) {
            return;
        }
        $known = $this->knownResults((int) $open[0]['league_id']);
        $name = DataFiles::LEAGUES[$league][0];
        if (count($known) < self::MIN_LEAGUE_MATCHES) {
            $result['problems'][] = "$name: tahmin için yeterli geçmiş sonuç yok.";
            return;
        }
        $today = intdiv(time(), 86400);
        $predictor = new FootballPredictor($known, $today, (int) substr($open[0]['label'], 0, 4), $params);
        $missing = $this->missingResults((int) $open[0]['league_id']);
        $source = json_encode($this->db->row("SELECT COUNT(*) AS matches, MAX(m.match_date) AS last_match, MAX(m.fetched_at) AS fetched_at, GROUP_CONCAT(DISTINCT d.name ORDER BY d.name SEPARATOR ', ') AS sources
            FROM matches m JOIN seasons s ON s.id = m.season_id JOIN data_sources d ON d.id = m.data_source_id WHERE s.league_id = ? AND m.status = 'finished'", [$open[0]['league_id']]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        foreach ($open as $m) {
            [$home, $away] = [(int) $m['home'], (int) $m['away']];
            $day = intdiv((int) strtotime($m['match_date'] . ' UTC'), 86400);
            $teams = [TeamForm::of($known, $home, true, $day), TeamForm::of($known, $away, false, $day)];
            if (min($teams[0]['known'], $teams[1]['known']) < self::MIN_TEAM_MATCHES) {
                $result['problems'][] = "{$m['home_name']} - {$m['away_name']}: takımlardan birinin yeterli maçı yok.";
                continue;
            }
            $prediction = $predictor->predict($home, $away);
            $result['matches']++;
            $waiting = ($missing[$home] ?? 0) + ($missing[$away] ?? 0);
            $features = array_diff_key($prediction, ['result' => 0, 'over' => 0]) + [
                'teams' => $teams, 'meetings' => TeamForm::meetings($known, $home, $away), 'missing_results' => $waiting, 'league_matches' => count($known),
            ];
            // Canlı sonuçlarla doğrulanana kadar "yüksek" güven verilmez.
            $low = $waiting > 0 || min($teams[0]['known'], $teams[1]['known']) < self::FEW_TEAM_MATCHES;
            $over = $prediction['over'];
            $result['saved'] += (int) $this->save($session, $versionId, (int) $m['id'], $selections, [
                'HOME' => $prediction['result'][0], 'DRAW' => $prediction['result'][1], 'AWAY' => $prediction['result'][2], 'OVER' => $over, 'UNDER' => 1 - $over,
            ], $low ? 'low' : 'medium', $minimum, json_encode($features, JSON_THROW_ON_ERROR), $source);
        }
    }

    /** Son kayıtla aynıysa yazmaz. @param array<string, int> $selections @param array<string, float> $probabilities */
    private function save(int $session, int $versionId, int $matchId, array $selections, array $probabilities, string $confidence, float $minimum, string $features, string $source): bool
    {
        $values = array_map(static fn (float $p): string => number_format($p, 8, '.', ''), $probabilities);
        $last = array_column($this->db->rows('SELECT s.code, p.probability FROM predictions p JOIN market_selections s ON s.id = p.market_selection_id WHERE p.match_id = ? AND p.model_version_id = ?
            AND p.analysis_session_id = (SELECT MAX(analysis_session_id) FROM predictions WHERE match_id = ? AND model_version_id = ?)', [$matchId, $versionId, $matchId, $versionId]), 'probability', 'code');
        ksort($last);
        $compare = $values;
        ksort($compare);
        if ($last === $compare) {
            return false;
        }
        foreach ($values as $code => $value) {
            $this->db->run('INSERT INTO predictions (analysis_session_id, match_id, model_version_id, market_selection_id, line_value, probability, fair_odds, confidence, passed_filters, data_cutoff_at, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$session, $matchId, $versionId, $selections[$code], in_array($code, ['OVER', 'UNDER'], true) ? FootballPredictor::LINE : 0,
                $value, number_format(1 / $probabilities[$code], 4, '.', ''), $confidence, (int) ($probabilities[$code] >= $minimum), utc_now(), utc_now()]);
            $this->db->run("INSERT INTO prediction_features (prediction_id, features, feature_version, source_summary) VALUES (?, ?, '1', ?)", [(int) $this->db->pdo->lastInsertId(), $features, $source]);
        }
        return true;
    }

    /** @return list<array{day: int, season: int, home: int, away: int, h: int, a: int}> Bilinen sonuçlar, eskiden yeniye */
    private function knownResults(int $leagueId): array
    {
        return array_map(static fn (array $r): array => [
            'day' => intdiv((int) strtotime($r['match_date'] . ' UTC'), 86400), 'season' => (int) substr($r['label'], 0, 4),
            'home' => (int) $r['home_team_id'], 'away' => (int) $r['away_team_id'], 'h' => (int) $r['home_score_regular'], 'a' => (int) $r['away_score_regular'],
        ], $this->db->rows("SELECT m.match_date, s.label, m.home_team_id, m.away_team_id, m.home_score_regular, m.away_score_regular
            FROM matches m JOIN seasons s ON s.id = m.season_id WHERE s.league_id = ? AND m.status = 'finished' ORDER BY m.match_date, m.id", [$leagueId]));
    }

    /** @return array<int, int> Takım => bu sezon oynanmış ama sonucu gelmemiş maç sayısı */
    private function missingResults(int $leagueId): array
    {
        $missing = [];
        foreach ($this->db->rows("SELECT m.home_team_id, m.away_team_id FROM matches m JOIN seasons s ON s.id = m.season_id WHERE s.league_id = ? AND s.label = ? AND m.status = 'scheduled' AND m.match_date < ?",
            [$leagueId, DataFiles::label(DataFiles::currentSeason()), local_time(utc_now(), 'Y-m-d')]) as $row) {
            foreach ($row as $team) {
                $missing[(int) $team] = ($missing[(int) $team] ?? 0) + 1;
            }
        }
        return $missing;
    }
}
