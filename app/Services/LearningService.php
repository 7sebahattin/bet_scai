<?php
declare(strict_types=1);

namespace App\Services;

use App\Analytics\FootballBacktest;
use App\Analytics\FootballSearch;
use App\Analytics\NbaSearch;
use App\Analytics\Paired;
use App\Analytics\SearchSpace;
use App\Core\Database;

/**
 * Yeni model sürümü arar. Ayarlar eski maçlarla seçilir, son 120 günün maçlarıyla bir kez sınanır.
 * İş küçük adımlara bölünür; etkin sürümü yalnızca kullanıcı değiştirir.
 */
final class LearningService
{
    private const TEST_DAYS = 120;
    private const TRAIN_DAYS = 730;
    /** Seçim ve sınav için gereken en az maç */
    private const MIN_TRAIN = 500;
    private const MIN_TEST = 150;
    /** Aynı sınavı tekrar tekrar çözmemek için iki arama arasında gelmesi gereken yeni sonuç */
    private const NEW_RESULTS = 100;
    /** Bundan küçük iyileşme gürültü sayılır. */
    private const MIN_GAIN = 0.0002;

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null Süren arama */
    public function running(): ?array
    {
        $row = $this->db->row("SELECT x.*, q.code AS sport FROM model_searches x JOIN sports q ON q.id = x.sport_id WHERE x.status = 'running' ORDER BY x.id LIMIT 1");
        return $row === null ? null : ['state' => json_decode($row['state'], true)] + $row;
    }

    /** @return array<string, mixed>|null Sporun biten son araması */
    public function last(string $sport): ?array
    {
        return $this->db->row("SELECT x.*, v.version AS candidate FROM model_searches x JOIN sports q ON q.id = x.sport_id LEFT JOIN model_versions v ON v.id = x.candidate_version_id WHERE q.code = ? AND x.status = 'done' ORDER BY x.id DESC LIMIT 1", [$sport]);
    }

    /** @return string|null Aramaya engel; yoksa null */
    public function obstacle(string $sport): ?string
    {
        if ($this->running() !== null) {
            return 'Bir arama zaten sürüyor.';
        }
        $period = self::period();
        [$train, $test] = [$this->count($sport, $period['train_from'], $period['test_from']), $this->count($sport, $period['test_from'], $period['test_to'])];
        if ($train < self::MIN_TRAIN || $test < self::MIN_TEST) {
            return "Yeterli sonuç yok: seçim için $train (en az " . self::MIN_TRAIN . "), sınav için $test (en az " . self::MIN_TEST . ') maç var.';
        }
        $last = $this->last($sport);
        if ($last !== null && ($new = $this->count($sport, $last['test_to'], $period['test_to'])) < self::NEW_RESULTS) {
            return "Son aramadan beri $new yeni sonuç geldi. Aynı maçlarla tekrar aramak yalnızca şansı ölçer; " . self::NEW_RESULTS . ' sonuç birikince yeniden arayabilirsiniz.';
        }
        return null;
    }

    /** @return string|null Hata; başladıysa null */
    public function start(string $sport): ?string
    {
        return $this->locked(function () use ($sport): ?string {
            if (($problem = $this->obstacle($sport)) !== null) {
                return $problem;
            }
            $store = new PredictionStore($this->db);
            $version = $store->version($sport);
            $params = $store->parameters((int) $version['id']);
            $state = ['phase' => 'search', 'trial' => -1, 'league' => 0, 'sum' => 0.0, 'count' => 0, 'best' => $params, 'score' => null, 'old' => $params, 'rows' => [], 'done' => 0];
            $period = self::period();
            $this->db->run('INSERT INTO model_searches (sport_id, baseline_version_id, train_from, test_from, test_to, state, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$version['sport_id'], $version['id'], $period['train_from'], $period['test_from'], $period['test_to'], self::encode($state), utc_now()]);
            return null;
        }, 'Bir arama zaten sürüyor.');
    }

    public function cancel(): void
    {
        $this->db->run("UPDATE model_searches SET status = 'cancelled', finished_at = ? WHERE status = 'running'", [utc_now()]);
    }

    /** Aramayı en çok $seconds kadar ilerletir. @return array{done: bool, busy: bool, progress: float} */
    public function advance(float $seconds): array
    {
        return $this->locked(function () use ($seconds): array {
            $end = microtime(true) + $seconds;
            $job = $this->running();
            if ($job === null) {
                return ['done' => true, 'busy' => false, 'progress' => 1.0];
            }
            $space = self::space($job['sport']);
            $leagues = array_map(intval(...), array_column($this->db->rows('SELECT id FROM leagues WHERE sport_id = ? AND is_active = 1 ORDER BY id', [$job['sport_id']]), 'id'));
            $cache = [];
            do {
                $league = $leagues[$job['state']['league']];
                $matches = $cache[$league] ??= KnownResults::league($this->db, $league, $job['test_to']);
                $finished = $this->unit($job, $space, $matches, count($leagues));
                if (!$finished) {
                    $this->db->run("UPDATE model_searches SET state = ? WHERE id = ? AND status = 'running'", [self::encode($job['state']), $job['id']]);
                }
            } while (!$finished && microtime(true) < $end);
            $total = (count($space->trials()) + 2) * count($leagues);
            return ['done' => $finished, 'busy' => false, 'progress' => $finished ? 1.0 : min(0.99, $job['state']['done'] / $total)];
        }, ['done' => false, 'busy' => true, 'progress' => 0.0]);
    }

    /** Aday sürümü etkinleştirir veya önceki sürüme döner. */
    public function approve(int $versionId, int $userId): bool
    {
        return $this->db->transaction(function () use ($versionId, $userId): bool {
            $version = $this->db->row("SELECT * FROM model_versions WHERE id = ? AND status <> 'active' FOR UPDATE", [$versionId]);
            // Elenen aday sonradan etkinleştirilemez; yalnızca daha önce kullanılmış sürüme dönülür.
            if ($version === null || ($version['status'] === 'retired' && $version['approved_at'] === null)) {
                return false;
            }
            // Göçlerle gelen ilk sürümün onay tarihi yoktur; geri dönülebilsin diye yazılır.
            $this->db->run("UPDATE model_versions SET status = 'retired', approved_at = COALESCE(approved_at, created_at) WHERE sport_id = ? AND status = 'active'", [$version['sport_id']]);
            $this->db->run("UPDATE model_versions SET status = 'active', approved_at = ?, approved_by = ? WHERE id = ?", [utc_now(), $userId, $versionId]);
            return true;
        });
    }

    public function reject(int $versionId): bool
    {
        return $this->db->run("UPDATE model_versions SET status = 'retired' WHERE id = ? AND status = 'candidate'", [$versionId])->rowCount() === 1;
    }

    /** @return list<array<string, mixed>> Yeniden eskiye; parameters, tests, overall ve predictions ile */
    public function versions(string $sport): array
    {
        $store = new PredictionStore($this->db);
        return array_map(fn (array $v): array => $v + [
            'parameters' => $store->parameters((int) $v['id']), 'tests' => $store->evaluations((int) $v['id']),
            'overall' => $this->db->row('SELECT e.p_value, e.sample_size, e.test_from, e.test_to, b.version AS baseline, b.id AS baseline_id FROM model_evaluations e JOIN model_versions b ON b.id = e.baseline_version_id WHERE e.model_version_id = ? AND e.market_id IS NULL ORDER BY e.id DESC LIMIT 1', [$v['id']]),
            'predictions' => (int) $this->db->value('SELECT COUNT(DISTINCT match_id) FROM predictions WHERE model_version_id = ?', [$v['id']]),
        ], $this->db->rows('SELECT v.* FROM model_versions v JOIN sports q ON q.id = v.sport_id WHERE q.code = ? ORDER BY v.id DESC', [$sport]));
    }

    /** Bir ayar takımını bir ligde dener. @param array<string, mixed> $job @param list<array<string, int>> $matches @return bool Arama bitti mi */
    private function unit(array &$job, SearchSpace $space, array $matches, int $leagues): bool
    {
        $s = &$job['state'];
        [$from, $split, $to] = [KnownResults::day($job['train_from']), KnownResults::day($job['test_from']), KnownResults::day($job['test_to'])];
        // Seçim, sınav dönemindeki sonuçları hiç görmez.
        $before = array_values(array_filter($matches, static fn (array $m): bool => $m['day'] < $split));
        $s['done']++;
        if ($s['phase'] === 'test') {
            $s['rows'] = [...$s['rows'], ...$space->compare($matches, $s['old'], $s['best'], $split, $to)];
            if (++$s['league'] < $leagues) {
                return false;
            }
            $this->propose($job);
            return true;
        }
        $trials = $space->trials();
        $params = $s['trial'] < 0 ? $s['best'] : $space->change($s['best'], ...$trials[$s['trial']]);
        $score = $space->score($before, $params, $from, $split);
        $s['sum'] += $score['sum'];
        $s['count'] += $score['count'];
        if (++$s['league'] < $leagues) {
            return false;
        }
        $mean = $s['sum'] / max(1, $s['count']);
        [$s['league'], $s['sum'], $s['count']] = [0, 0.0, 0];
        $better = $s['score'] === null || $mean < $s['score'] - self::MIN_GAIN;
        if ($better) {
            [$s['score'], $s['best']] = [$mean, $params];
        }
        // Bir yönde iyileşen ayarın ters yönü denenmez.
        $skip = $better && $s['trial'] >= 0 ? $trials[$s['trial']][0] : null;
        do {
            $s['trial']++;
            $next = $trials[$s['trial']] ?? null;
            $again = $next !== null && ($next[0] === $skip || $space->change($s['best'], ...$next) === null);
            $s['done'] += $again ? $leagues : 0;
        } while ($again);
        if ($next !== null) {
            return false;
        }
        if ($s['best'] == $s['old']) {
            $this->finish($job, null, 'Denenen ayarların hiçbiri eskisinden belirgin iyi çıkmadı. Etkin sürüm kalıyor.');
            return true;
        }
        $s['best'] = $space->finish($before, $s['best'], $from, $split);
        $s['phase'] = 'test';
        return false;
    }

    /** Sınav sonucunu yazar ve aday sürümü oluşturur. @param array<string, mixed> $job */
    private function propose(array $job): void
    {
        $rows = $job['state']['rows'];
        $loss = static fn (array $p, int $actual): float => -log(max(1e-9, $p[$actual]));
        $gains = array_map(static fn (array $row): float => array_sum(array_map(static fn (array $m): float => $loss($m['old'], $m['actual']) - $loss($m['new'], $m['actual']), $row)), $rows);
        $all = Paired::test($gains) ?? ['mean' => 0.0, 'p' => 1.0];
        $better = $all['mean'] > 0;
        $this->db->transaction(function () use ($job, $rows, $loss, $all, $better): void {
            if ($this->db->value('SELECT status FROM model_searches WHERE id = ? FOR UPDATE', [$job['id']]) !== 'running') {
                return; // Bu arada durdurulmuş
            }
            $old = $this->db->row('SELECT * FROM model_versions WHERE id = ?', [$job['baseline_version_id']]);
            $numbers = array_map(static fn (array $r): int => (int) explode('.', $r['version'])[1], $this->db->rows('SELECT version FROM model_versions WHERE sport_id = ? AND name = ?', [$old['sport_id'], $old['name']]));
            $this->db->run('INSERT INTO model_versions (sport_id, name, version, status, description, trained_from, trained_to, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$old['sport_id'], $old['name'], '1.' . (max($numbers) + 1), $better ? 'candidate' : 'retired',
                $old['description'], $job['train_from'], gmdate('Y-m-d', strtotime($job['test_from'] . ' UTC') - 86400), utc_now()]);
            $id = (int) $this->db->pdo->lastInsertId();
            foreach ($job['state']['best'] as $key => $value) {
                $this->db->run('INSERT INTO model_parameters (model_version_id, param_key, param_value) VALUES (?, ?, ?)', [$id, $key, $value]);
            }
            $markets = array_column($this->db->rows('SELECT id, code FROM markets WHERE sport_id = ?', [$old['sport_id']]), 'id', 'code');
            $write = fn (?int $market, ?float $brier, ?float $log, float $p, ?array $detail) => $this->db->run('INSERT INTO model_evaluations (model_version_id, baseline_version_id, market_id, test_from, test_to, sample_size, brier, log_loss, p_value, calibration, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $old['id'], $market, $job['test_from'], gmdate('Y-m-d', strtotime($job['test_to'] . ' UTC') - 86400), count($rows), $brier === null ? null : round($brier, 8), $log === null ? null : round($log, 8), round($p, 8), $detail === null ? null : self::encode($detail), utc_now()]);
            foreach (array_keys($rows[0]) as $code) {
                $list = array_column($rows, $code);
                $score = static fn (string $which): array => FootballBacktest::score(array_map(static fn (array $m): array => [$m[$which], $m['actual']], $list));
                [$new, $before, $plain] = [$score('new'), $score('old'), $score('plain')];
                $detail = ['base_brier' => round($plain['brier'], 4), 'base_log_loss' => round($plain['log_loss'], 4), 'old_brier' => round($before['brier'], 5), 'old_log_loss' => round($before['log_loss'], 5), 'bins' => $new['calibration']];
                if (isset($list[0]['errors'])) {
                    $typical = static fn (int $i): float => round(sqrt(array_sum(array_map(static fn (array $m): float => $m['errors'][$i], $list)) / count($list)), 2);
                    $detail += ['error' => $typical(1), 'old_error' => $typical(0), 'base_error' => $typical(2)];
                }
                $write((int) $markets[$code], $new['brier'], $new['log_loss'], Paired::test(array_map(static fn (array $m): float => $loss($m['old'], $m['actual']) - $loss($m['new'], $m['actual']), $list))['p'], $detail);
            }
            $write(null, null, null, $all['p'], null);
            $this->finish($job, $id, $better ? 'Yeni sürüm sınavda eskisinden iyi çıktı.' : 'Eski maçlarda iyi görünen ayarlar son maçlarda daha kötü çıktı. Yeni sürüm elendi, etkin sürüm kalıyor.');
        });
    }

    /** @param array<string, mixed> $job */
    private function finish(array $job, ?int $candidate, string $message): void
    {
        $this->db->run("UPDATE model_searches SET status = 'done', candidate_version_id = ?, message = ?, state = ?, finished_at = ? WHERE id = ? AND status = 'running'",
            [$candidate, $message, self::encode(array_diff_key($job['state'], ['rows' => 0])), utc_now(), $job['id']]);
    }

    /** Sınav dün biter; bugünün maçları henüz tamamlanmamış olabilir. @return array{train_from: string, test_from: string, test_to: string} */
    private static function period(): array
    {
        $day = static fn (int $ago): string => gmdate('Y-m-d', time() - $ago * 86400);
        return ['train_from' => $day(self::TEST_DAYS + self::TRAIN_DAYS), 'test_from' => $day(self::TEST_DAYS), 'test_to' => $day(0)];
    }

    private function count(string $sport, string $from, string $to): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id WHERE q.code = ? AND l.is_active = 1 AND m.status = 'finished' AND m.match_date >= ? AND m.match_date < ?", [$sport, $from, $to]);
    }

    private static function space(string $sport): SearchSpace
    {
        return $sport === 'football' ? new FootballSearch() : new NbaSearch();
    }

    /** @param array<string, mixed> $data */
    private static function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** Aynı anda tek adım çalışır. */
    private function locked(callable $work, mixed $busy): mixed
    {
        if ((int) $this->db->value("SELECT GET_LOCK('bet_scai_model', 0)") !== 1) {
            return $busy;
        }
        try {
            return $work();
        } finally {
            $this->db->value("SELECT RELEASE_LOCK('bet_scai_model')");
        }
    }
}
