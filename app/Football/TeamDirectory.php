<?php
declare(strict_types=1);

namespace App\Football;

use App\Core\Database;

/** Kaynaklardaki takım adlarını tek takım kaydına bağlar. */
final class TeamDirectory
{
    /** @var array<string, array<string, array{0: string, 1: ?string}>> */
    private array $names;
    /** @var array<string, int> */
    private array $cache = [];

    public function __construct(private readonly Database $db)
    {
        $this->names = require APP_ROOT . '/app/Data/football_teams.php';
    }

    /** football-data adı; takım yoksa oluşturulur. */
    public function fromResults(int $sourceId, string $league, string $name): int
    {
        $key = "$league:$name";
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $id = $this->find($sourceId, $key);
        if ($id === null) {
            $this->db->run(
                'INSERT INTO teams (sport_id, name, normalized_name, country) SELECT sport_id, ?, ?, country FROM leagues WHERE code = ?',
                [$this->names[$league][$name][0] ?? $name, mb_strtolower($name), $league],
            );
            $id = (int) $this->db->pdo->lastInsertId();
            $this->link($sourceId, $key, $id);
        }
        return $this->cache[$key] = $id;
    }

    /** openfootball adı; eşleşme yoksa null döner ve ad, elle eşleştirme listesine yazılır. */
    public function fromSchedule(int $sourceId, int $resultsSourceId, string $league, string $name): ?int
    {
        $key = "$league:$name";
        $id = $this->find($sourceId, $key);
        if ($id !== null) {
            return $id;
        }
        foreach ($this->names[$league] ?? [] as $resultsName => [, $scheduleName]) {
            if ($scheduleName === $name) {
                $id = $this->fromResults($resultsSourceId, $league, (string) $resultsName);
                $this->link($sourceId, $key, $id);
                return $id;
            }
        }
        $this->db->run('INSERT INTO unmatched_teams (data_source_id, league_id, external_name, seen_at) SELECT ?, id, ?, ? FROM leagues WHERE code = ?
            ON DUPLICATE KEY UPDATE seen_at = VALUES(seen_at)', [$sourceId, $name, utc_now(), $league]);
        return null;
    }

    public function link(int $sourceId, string $key, int $teamId): void
    {
        $this->db->run("INSERT INTO external_ids (data_source_id, entity_type, entity_id, external_id, created_at) VALUES (?, 'team', ?, ?, ?)", [$sourceId, $teamId, $key, utc_now()]);
    }

    private function find(int $sourceId, string $key): ?int
    {
        // İkili karşılaştırma: "Çorum" ile "Corum" aynı sayılmasın.
        $id = $this->db->value("SELECT entity_id FROM external_ids WHERE data_source_id = ? AND entity_type = 'team' AND external_id = ? AND BINARY external_id = ?", [$sourceId, $key, $key]);
        return $id === false ? null : (int) $id;
    }
}
