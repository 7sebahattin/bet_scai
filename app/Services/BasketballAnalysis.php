<?php
declare(strict_types=1);

namespace App\Services;

use App\Basketball\NbaFiles;
use App\Core\Database;
use App\Odds\OddsBook;
use App\Prediction\NbaModel;
use DateTimeImmutable;

/** NBA maç önü tahminlerini üretir ve kaydeder. */
final class BasketballAnalysis
{
    /** Bundan az sonuç varsa ligde veya takımda tahmin üretilmez. */
    private const MIN_LEAGUE_MATCHES = 300;
    private const MIN_TEAM_MATCHES = 10;
    /** Bu sezon bundan az maç oynamış takımın tahmini düşük güvenlidir. */
    private const FEW_SEASON_MATCHES = 15;
    /** Beklenen değerin çevresinde kaydedilen çizgiler. */
    private const LINES = [-5, 0, 5];

    private readonly PredictionStore $store;

    public function __construct(private readonly Database $db)
    {
        $this->store = new PredictionStore($db);
    }

    /** @param string $date ABD günü @return array{matches: int, saved: int, started: int, problems: list<string>} */
    public function run(int $userId, string $date, int $minimum): array
    {
        $version = $this->store->version('basketball');
        return $this->db->transaction(function () use ($userId, $date, $minimum, $version): array {
            $session = $this->store->open($userId, (int) $version['sport_id'], $date, ['leagues' => ['NBA'], 'min_probability' => $minimum / 100]);
            $result = $this->analyse($date, $session, (int) $version['id'], $minimum / 100);
            $this->store->close($session, $result['matches']);
            return $result;
        });
    }

    /** @return array{matches: int, saved: int, started: int, problems: list<string>} */
    private function analyse(string $date, int $session, int $versionId, float $minimum): array
    {
        $result = ['matches' => 0, 'saved' => 0, 'started' => 0, 'problems' => []];
        $upcoming = array_filter((new BasketballService($this->db))->dayMatches($date), static fn (array $m): bool => $m['status'] === 'scheduled');
        $open = array_filter($upcoming, static fn (array $m): bool => $m['kickoff_at'] !== null ? $m['kickoff_at'] > utc_now() : $m['match_date'] > NbaFiles::today());
        $result['started'] = count($upcoming) - count($open);
        if ($open === []) {
            return $result;
        }
        $known = $this->knownResults();
        if (count($known) < self::MIN_LEAGUE_MATCHES) {
            $result['problems'][] = 'NBA: tahmin için yeterli geçmiş sonuç yok. Veriler inince yeniden deneyin.';
            return $result;
        }
        $model = new NbaModel($this->store->parameters($versionId));
        array_walk($known, static fn (array $m) => $model->learn($m));
        $source = json_encode(['matches' => count($known), 'last_match' => gmdate('Y-m-d', end($known)['day'] * 86400), 'sources' => 'balldontlie'], JSON_THROW_ON_ERROR);
        $yesterday = $this->playedOn((new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d'));
        $missing = $this->missingResults();
        $day = intdiv((int) strtotime($date . ' UTC'), 86400);

        $odds = new OddsBook($this->db);
        foreach ($open as $m) {
            [$home, $away, $season] = [(int) $m['home_team_id'], (int) $m['away_team_id'], (int) substr($m['season'], 0, 4)];
            $forms = [self::form($known, $home, $season, $day), self::form($known, $away, $season, $day)];
            if (min($forms[0]['known'], $forms[1]['known']) < self::MIN_TEAM_MATCHES) {
                $result['problems'][] = "{$m['home']} - {$m['away']}: takımlardan birinin yeterli maçı yok.";
                continue;
            }
            $tired = [isset($yesterday[$home]), isset($yesterday[$away])];
            $p = $model->predict($home, $away, $season, ...$tired);
            $waiting = ($missing[$home] ?? 0) + ($missing[$away] ?? 0);
            $low = $waiting > 0 || min($forms[0]['season'], $forms[1]['season']) < self::FEW_SEASON_MATCHES;
            $features = $p + ['teams' => $forms, 'tired' => $tired, 'missing_results' => $waiting, 'league_matches' => count($known)];
            $result['matches']++;
            $result['saved'] += (int) $this->store->save($session, $versionId, (int) $m['id'], self::options($p, $odds->read([(int) $m['id'] => null])[(int) $m['id']] ?? []), $low ? 'low' : 'medium', $minimum, json_encode($features, JSON_THROW_ON_ERROR), $source);
            $odds->attach((int) $m['id']);
        }
        return $result;
    }

    /**
     * Kaydedilecek seçenekler: maçı kazanan (0 çizgisi), beklenen farkın ve toplamın çevresindeki buçuklu çizgiler, oranı bilinen çizgiler.
     *
     * @param array<string, mixed> $p
     * @param list<array<string, mixed>> $groups OddsBook::read() oran takımları
     * @return list<array{0: string, 1: float, 2: float, 3: float}>
     */
    private static function options(array $p, array $groups): array
    {
        $known = static fn (string $market): array => array_column(array_filter($groups, static fn (array $g): bool => $g['market'] === $market), 'line');
        $options = [];
        $centre = -(floor($p['margin']) + 0.5);
        foreach (self::unique([0.0, ...array_map(static fn (int $d): float => $centre + $d, self::LINES), ...$known('HANDICAP')]) as $line) {
            $h = NbaModel::handicap($p['margin'], $p['sd_margin'], $line);
            $options[] = ['HANDICAP:HOME', $line, $h['win'], $h['push']];
            $options[] = ['HANDICAP:AWAY', $line === 0.0 ? 0.0 : -$line, $h['lose'], $h['push']];
        }
        foreach (self::unique([...array_map(static fn (int $d): float => floor($p['total']) + 0.5 + $d, self::LINES), ...$known('TOTAL')]) as $line) {
            $t = NbaModel::total($p['total'], $p['sd_total'], $line);
            $options[] = ['TOTAL:OVER', $line, $t['win'], $t['push']];
            $options[] = ['TOTAL:UNDER', $line, $t['lose'], $t['push']];
        }
        return $options;
    }

    /** @param list<float> $lines @return list<float> */
    private static function unique(array $lines): array
    {
        return array_values(array_unique($lines, SORT_NUMERIC));
    }

    /** @return list<array{day: int, season: int, home: int, away: int, h: int, a: int}> Eskiden yeniye */
    private function knownResults(): array
    {
        return array_map(static fn (array $r): array => [
            'day' => intdiv((int) strtotime($r['match_date'] . ' UTC'), 86400), 'season' => (int) substr($r['label'], 0, 4),
            'home' => (int) $r['home_team_id'], 'away' => (int) $r['away_team_id'], 'h' => (int) $r['home_score'], 'a' => (int) $r['away_score'],
        ], $this->db->rows("SELECT m.match_date, s.label, m.home_team_id, m.away_team_id, m.home_score, m.away_score FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
            WHERE q.code = 'basketball' AND m.status = 'finished' ORDER BY m.match_date, m.kickoff_at, m.id"));
    }

    /** @return array<int, true> O gün maçı olan takımlar; sonucu henüz gelmemiş maçlar da sayılır */
    private function playedOn(string $date): array
    {
        $teams = [];
        foreach ((new BasketballService($this->db))->dayMatches($date) as $m) {
            $teams[(int) $m['home_team_id']] = $teams[(int) $m['away_team_id']] = true;
        }
        return $teams;
    }

    /** @return array<int, int> Takım => son 30 günde oynanmış ama sonucu gelmemiş maç sayısı; daha eskisi iptal edilmiş sayılır */
    private function missingResults(): array
    {
        $missing = [];
        foreach ($this->db->rows("SELECT m.home_team_id, m.away_team_id FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
            WHERE q.code = 'basketball' AND m.status = 'scheduled' AND m.match_date < ? AND m.match_date > ?", [NbaFiles::today(), (new DateTimeImmutable(NbaFiles::today()))->modify('-30 days')->format('Y-m-d')]) as $row) {
            foreach ($row as $team) {
                $missing[(int) $team] = ($missing[(int) $team] ?? 0) + 1;
            }
        }
        return $missing;
    }

    /** @param list<array<string, int>> $matches @return array{known: int, season: int, rest_days: ?int, last10: ?array<string, float|int>} */
    private static function form(array $matches, int $team, int $season, int $day): array
    {
        $known = $inSeason = $won = $scored = $conceded = $counted = 0;
        $last = null;
        for ($i = count($matches) - 1; $i >= 0; $i--) {
            $m = $matches[$i];
            if ($m['home'] !== $team && $m['away'] !== $team) {
                continue;
            }
            $known++;
            $inSeason += (int) ($m['season'] === $season);
            $last ??= $m['day'];
            if ($counted < 10) {
                [$for, $against] = $m['home'] === $team ? [$m['h'], $m['a']] : [$m['a'], $m['h']];
                $counted++;
                $won += (int) ($for > $against);
                $scored += $for;
                $conceded += $against;
            }
        }
        return ['known' => $known, 'season' => $inSeason, 'rest_days' => $last === null ? null : $day - $last,
            'last10' => $counted === 0 ? null : ['played' => $counted, 'won' => $won, 'scored' => round($scored / $counted, 1), 'conceded' => round($conceded / $counted, 1)]];
    }
}
