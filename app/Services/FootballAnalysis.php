<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Football\DataFiles;
use App\Odds\OddsBook;
use App\Prediction\FootballPredictor;

/** Maç öncesi futbol tahminlerini üretir ve kaydeder. Eski tahminler değiştirilmez, değişen tahmin yeni kayıt olur. */
final class FootballAnalysis
{
    /** Bundan az sonucu olan ligde veya takımda tahmin üretilmez. */
    private const MIN_LEAGUE_MATCHES = 100;
    private const MIN_TEAM_MATCHES = 3;
    /** Bundan az maçı olan takımın tahmini düşük güvenlidir. */
    private const FEW_TEAM_MATCHES = 10;

    private readonly PredictionStore $store;

    public function __construct(private readonly Database $db)
    {
        $this->store = new PredictionStore($db);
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
        $version = $this->store->version('football');
        $params = $this->store->parameters((int) $version['id']);

        return $this->db->transaction(function () use ($userId, $date, $leagues, $filters, $version, $params): array {
            $session = $this->store->open($userId, (int) $version['sport_id'], $date, ['leagues' => $leagues] + $filters);
            $result = ['matches' => 0, 'saved' => 0, 'started' => 0, 'problems' => []];
            foreach ($leagues as $league) {
                $this->league($league, $date, $session, (int) $version['id'], $params, (float) $filters['min_probability'], $result);
            }
            $this->store->close($session, $result['matches']);
            return $result;
        });
    }

    /**
     * @param array<string, float> $params
     * @param array{matches: int, saved: int, started: int, problems: list<string>} $result
     */
    private function league(string $league, string $date, int $session, int $versionId, array $params, float $minimum, array &$result): void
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
        $known = KnownResults::league($this->db, (int) $open[0]['league_id']);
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

        $odds = new OddsBook($this->db);
        $scores = new ScoreService($this->db);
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
            $matrix = $predictor->scores($home, $away, $prediction);
            $both = $matrix->bothScore();
            $result['saved'] += (int) $this->store->save($session, $versionId, (int) $m['id'], [
                ['1X2:HOME', 0.0, $prediction['result'][0]], ['1X2:DRAW', 0.0, $prediction['result'][1]], ['1X2:AWAY', 0.0, $prediction['result'][2]],
                ['TOTAL:OVER', FootballPredictor::LINE, $over], ['TOTAL:UNDER', FootballPredictor::LINE, 1 - $over],
                ['BTTS:YES', 0.0, $both], ['BTTS:NO', 0.0, 1 - $both],
            ], $low ? 'low' : 'medium', $minimum, json_encode($features, JSON_THROW_ON_ERROR), $source);
            $scores->save($session, $versionId, (int) $m['id'], ScoreService::football($matrix, $prediction['result'], $prediction['goals']));
            $odds->attach((int) $m['id']);
        }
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
