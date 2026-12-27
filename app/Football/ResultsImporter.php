<?php
declare(strict_types=1);

namespace App\Football;

use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;

/** football-data.co.uk CSV dosyalarını (sezon sonuçları ve yaklaşan maçlar) işler. */
final class ResultsImporter
{
    /** İşleme kuralları değişirse artırılır; tüm satırlar yeniden işlenir. */
    private const RULES = 'v1';
    /** İstatistik => [ev sahibi sütunu, deplasman sütunu] */
    private const STATS = [
        'HALF_TIME_GOALS' => ['HTHG', 'HTAG'], 'XG' => ['HxG', 'AxG'], 'SHOTS' => ['HS', 'AS'], 'SHOTS_ON_TARGET' => ['HST', 'AST'],
        'CORNERS' => ['HC', 'AC'], 'FOULS' => ['HF', 'AF'], 'YELLOW_CARDS' => ['HY', 'AY'], 'RED_CARDS' => ['HR', 'AR'],
    ];
    /** Şirket => sütun öneki; kapanış oranlarında önekten sonra C gelir. */
    private const BOOKMAKERS = ['B365' => 'B365', 'AVG' => 'Avg'];

    private readonly int $sourceId;
    private readonly TeamDirectory $teams;
    /** @var array<string, int> */
    private array $bookmakers;
    /** @var array<string, int> */
    private array $selections;
    /** @var array<string, int> */
    private array $seasons = [];
    /** @var array<int, array<string, array{id: int, hash: ?string, status: string}>> */
    private array $matches = [];
    /** @var array<string, true> İşlenen dosyanın DataFiles anahtarları */
    private array $fileKeys = [];

    public function __construct(private readonly Database $db)
    {
        $this->sourceId = (int) $db->value("SELECT id FROM data_sources WHERE code = 'football_data_uk'");
        $this->teams = new TeamDirectory($db);
        $this->bookmakers = array_column($db->rows('SELECT code, id FROM bookmakers'), 'id', 'code');
        $this->selections = array_column($db->rows("SELECT CONCAT(m.code, ':', x.code) AS code, x.id FROM market_selections x
            JOIN markets m ON m.id = x.market_id JOIN sports s ON s.id = m.sport_id WHERE s.code = 'football'"), 'id', 'code');
    }

    /** @return list<string> Son işlenen içeriğin hangi dosyalara karşılık geldiği */
    public function fileKeys(): array
    {
        return array_keys($this->fileKeys);
    }

    /** @return string Kullanıcıya gösterilecek özet */
    public function import(string $csv): string
    {
        $this->fileKeys = [];
        $rows = $this->parse($csv);
        $counts = ['new' => 0, 'changed' => 0, 'same' => 0, 'bad' => 0];
        $this->db->transaction(function () use ($rows, &$counts): void {
            foreach ($rows as $row) {
                $counts[$this->importRow($row)]++;
            }
        });
        return count($rows) . ' maç okundu: ' . $counts['new'] . ' yeni, ' . $counts['changed'] . ' güncellendi'
            . ($counts['bad'] > 0 ? ', ' . $counts['bad'] . ' hatalı satır atlandı' : '') . '.';
    }

    /** @return list<array<string, string>> Yalnızca bizim liglerimizin satırları */
    private function parse(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '';
        if (!mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $csv);
        rewind($stream);
        $header = fgetcsv($stream, null, ',', '"', '') ?: [];
        if (array_diff(['Div', 'Date', 'HomeTeam', 'AwayTeam', 'B365H'], $header) !== []) {
            throw new FormatError('Dosya football-data.co.uk biçiminde değil.');
        }
        $rows = [];
        while (($line = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $row = [];
            foreach ($header as $i => $column) {
                $row[(string) $column] = trim((string) ($line[$i] ?? ''));
            }
            if (isset(DataFiles::LEAGUES[$row['Div']])) {
                $rows[] = $row;
            }
        }
        fclose($stream);
        return $rows;
    }

    /** @param array<string, string> $row */
    private function importRow(array $row): string
    {
        $league = $row['Div'];
        $time = $row['Time'] ?? '';
        $uk = new DateTimeZone('Europe/London');
        // Kaynak saatleri İngiltere saatiyle verir.
        $kickoff = DateTimeImmutable::createFromFormat('!d/m/Y H:i', $row['Date'] . ' ' . ($time !== '' ? $time : '12:00'), $uk);
        if ($kickoff === false || $row['HomeTeam'] === '' || $row['AwayTeam'] === '' || $row['HomeTeam'] === $row['AwayTeam']) {
            return 'bad';
        }
        $homeGoals = $this->number($row['FTHG'] ?? '');
        $awayGoals = $this->number($row['FTAG'] ?? '');
        $finished = $homeGoals !== null && $awayGoals !== null;
        $local = $kickoff->setTimezone(new DateTimeZone(DataFiles::LEAGUES[$league][1]));
        $kickoffUtc = $time !== '' ? $kickoff->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null;

        $season = DataFiles::seasonOf($local);
        $this->fileKeys[isset($row['FTHG']) ? DataFiles::resultsKey($league, $season) : 'yaklasan'] = true;
        $seasonId = $this->season($league, $season);
        $home = $this->teams->fromResults($this->sourceId, $league, $row['HomeTeam']);
        $away = $this->teams->fromResults($this->sourceId, $league, $row['AwayTeam']);
        $hash = md5(self::RULES . json_encode($row));
        $existing = $this->matches[$seasonId]["$home-$away"] ?? null;

        if ($existing !== null && ($existing['hash'] === $hash || ($existing['status'] === 'finished' && !$finished))) {
            return 'same';
        }
        $values = [$local->format('Y-m-d'), $kickoffUtc, $finished ? 'finished' : 'scheduled', $homeGoals, $awayGoals, $homeGoals, $awayGoals, $this->sourceId, utc_now(), $hash];
        if ($existing === null) {
            $this->db->run('INSERT INTO matches (season_id, home_team_id, away_team_id, match_date, kickoff_at, status, home_score, away_score,
                home_score_regular, away_score_regular, data_source_id, fetched_at, source_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$seasonId, $home, $away, ...$values]);
            $matchId = (int) $this->db->pdo->lastInsertId();
        } else {
            $matchId = $existing['id'];
            $this->db->run('UPDATE matches SET match_date = ?, kickoff_at = ?, status = ?, home_score = ?, away_score = ?, home_score_regular = ?,
                away_score_regular = ?, data_source_id = ?, fetched_at = ?, source_hash = ?, date_confirmed = 1 WHERE id = ?', [...$values, $matchId]);
        }
        $this->matches[$seasonId]["$home-$away"] = ['id' => $matchId, 'hash' => $hash, 'status' => $finished ? 'finished' : 'scheduled'];
        if ($finished) {
            $this->saveStatistics($matchId, $home, $away, $row);
        }
        $this->saveOdds($matchId, $row, $kickoff, $finished);
        return $existing === null ? 'new' : 'changed';
    }

    private function season(string $league, int $start): int
    {
        $key = "$league-$start";
        if (!isset($this->seasons[$key])) {
            $id = SeasonStore::id($this->db, $league, $start);
            $this->seasons[$key] = $id;
            $this->matches[$id] = [];
            foreach ($this->db->rows('SELECT id, home_team_id, away_team_id, source_hash, status FROM matches WHERE season_id = ?', [$id]) as $m) {
                $this->matches[$id][$m['home_team_id'] . '-' . $m['away_team_id']] = ['id' => (int) $m['id'], 'hash' => $m['source_hash'], 'status' => $m['status']];
            }
        }
        return $this->seasons[$key];
    }

    /** @param array<string, string> $row */
    private function saveStatistics(int $matchId, int $home, int $away, array $row): void
    {
        $values = [];
        foreach (self::STATS as $code => $columns) {
            foreach ([$home, $away] as $i => $teamId) {
                $value = $this->number($row[$columns[$i]] ?? '', $code === 'XG');
                if ($value !== null) {
                    array_push($values, $matchId, $teamId, $code, $value, $this->sourceId, utc_now());
                }
            }
        }
        if ($values !== []) {
            $this->db->run('INSERT INTO match_statistics (match_id, team_id, stat_code, stat_value, data_source_id, fetched_at) VALUES '
                . $this->placeholders(count($values), 6) . ' ON DUPLICATE KEY UPDATE stat_value = VALUES(stat_value), fetched_at = VALUES(fetched_at)', $values);
        }
    }

    /** @param array<string, string> $row */
    private function saveOdds(int $matchId, array $row, DateTimeImmutable $kickoff, bool $finished): void
    {
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);
        $live = !$finished && $now < $kickoff;
        $values = [];
        foreach (self::BOOKMAKERS as $bookmaker => $prefix) {
            foreach ([false, true] as $closing) {
                $p = $prefix . ($closing ? 'C' : '');
                $markets = [
                    [0, ['1X2:HOME' => "{$p}H", '1X2:DRAW' => "{$p}D", '1X2:AWAY' => "{$p}A"]],
                    [2.5, ['TOTAL:OVER' => "$p>2.5", 'TOTAL:UNDER' => "$p<2.5"]],
                ];
                $captured = $closing ? $kickoff : ($live ? $now : $this->collectionTime($kickoff));
                foreach ($markets as [$line, $columns]) {
                    $odds = array_map(fn (string $column): ?float => $this->number($row[$column] ?? '', true), $columns);
                    // Karşılıklı oranlardan biri eksikse market kaydedilmez.
                    if (in_array(null, $odds, true) || min($odds) <= 1) {
                        continue;
                    }
                    // Aynı oranlar yeniden gelirse yeni kayıt açılmaz.
                    $group = md5(json_encode([$matchId, $bookmaker, $closing, $line, array_values($odds)]));
                    foreach ($odds as $selection => $price) {
                        array_push($values, $matchId, $this->bookmakers[$bookmaker], $this->selections[$selection], $line, $price, $group,
                            $captured->setTimezone($utc)->format('Y-m-d H:i:s'), (int) !($live && !$closing), (int) $closing, $this->sourceId);
                    }
                }
            }
        }
        if ($values !== []) {
            $this->db->run('INSERT INTO odds_snapshots (match_id, bookmaker_id, market_selection_id, line_value, decimal_odds, snapshot_group, captured_at,
                captured_estimated, is_closing, data_source_id) VALUES ' . $this->placeholders(count($values), 10) . ' ON DUPLICATE KEY UPDATE decimal_odds = decimal_odds', $values);
        }
    }

    /** Kaynak, ilk oranları cuma ve salı öğleden sonra toplar; kesin saat yazmadığı için maçtan önceki son toplama anı kullanılır. */
    private function collectionTime(DateTimeImmutable $kickoff): DateTimeImmutable
    {
        $time = $kickoff->setTime(15, 0);
        while (!in_array($time->format('N'), ['2', '5'], true) || $time >= $kickoff) {
            $time = $time->modify('-1 day');
        }
        return $time;
    }

    private function number(string $text, bool $decimal = false): int|float|null
    {
        if (!preg_match($decimal ? '/^\d+(\.\d+)?$/' : '/^\d+$/', $text)) {
            return null;
        }
        return $decimal ? (float) $text : (int) $text;
    }

    private function placeholders(int $valueCount, int $columns): string
    {
        return implode(',', array_fill(0, intdiv($valueCount, $columns), '(' . implode(',', array_fill(0, $columns, '?')) . ')'));
    }
}
