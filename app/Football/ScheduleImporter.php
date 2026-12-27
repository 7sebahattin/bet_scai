<?php
declare(strict_types=1);

namespace App\Football;

use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * openfootball sezon programını işler. Yalnızca hangi maçın yaklaşık ne zaman oynanacağı alınır;
 * skorlar tek kaynaktan (football-data.co.uk) gelsin diye buradaki skorlar kullanılmaz.
 */
final class ScheduleImporter
{
    private readonly int $sourceId;
    private readonly int $resultsSourceId;

    public function __construct(private readonly Database $db)
    {
        $this->sourceId = (int) $db->value("SELECT id FROM data_sources WHERE code = 'openfootball'");
        $this->resultsSourceId = (int) $db->value("SELECT id FROM data_sources WHERE code = 'football_data_uk'");
    }

    public function import(string $content, string $league, int $season): string
    {
        $fixtures = str_starts_with(ltrim($content), '{') ? $this->parseJson($content) : $this->parseText($content, $season);
        if ($fixtures === []) {
            throw new FormatError('Dosyada maç bulunamadı.');
        }
        return $this->db->transaction(fn (): string => $this->save($fixtures, $league, $season));
    }

    /** @param list<array{string, ?string, string, string}> $fixtures */
    private function save(array $fixtures, string $league, int $season): string
    {
        $teams = new TeamDirectory($this->db);
        $zone = new DateTimeZone(DataFiles::LEAGUES[$league][1]);
        $seasonId = SeasonStore::id($this->db, $league, $season);
        $existing = [];
        foreach ($this->db->rows('SELECT id, home_team_id, away_team_id, match_date, kickoff_at, data_source_id FROM matches WHERE season_id = ?', [$seasonId]) as $m) {
            $existing[$m['home_team_id'] . '-' . $m['away_team_id']] = $m;
        }
        $ids = [];
        $new = $changed = $skipped = 0;
        foreach ($fixtures as [$date, $time, $homeName, $awayName]) {
            foreach ([$homeName, $awayName] as $name) {
                $ids[$name] ??= $teams->fromSchedule($this->sourceId, $this->resultsSourceId, $league, $name) ?? 0;
            }
            [$home, $away] = [$ids[$homeName], $ids[$awayName]];
            if ($home === 0 || $away === 0 || $home === $away) {
                $skipped++;
                continue;
            }
            $kickoff = $time === null ? null : (new DateTimeImmutable("$date $time", $zone))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $match = $existing["$home-$away"] ?? null;
            if ($match === null) {
                $this->db->run('INSERT INTO matches (season_id, home_team_id, away_team_id, match_date, kickoff_at, date_confirmed, data_source_id, fetched_at)
                    VALUES (?, ?, ?, ?, ?, 0, ?, ?)', [$seasonId, $home, $away, $date, $kickoff, $this->sourceId, utc_now()]);
                $existing["$home-$away"] = ['data_source_id' => 0];
                $new++;
            } elseif ((int) $match['data_source_id'] === $this->sourceId && ($match['match_date'] !== $date || $match['kickoff_at'] !== $kickoff)) {
                // football-data'dan gelen kesin tarih ve sonuçların üzerine yazılmaz.
                $this->db->run('UPDATE matches SET match_date = ?, kickoff_at = ?, fetched_at = ? WHERE id = ?', [$date, $kickoff, utc_now(), $match['id']]);
                $changed++;
            }
        }
        return count($fixtures) . " maç okundu: $new yeni, $changed güncellendi" . ($skipped > 0 ? ", $skipped maç takım adı eşleşmediği için atlandı" : '') . '.';
    }

    /** @return list<array{string, ?string, string, string}> */
    private function parseJson(string $content): array
    {
        $data = json_decode($content, true);
        if (!is_array($data) || !is_array($data['matches'] ?? null)) {
            throw new FormatError('Sezon programı okunamadı.');
        }
        $fixtures = [];
        foreach ($data['matches'] as $match) {
            $time = (string) ($match['time'] ?? '');
            if (isset($match['date'], $match['team1'], $match['team2']) && preg_match('/^\d{4}-\d\d-\d\d$/', (string) $match['date'])) {
                $fixtures[] = [$match['date'], preg_match('/^\d\d:\d\d$/', $time) ? $time : null, (string) $match['team1'], (string) $match['team2']];
            }
        }
        return $fixtures;
    }

    /** @return list<array{string, ?string, string, string}> */
    private function parseText(string $content, int $season): array
    {
        $fixtures = [];
        $date = $time = null;
        foreach (preg_split('/\R/', $content) as $line) {
            if (preg_match('/^(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun) ([A-Z][a-z]{2}) (\d{1,2})(?: \d{4})?\s*$/', $line, $m)) {
                $month = (int) date('n', (int) strtotime("1 $m[1] 2000"));
                $date = sprintf('%d-%02d-%02d', $month < 7 ? $season + 1 : $season, $month, $m[2]);
                $time = null;
            } elseif ($date !== null && preg_match('/^\s+(?:(\d\d:\d\d)\s+)?([^\s(].*?)\s{2,}(?:v|\d+-\d+(?: \(\d+-\d+\))?)\s{2,}(\S.*?)\s*$/u', $line, $m)) {
                // Saat, aynı gün içinde yenisi yazılana kadar geçerlidir.
                $time = $m[1] !== '' ? $m[1] : $time;
                $fixtures[] = [$date, $time, $m[2], $m[3]];
            }
        }
        return $fixtures;
    }
}
