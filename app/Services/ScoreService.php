<?php
declare(strict_types=1);

namespace App\Services;

use App\Analytics\Paired;
use App\Core\Database;
use App\Prediction\NbaModel;
use App\Prediction\ScoreMatrix;

/** Skor tahminleri: seçim, kayıt ve gerçek sonuçla karşılaştırma. Yöntem ve sınav: docs/SKOR_TAHMINI.md */
final class ScoreService
{
    /** Saklanan skor sayısı ve listede olmayan skora verilen olasılık */
    private const KEPT = 40;
    private const RARE = 0.0005;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Futbol: en olası maç sonucunun içindeki en olası skor. Bütün skorların en olasısı çoğu maçta 1-1'dir ve favoriyle çelişir.
     *
     * @param array{float, float, float} $result Ev sahibi, beraberlik, deplasman
     * @param array{float, float} $goals Gol beklentisi
     * @return array{home: int, away: int, probability: float, expected: array{float, float}, scores: array<string, float>}
     */
    public static function football(ScoreMatrix $matrix, array $result, array $goals): array
    {
        $scores = $matrix->top(self::KEPT);
        $favourite = array_search(max($result), $result, true);
        $best = array_find_key($scores, static function (float $p, string $score) use ($favourite): bool {
            [$h, $a] = explode('-', $score);
            return 1 - ((int) $h <=> (int) $a) === $favourite;
        });
        [$h, $a] = array_map(intval(...), explode('-', $best));
        return ['home' => $h, 'away' => $a, 'probability' => $scores[$best], 'expected' => $goals, 'scores' => array_map(static fn (float $p): float => round($p, 5), $scores)];
    }

    /**
     * Basketbol: beklenen sayılar. Beraberlik olmadığı için eşit yuvarlanan skorda favoriye bir sayı eklenir.
     *
     * @param array<string, mixed> $p NbaModel::predict() sonucu
     * @return array{home: int, away: int, probability: float, expected: array{float, float}, scores: null}
     */
    public static function basketball(array $p): array
    {
        [$h, $a] = array_map(static fn (float $v): int => (int) round($v), $p['points']);
        if ($h === $a) {
            $p['margin'] >= 0 ? $h++ : $a++;
        }
        return ['home' => $h, 'away' => $a, 'probability' => NbaModel::near($p['sd_margin'], $p['sd_total']), 'expected' => $p['points'], 'scores' => null];
    }

    /** Son kayıtla aynıysa yazmaz. @param array{home: int, away: int, probability: float, expected: array{float, float}, scores: ?array<string, float>} $score */
    public function save(int $session, int $versionId, int $matchId, array $score): void
    {
        $new = [$versionId, $score['home'], $score['away'], number_format($score['probability'], 8, '.', ''), number_format($score['expected'][0], 3, '.', ''), number_format($score['expected'][1], 3, '.', '')];
        $last = $this->db->row('SELECT model_version_id, home_score, away_score, probability, expected_home, expected_away FROM score_predictions WHERE match_id = ? ORDER BY id DESC LIMIT 1', [$matchId]);
        if ($last !== null && array_map(strval(...), $new) === array_map(strval(...), array_values($last))) {
            return;
        }
        $this->db->run('INSERT INTO score_predictions (analysis_session_id, match_id, model_version_id, home_score, away_score, probability, expected_home, expected_away, scores, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$session, $matchId, ...$new, $score['scores'] === null ? null : json_encode($score['scores'], JSON_THROW_ON_ERROR), utc_now()]);
    }

    /**
     * Maç satırlarına "score" ekler: home, away, probability, scores veya null.
     *
     * @param array<array<string, mixed>> $rows "id" alanı olan satırlar
     * @return array<array<string, mixed>>
     */
    public static function attach(Database $db, array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $found = [];
        foreach ($db->rows('SELECT s.match_id, s.home_score, s.away_score, s.probability, s.scores FROM score_predictions s JOIN (SELECT MAX(id) AS id FROM score_predictions WHERE match_id IN ('
            . implode(', ', array_fill(0, count($rows), '?')) . ') GROUP BY match_id) last ON last.id = s.id', array_values(array_column($rows, 'id'))) as $s) {
            $found[(int) $s['match_id']] = ['home' => (int) $s['home_score'], 'away' => (int) $s['away_score'], 'probability' => (float) $s['probability'], 'scores' => $s['scores'] === null ? null : json_decode($s['scores'], true)];
        }
        return array_map(static fn (array $r): array => $r + ['score' => $found[(int) $r['id']] ?? null], $rows);
    }

    /**
     * Sonuçlanan skor tahminlerinin başarısı. hits: futbolda tam skor, basketbolda iki takım da 5 sayı yakınında. test artıysa model kıyastan iyidir.
     *
     * @return array{count: int, hits: int, expected: float, winners: int, error: float, base_error: float, base_hits: int, base: string, test: ?array{mean: float, error: float, p: float}}|null Sonuçlanan yoksa null
     */
    public function report(string $sport, int $days): ?array
    {
        $football = $sport === 'football';
        $fields = $football ? ['m.home_score_regular', 'm.away_score_regular'] : ['m.home_score', 'm.away_score'];
        $rows = $this->db->rows("SELECT m.match_date, {$fields[0]} AS h, {$fields[1]} AS a, s.home_score, s.away_score, s.probability, s.expected_home, s.expected_away, s.scores
            FROM score_predictions s JOIN (SELECT MAX(id) AS id FROM score_predictions GROUP BY match_id) last ON last.id = s.id JOIN matches m ON m.id = s.match_id JOIN teams t ON t.id = m.home_team_id JOIN sports q ON q.id = t.sport_id
            WHERE q.code = ? AND m.status = 'finished' AND m.match_date >= ? AND {$fields[0]} IS NOT NULL AND {$fields[1]} IS NOT NULL ORDER BY m.match_date, m.id", [$sport, $days === 0 ? '1970-01-01' : gmdate('Y-m-d', time() - $days * 86400)]);
        if ($rows === []) {
            return null;
        }
        $base = $this->base($sport, $fields, $rows[0]['match_date']);
        $sum = ['hits' => 0, 'expected' => 0.0, 'winners' => 0, 'error' => 0.0, 'base_error' => 0.0, 'base_hits' => 0];
        $differences = [];
        foreach ($rows as $r) {
            [$h, $a] = [(int) $r['h'], (int) $r['a']];
            $near = static fn (int $x, int $y): int => (int) (max(abs($x - $h), abs($y - $a)) <= ($football ? 0 : 5));
            $error = (abs($r['expected_home'] - $h) + abs($r['expected_away'] - $a)) / 2;
            $baseError = (abs($base['mean'][0] - $h) + abs($base['mean'][1] - $a)) / 2;
            $sum['hits'] += $near((int) $r['home_score'], (int) $r['away_score']);
            $sum['base_hits'] += $near(...$base['score']);
            $sum['expected'] += (float) $r['probability'];
            $sum['winners'] += (int) (($r['home_score'] <=> $r['away_score']) === ($h <=> $a));
            $sum['error'] += $error;
            $sum['base_error'] += $baseError;
            // Tam skor nadir tuttuğu için futbolda isabet sayısı değil, gerçekleşen skora verilen olasılık karşılaştırılır.
            $differences[] = $football
                ? log(max(self::RARE, json_decode($r['scores'], true)["$h-$a"] ?? 0.0)) - log((($base['counts']["$h-$a"] ?? 0) + 0.3) / (array_sum($base['counts']) + 15))
                : $baseError - $error;
        }
        $n = count($rows);
        return ['count' => $n, 'error' => $sum['error'] / $n, 'base_error' => $sum['base_error'] / $n, 'base' => implode(' - ', $base['score']), 'test' => Paired::test($differences)] + $sum;
    }

    /** Hep aynı skoru söyleyen kıyas: ilk değerlendirilen maçtan önceki en sık skor (basketbolda ortalama skor). @param list<string> $fields @return array{score: array{int, int}, mean: array{float, float}, counts: array<string, int>} */
    private function base(string $sport, array $fields, string $before): array
    {
        $counts = [];
        $mean = [0.0, 0.0];
        foreach ($this->db->rows("SELECT {$fields[0]} AS h, {$fields[1]} AS a, COUNT(*) AS n FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
            WHERE q.code = ? AND l.is_active = 1 AND m.status = 'finished' AND m.match_date < ? AND {$fields[0]} IS NOT NULL AND {$fields[1]} IS NOT NULL GROUP BY h, a ORDER BY n DESC, h, a", [$sport, $before]) as $r) {
            $counts[$r['h'] . '-' . $r['a']] = (int) $r['n'];
            $mean = [$mean[0] + $r['h'] * $r['n'], $mean[1] + $r['a'] * $r['n']];
        }
        $n = max(1, array_sum($counts));
        $mean = [$mean[0] / $n, $mean[1] / $n];
        $score = $sport === 'football' ? explode('-', (string) (array_key_first($counts) ?? '1-1')) : $mean;
        return ['score' => array_map(static fn (string|float $v): int => (int) round((float) $v), $score), 'mean' => $mean, 'counts' => $counts];
    }
}
