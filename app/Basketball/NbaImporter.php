<?php
declare(strict_types=1);

namespace App\Basketball;

use App\Core\Database;
use App\Football\DataFiles;

/** NBA maçlarını kaydeder. Maçlar kaynağın numarasıyla tanınır; ertelenen maçın tarihi aynı kayıtta değişir. */
final class NbaImporter
{
    /** @var array<int, int> */
    private array $teams = [];
    private int $sourceId;

    public function __construct(private readonly Database $db)
    {
        $this->sourceId = (int) $db->value('SELECT id FROM data_sources WHERE code = ?', [NbaFiles::SOURCE]);
    }

    /** @param list<NbaGame> $games */
    public function import(array $games, int $season): string
    {
        return $this->db->transaction(function () use ($games, $season): string {
            $seasonId = $this->season($season);
            $new = $changed = $results = 0;
            foreach ($games as $g) {
                $values = [
                    'season_id' => $seasonId, 'home_team_id' => $this->team($g->home), 'away_team_id' => $this->team($g->away), 'match_date' => $g->date, 'kickoff_at' => $g->kickoff,
                    'date_confirmed' => 1, 'status' => $g->status, 'stage' => $g->playoffs ? 'playoffs' : 'regular', 'home_score' => $g->homeScore, 'away_score' => $g->awayScore,
                    'home_score_regular' => $g->homeRegular, 'away_score_regular' => $g->awayRegular,
                ];
                $row = $this->db->row("SELECT m.* FROM matches m JOIN external_ids x ON x.entity_id = m.id WHERE x.data_source_id = ? AND x.entity_type = 'match' AND x.external_id = ?", [$this->sourceId, (string) $g->id]);
                if ($row === null) {
                    $this->db->run('INSERT INTO matches (' . implode(', ', array_keys($values)) . ', data_source_id, fetched_at) VALUES (' . str_repeat('?, ', count($values)) . '?, ?)', [...array_values($values), $this->sourceId, utc_now()]);
                    $this->remember('match', (int) $this->db->pdo->lastInsertId(), (string) $g->id);
                    $new++;
                } elseif (array_map(strval(...), $values) !== array_map(strval(...), array_replace($values, array_intersect_key($row, $values)))) {
                    if ($row['status'] === 'finished' && $g->status !== 'finished') {
                        continue; // Bilinen sonuç geri alınmaz.
                    }
                    $this->db->run('UPDATE matches SET ' . implode(' = ?, ', array_keys($values)) . ' = ?, fetched_at = ? WHERE id = ?', [...array_values($values), utc_now(), $row['id']]);
                    $changed++;
                }
                $results += (int) ($g->status === 'finished' && ($row === null || $row['status'] !== 'finished'));
            }
            return $games === [] ? 'Bu tarihlerde maç yok.' : count($games) . " maç okundu: $new yeni kayıt, $changed güncelleme, $results yeni sonuç.";
        });
    }

    /** @param array{id: int, name: string, conference: string} $team */
    private function team(array $team): int
    {
        if (!isset($this->teams[$team['id']])) {
            $id = $this->db->value("SELECT entity_id FROM external_ids WHERE data_source_id = ? AND entity_type = 'team' AND external_id = ?", [$this->sourceId, 'NBA:' . $team['id']]);
            if ($id === false) {
                $this->db->run("INSERT INTO teams (sport_id, name, normalized_name, country, conference) SELECT id, ?, ?, 'ABD', ? FROM sports WHERE code = 'basketball'", [$team['name'], mb_strtolower($team['name']), $team['conference'] ?: null]);
                $id = (int) $this->db->pdo->lastInsertId();
                $this->remember('team', $id, 'NBA:' . $team['id']);
            }
            $this->teams[$team['id']] = (int) $id;
        }
        return $this->teams[$team['id']];
    }

    private function season(int $start): int
    {
        $this->db->run("INSERT IGNORE INTO seasons (league_id, label) SELECT l.id, ? FROM leagues l JOIN sports p ON p.id = l.sport_id WHERE p.code = 'basketball' AND l.code = 'NBA'", [DataFiles::label($start)]);
        return (int) $this->db->value("SELECT s.id FROM seasons s JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id WHERE p.code = 'basketball' AND l.code = 'NBA' AND s.label = ?", [DataFiles::label($start)]);
    }

    private function remember(string $type, int $id, string $externalId): void
    {
        $this->db->run('INSERT INTO external_ids (data_source_id, entity_type, entity_id, external_id, created_at) VALUES (?, ?, ?, ?, ?)', [$this->sourceId, $type, $id, $externalId, utc_now()]);
    }
}
