<?php
declare(strict_types=1);

namespace App\Football;

use App\Core\Database;

/** Okunan maçları kaydeder. Bir sezonda iki takım aynı sahada bir kez oynar; tarih değişse de aynı kayıt güncellenir. */
final class MatchImporter
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param list<MatchData> $matches @return string Kullanıcıya gösterilecek özet */
    public function import(array $matches, string $source, string $league, int $season): string
    {
        if ($matches === []) {
            throw new FormatError('Kaynakta bu dönem için maç yok.');
        }
        return $this->db->transaction(fn (): string => $this->save($matches, $source, $league, $season));
    }

    /** @param list<MatchData> $matches */
    private function save(array $matches, string $source, string $league, int $season): string
    {
        $teams = new TeamDirectory($this->db);
        $sourceId = (int) $this->db->value('SELECT id FROM data_sources WHERE code = ?', [$source]);
        $seasonId = SeasonStore::id($this->db, $league, $season);
        $existing = [];
        foreach ($this->db->rows('SELECT m.*, d.code AS source FROM matches m JOIN data_sources d ON d.id = m.data_source_id WHERE m.season_id = ?', [$seasonId]) as $row) {
            $existing[$row['home_team_id'] . '-' . $row['away_team_id']] = $row;
        }
        $new = $changed = $results = $skipped = 0;
        foreach ($matches as $match) {
            [$home, $away] = $source === 'openfootball'
                ? [$teams->main($league, $match->home), $teams->main($league, $match->away)]
                : [$teams->other($league, $match->home), $teams->other($league, $match->away)];
            if ($home === null || $away === null || $home === $away) {
                $skipped++;
                continue;
            }
            $row = $existing["$home-$away"] ?? null;
            if ($row !== null && !$this->mayReplace($row, $match, $source)) {
                if ($row['round'] === null) {
                    $this->db->run('UPDATE matches SET round = ? WHERE id = ?', [$match->round, $row['id']]);
                }
                continue;
            }
            $values = [
                'round' => $match->round, 'match_date' => $match->localDate, 'kickoff_at' => $match->kickoff, 'date_confirmed' => (int) $match->dateConfirmed,
                'status' => $match->finished() ? 'finished' : 'scheduled', 'home_score' => $match->homeScore, 'away_score' => $match->awayScore,
                'home_score_regular' => $match->homeScore, 'away_score_regular' => $match->awayScore, 'data_source_id' => $sourceId,
            ];
            if ($row === null) {
                $this->db->run('INSERT INTO matches (' . implode(', ', array_keys($values)) . ', season_id, home_team_id, away_team_id, fetched_at) VALUES ('
                    . str_repeat('?, ', count($values)) . '?, ?, ?, ?)', [...array_values($values), $seasonId, $home, $away, utc_now()]);
                $new++;
            } elseif (array_map(strval(...), $values) !== array_map(strval(...), array_intersect_key(array_replace($values, $row), $values))) {
                $this->db->run('UPDATE matches SET ' . implode(' = ?, ', array_keys($values)) . ' = ?, fetched_at = ? WHERE id = ?', [...array_values($values), utc_now(), $row['id']]);
                $changed++;
            }
            $results += (int) ($match->finished() && ($row === null || $row['status'] !== 'finished'));
        }
        return count($matches) . " maç okundu: $new yeni kayıt, $changed güncelleme, $results yeni sonuç"
            . ($skipped > 0 ? ". $skipped maç, takım adı eşleşmediği için atlandı" : '') . '.';
    }

    /** @param array<string, mixed> $row */
    private function mayReplace(array $row, MatchData $match, string $source): bool
    {
        if ($row['source'] === $source) {
            return $match->finished() || $row['status'] !== 'finished';
        }
        if ($row['status'] === 'finished') {
            return false; // Sonucu ilk veren kaynak esas alınır.
        }
        // Sezon programı, TheSportsDB'nin güncel tarihini yalnızca sonuç getirdiğinde değiştirir.
        return $source !== 'openfootball' || $match->finished() || $row['source'] === 'football_data_uk';
    }
}
