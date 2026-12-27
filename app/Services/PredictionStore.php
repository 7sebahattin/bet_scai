<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use RuntimeException;

/** Model sürümü, analiz oturumu ve tahmin kaydı; futbol ve basketbol ortak kullanır. */
final class PredictionStore
{
    /** @var array<string, int> "market:seçenek" => numara */
    private array $selections = [];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed> Kullanılan model sürümü */
    public function version(string $sport): array
    {
        return $this->db->row("SELECT v.* FROM model_versions v JOIN sports s ON s.id = v.sport_id WHERE s.code = ? AND v.status = 'active' ORDER BY v.id DESC LIMIT 1", [$sport])
            ?? throw new RuntimeException("Etkin model yok: $sport");
    }

    /** @return array<string, float> */
    public function parameters(int $versionId): array
    {
        return array_map(floatval(...), array_column($this->db->rows('SELECT param_key, param_value FROM model_parameters WHERE model_version_id = ? AND league_id IS NULL', [$versionId]), 'param_value', 'param_key'));
    }

    /** @return array<string, array<string, mixed>> Sürümün test sonuçları: market kodu => sonuç */
    public function evaluations(int $versionId): array
    {
        $rows = $this->db->rows('SELECT k.code, e.test_from, e.test_to, e.sample_size, e.brier, e.log_loss, e.calibration FROM model_evaluations e JOIN markets k ON k.id = e.market_id
            WHERE e.model_version_id = ? AND e.league_id IS NULL ORDER BY e.id', [$versionId]);
        return array_map(static fn (array $r): array => ['calibration' => json_decode($r['calibration'], true)] + $r, array_column($rows, null, 'code'));
    }

    /** @param array<string, mixed> $filters */
    public function open(int $userId, int $sportId, string $date, array $filters): int
    {
        $this->db->run('INSERT INTO analysis_sessions (user_id, sport_id, target_date, filters, started_at) VALUES (?, ?, ?, ?, ?)', [$userId, $sportId, $date, json_encode($filters, JSON_THROW_ON_ERROR), utc_now()]);
        $session = (int) $this->db->pdo->lastInsertId();
        $this->selections = array_map(intval(...), array_column($this->db->rows("SELECT s.id, CONCAT(k.code, ':', s.code) AS code FROM market_selections s JOIN markets k ON k.id = s.market_id WHERE k.sport_id = ?", [$sportId]), 'id', 'code'));
        return $session;
    }

    public function close(int $session, int $matches): void
    {
        $this->db->run("UPDATE analysis_sessions SET status = 'completed', match_count = ?, finished_at = ? WHERE id = ?", [$matches, utc_now(), $session]);
    }

    /**
     * Maçın bütün seçeneklerini kaydeder; son kayıtla aynıysa yazmaz. Dayanak bilgisi ilk seçenekle birlikte saklanır.
     *
     * @param list<array{0: string, 1: float, 2: float, 3?: float}> $options "market:seçenek", çizgi, olasılık, iade olasılığı
     */
    public function save(int $session, int $versionId, int $matchId, array $options, string $confidence, float $minimum, string $features, string $source): bool
    {
        $format = static fn (string $code, float $line, float $p): string => $code . '|' . number_format($line, 2, '.', '') . '|' . number_format($p, 8, '.', '');
        $new = array_map(static fn (array $o): string => $format($o[0], $o[1], $o[2]), $options);
        $last = array_map(static fn (array $r): string => $format($r['code'], (float) $r['line_value'], (float) $r['probability']), $this->db->rows("SELECT CONCAT(k.code, ':', s.code) AS code, p.line_value, p.probability
            FROM predictions p JOIN market_selections s ON s.id = p.market_selection_id JOIN markets k ON k.id = s.market_id WHERE p.match_id = ? AND p.model_version_id = ?
            AND p.analysis_session_id = (SELECT MAX(analysis_session_id) FROM predictions WHERE match_id = ? AND model_version_id = ?)", [$matchId, $versionId, $matchId, $versionId]));
        sort($new);
        sort($last);
        if ($new === $last) {
            return false;
        }
        foreach ($options as $i => $option) {
            [$code, $line, $p] = $option;
            $push = $option[3] ?? 0.0;
            $this->db->run('INSERT INTO predictions (analysis_session_id, match_id, model_version_id, market_selection_id, line_value, probability, push_probability, fair_odds, confidence, passed_filters, data_cutoff_at, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$session, $matchId, $versionId, $this->selections[$code], $line, number_format($p, 8, '.', ''), number_format($push, 8, '.', ''),
                number_format((1 - $push) / $p, 4, '.', ''), $confidence, (int) ($p >= $minimum), utc_now(), utc_now()]);
            if ($i === 0) {
                $this->db->run("INSERT INTO prediction_features (prediction_id, features, feature_version, source_summary) VALUES (?, ?, '1', ?)", [(int) $this->db->pdo->lastInsertId(), $features, $source]);
            }
        }
        return true;
    }
}
