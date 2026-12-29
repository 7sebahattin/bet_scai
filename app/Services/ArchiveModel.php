<?php
declare(strict_types=1);

namespace App\Services;

use App\Analytics\FootballBacktest;
use App\Analytics\NbaBacktest;
use App\Core\Database;

/** Geçmiş oranı inen maçlara, maç gününden önceki sonuçlarla geriye dönük tahmin yazar. Etkin sürüm değişirse yeniden hesaplar. */
final class ArchiveModel
{
    /** Bir adımda hesaplanan gün sayısı */
    private const DAYS = 30;

    public function __construct(private readonly Database $db)
    {
    }

    /** Süre dolunca durur, kalanını sonraki tur alır. */
    public function update(int $end): void
    {
        $store = new PredictionStore($this->db);
        foreach (['football', 'basketball'] as $sport) {
            $version = (int) $store->version($sport)['id'];
            $params = $store->parameters($version);
            $known = [];
            while (time() < $end && ($next = $this->db->row("SELECT s.league_id, MIN(m.match_date) AS date FROM odds_archive a JOIN matches m ON m.id = a.match_id JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
                WHERE q.code = ? AND m.status = 'finished' AND a.step > 0 AND (a.model_version_id IS NULL OR a.model_version_id <> ?) GROUP BY s.league_id ORDER BY s.league_id LIMIT 1", [$sport, $version])) !== null) {
                $league = (int) $next['league_id'];
                $matches = $known[$league] ??= KnownResults::league($this->db, $league);
                $from = KnownResults::day($next['date']);
                $rows = $sport === 'football' ? self::football($matches, $from, $from + self::DAYS, $params) : self::basketball($matches, $from, $from + self::DAYS, $params);
                $this->db->transaction(function () use ($rows, $league, $from, $version): void {
                    // Tahmini üretilemeyen maç da işaretlenir; yoksa sürekli aynı gün hesaplanırdı.
                    $this->db->run('UPDATE odds_archive a JOIN matches m ON m.id = a.match_id JOIN seasons s ON s.id = m.season_id SET a.model_version_id = ?, a.model_probabilities = NULL
                        WHERE s.league_id = ? AND a.step > 0 AND m.match_date >= ? AND m.match_date < ?', [$version, $league, gmdate('Y-m-d', $from * 86400), gmdate('Y-m-d', ($from + self::DAYS) * 86400)]);
                    foreach ($rows as $id => $probabilities) {
                        $this->db->run('UPDATE odds_archive SET model_probabilities = ? WHERE match_id = ? AND step > 0', [json_encode(array_map(static fn (array $p): array => array_map(static fn (float $v): float => round($v, 6), $p), $probabilities), JSON_THROW_ON_ERROR), $id]);
                    }
                });
            }
        }
    }

    /** @param list<array<string, int>> $matches @param array<string, float> $params @return array<int, array<string, list<float>>> Maç => market => seçenek olasılıkları */
    private static function football(array $matches, int $from, int $to, array $params): array
    {
        $rows = [];
        foreach (FootballBacktest::days($matches, $from, $to, $params, true) as ['match' => $m, 'prediction' => $p]) {
            $rows[$m['id']] = ['1X2' => $p['result'], 'TOTAL' => [$p['over'], 1 - $p['over']], 'BTTS' => [$p['both'], 1 - $p['both']]];
        }
        return $rows;
    }

    /** @param list<array<string, int>> $matches @param array<string, float> $params @return array<int, array<string, list<float>>> */
    private static function basketball(array $matches, int $from, int $to, array $params): array
    {
        $matches = array_values(array_filter($matches, static fn (array $m): bool => $m['day'] < $to));
        $ids = array_column(array_filter($matches, static fn (array $m): bool => $m['day'] >= $from), 'id');
        return array_combine($ids, array_map(static fn (array $r): array => ['HANDICAP' => [$r['home_win'], 1 - $r['home_win']]], NbaBacktest::run($matches, $from, $params)));
    }
}
