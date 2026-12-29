<?php
declare(strict_types=1);

namespace App\Odds;

use App\Core\Database;

/** OddsPapi'deki maçları kendi maçlarımıza bağlar, güncel ve geçmiş oranlarını kaydeder. */
final class OddsPapiImporter
{
    /** Bir adımda art arda bu kadar başarısız denemeden sonra o şirketlerden vazgeçilir. */
    private const ATTEMPTS = 3;
    private const RETRY_HOURS = 20;
    private const FINAL_DAYS = 5;
    /** Kaynak, biten maçın geçmişini hemen vermeyebilir. */
    private const SETTLED_HOURS = 6;

    public function __construct(private readonly Database $db)
    {
    }

    /** @param list<array{id: string, home: list<string>, away: list<string>, start: int}> $fixtures */
    public function link(array $fixtures, string $league): string
    {
        $matches = $this->db->rows("SELECT m.id, m.home_team_id, m.away_team_id, m.kickoff_at, COALESCE(m.kickoff_at, CONCAT(m.match_date, ' 15:00:00')) AS start FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id
            WHERE l.code = ? AND m.match_date >= ?", [$league, gmdate('Y-m-d', strtotime(OddsPapi::ARCHIVE_FROM . ' UTC') - 2 * 86400)]);
        $days = [];
        foreach ($matches as $m) {
            $days[intdiv((int) strtotime($m['start'] . ' UTC'), 86400)][] = $m;
        }
        $importer = new OddsImporter($this->db);
        $linked = 0;
        $missing = [];
        $this->db->transaction(function () use ($fixtures, $days, $importer, &$linked, &$missing): void {
            foreach ($fixtures as $f) {
                $day = intdiv($f['start'], 86400);
                $near = array_merge(...array_map(static fn (int $d): array => $days[$d] ?? [], range($day - 2, $day + 2)));
                $match = null;
                // Önce tam ad ve kısa ad denenir; ikisi de tutmazsa aynı saatte tek takımın tutması yeter.
                foreach ([[0, false], [1, false], [0, true], [1, true]] as [$name, $oneTeam]) {
                    $match ??= $importer->find($near, ['home' => $f['home'][$name] ?? $f['home'][0], 'away' => $f['away'][$name] ?? $f['away'][0], 'start' => $f['start']], $oneTeam)[0];
                }
                if ($match === null) {
                    $missing[] = $f['home'][0] . ' - ' . $f['away'][0];
                    continue;
                }
                $this->db->run('INSERT INTO odds_archive (match_id, external_id, starts_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE starts_at = IF(external_id = VALUES(external_id), VALUES(starts_at), starts_at)', [$match, $f['id'], gmdate('Y-m-d H:i:s', $f['start'])]);
                $linked++;
            }
        });
        return "$linked maç bağlandı." . ($missing === [] ? '' : ' Eşleşmeyen ' . count($missing) . ': ' . implode(', ', array_slice($missing, 0, 5)) . '.');
    }

    /** @param array<string, list<array{market: string, line: float, odds: array<string, float>}>> $odds OddsPapiReader::odds çıktısı */
    public function save(array $odds): string
    {
        $book = new OddsBook($this->db);
        $saved = 0;
        foreach ($this->db->rows("SELECT a.match_id, a.external_id FROM odds_archive a JOIN matches m ON m.id = a.match_id WHERE m.status = 'scheduled' AND (m.kickoff_at IS NULL OR m.kickoff_at > ?)", [utc_now()]) as $row) {
            if (isset($odds[$row['external_id']])) {
                $this->db->transaction(static function () use ($book, $row, $odds): void {
                    foreach ($odds[$row['external_id']] as $o) {
                        $book->save((int) $row['match_id'], 'pinnacle', $o['market'], $o['line'], $o['odds'], OddsPapi::SOURCE);
                    }
                });
                $saved++;
            }
        }
        return "$saved maçın Pinnacle oranı kaydedildi.";
    }

    /** Geçmiş oranı indirilecek sıradaki maç: önce ilk şirket takımı, içinde futbol ve en yeni maç. @return array<string, mixed>|null */
    public function next(): ?array
    {
        return $this->db->row("SELECT a.match_id, a.external_id, a.starts_at, a.step, q.code AS sport FROM odds_archive a JOIN matches m ON m.id = a.match_id JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports q ON q.id = l.sport_id
            WHERE a.step < ? AND m.status = 'finished' AND l.is_active = 1 AND a.starts_at < ? AND (a.attempts = 0 OR a.checked_at < ?)
            ORDER BY a.step, q.code = 'football' DESC, a.starts_at DESC LIMIT 1", [count(OddsPapi::ARCHIVE_SETS), gmdate('Y-m-d H:i:s', time() - self::SETTLED_HOURS * 3600), gmdate('Y-m-d H:i:s', time() - self::RETRY_HOURS * 3600)]);
    }

    /**
     * @param array<string, string> $books Kaynaktaki kod => bizdeki kod
     * @param array<string, list<array<string, mixed>>> $history OddsPapiReader::history çıktısı
     */
    public function store(int $matchId, array $books, array $history): void
    {
        $text = static fn (?array $odds): ?string => $odds === null ? null : implode('|', $odds);
        $this->db->transaction(function () use ($matchId, $books, $history, $text): void {
            foreach (array_intersect_key($history, $books) as $slug => $markets) {
                foreach ($markets as $m) {
                    $this->db->run('INSERT INTO odds_history (match_id, bookmaker_id, market_id, line_value, first_odds, first_at, day_odds, closing_odds)
                        SELECT x.id, b.id, k.id, ?, ?, ?, ?, ? FROM matches x JOIN teams t ON t.id = x.home_team_id JOIN markets k ON k.sport_id = t.sport_id AND k.code = ? JOIN bookmakers b ON b.code = ? WHERE x.id = ?
                        ON DUPLICATE KEY UPDATE first_odds = VALUES(first_odds), first_at = VALUES(first_at), day_odds = VALUES(day_odds), closing_odds = VALUES(closing_odds)',
                        [$m['line'], $text($m['first']), $m['first_at'] === null ? null : gmdate('Y-m-d H:i:s', $m['first_at']), $text($m['day']), $text($m['closing']), $m['market'], $books[$slug], $matchId]);
                }
            }
            $this->db->run('UPDATE odds_archive SET step = step + 1, attempts = 0, checked_at = ? WHERE match_id = ?', [utc_now(), $matchId]);
        });
    }

    /** Alınamayan maç ertesi gün yeniden denenir, olmazsa o şirketler atlanır. $missing: kaynak geçmişin olmadığını söyledi; eski maçta yeniden sorulmaz. */
    public function failed(int $matchId, bool $missing): void
    {
        $limit = $missing && (int) $this->db->value('SELECT COUNT(*) FROM odds_archive WHERE match_id = ? AND starts_at < ?', [$matchId, gmdate('Y-m-d H:i:s', time() - self::FINAL_DAYS * 86400)]) > 0 ? 1 : self::ATTEMPTS;
        $this->db->run('UPDATE odds_archive SET step = IF(attempts + 1 >= ?, step + 1, step), attempts = IF(attempts + 1 >= ?, 0, attempts + 1), checked_at = ? WHERE match_id = ?', [$limit, $limit, utc_now(), $matchId]);
    }
}
