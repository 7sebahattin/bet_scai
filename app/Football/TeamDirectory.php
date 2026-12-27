<?php
declare(strict_types=1);

namespace App\Football;

use App\Core\Database;

/** Kaynaklardaki takım adlarını tek takım kaydına bağlar. */
final class TeamDirectory
{
    /** @var array<string, array<string, array{0: string, 1: list<string>}>> */
    private array $names;
    /** @var array<string, int> "kaynak:lig:ad" => takım */
    private array $cache = [];

    public function __construct(private readonly Database $db)
    {
        $this->names = require APP_ROOT . '/app/Data/football_teams.php';
    }

    /** openfootball adı; takım yoksa oluşturulur. */
    public function main(string $league, string $name): int
    {
        return $this->cached('openfootball', $league, $name, function () use ($league, $name): int {
            $this->db->run(
                "INSERT INTO teams (sport_id, name, normalized_name, country) SELECT l.sport_id, ?, ?, l.country FROM leagues l JOIN sports s ON s.id = l.sport_id WHERE s.code = 'football' AND l.code = ?",
                [$this->names[$league][$name][0] ?? $name, mb_strtolower($name), $league],
            );
            return (int) $this->db->pdo->lastInsertId();
        });
    }

    /** TheSportsDB adı; eşleşme yoksa null döner ve ad, elle eşleştirme listesine yazılır. */
    public function other(string $league, string $name): ?int
    {
        return $this->cached('thesportsdb', $league, $name, function () use ($league, $name): ?int {
            foreach ($this->names[$league] as $mainName => [, $otherNames]) {
                if (in_array($name, $otherNames, true)) {
                    return $this->main($league, (string) $mainName);
                }
            }
            $this->db->run("INSERT INTO unmatched_teams (data_source_id, league_id, external_name, seen_at)
                SELECT d.id, l.id, ?, ? FROM leagues l JOIN sports s ON s.id = l.sport_id JOIN data_sources d ON d.code = 'thesportsdb' WHERE s.code = 'football' AND l.code = ?
                ON DUPLICATE KEY UPDATE seen_at = VALUES(seen_at)", [$name, utc_now(), $league]);
            return null;
        });
    }

    public function link(string $source, string $league, string $name, int $teamId): void
    {
        $this->db->run("INSERT INTO external_ids (data_source_id, entity_type, entity_id, external_id, created_at) SELECT id, 'team', ?, ?, ? FROM data_sources WHERE code = ?",
            [$teamId, "$league:$name", utc_now(), $source]);
    }

    /** @param callable(): ?int $create */
    private function cached(string $source, string $league, string $name, callable $create): ?int
    {
        $key = "$source:$league:$name";
        if (!isset($this->cache[$key])) {
            $id = $this->db->value("SELECT x.entity_id FROM external_ids x JOIN data_sources d ON d.id = x.data_source_id WHERE d.code = ? AND x.entity_type = 'team' AND x.external_id = ?", [$source, "$league:$name"]);
            if ($id === false) {
                $id = $create();
                if ($id === null) {
                    return null;
                }
                $this->link($source, $league, $name, $id);
            }
            $this->cache[$key] = (int) $id;
        }
        return $this->cache[$key];
    }
}
