<?php
declare(strict_types=1);

namespace App\Services;

use App\Analytics\Paired;
use App\Core\Database;
use App\Odds\OddsBook;
use App\Odds\Value;

/**
 * Kasa ve gerçek bahisler. Bakiye hareketlerin toplamıdır; hareket silinmez, düzeltme yeni hareket olur.
 * Model tahminleri burada tutulmaz: bahis yalnızca o andaki model olasılığını not eder.
 */
final class BetService
{
    public const PAGE_SIZE = 40;
    public const STATUSES = ['pending' => 'Bekliyor', 'won' => 'Kazandı', 'lost' => 'Kaybetti', 'void' => 'İade'];
    /** Bir birimin kasaya oranı bunu aşarsa uyarılır. */
    public const SAFE_UNIT = 0.02;

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null Açık kasa, bakiyesiyle */
    public function bankroll(): ?array
    {
        return $this->db->row('SELECT b.*, (SELECT COALESCE(SUM(t.amount), 0) FROM bankroll_transactions t WHERE t.bankroll_id = b.id) AS balance,
            (SELECT COALESCE(SUM(x.stake), 0) FROM bets x WHERE x.bankroll_id = b.id AND x.status = \'pending\') AS waiting FROM bankroll b WHERE b.is_active = 1 ORDER BY b.id LIMIT 1');
    }

    /** @return string|null Açılamadıysa nedeni */
    public function open(int $userId, ?float $balance, ?float $unit): ?string
    {
        if ($balance === null || $balance < 1 || $unit === null || $unit < 0.01 || $unit > $balance) {
            return 'Başlangıç kasasını ve ondan küçük bir birim tutarını yazın.';
        }
        return $this->db->transaction(function () use ($userId, $balance, $unit): ?string {
            $this->db->row('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
            if ($this->bankroll() !== null) {
                return 'Kasa zaten açık.';
            }
            $this->db->run("INSERT INTO bankroll (user_id, name, initial_balance, unit_stake, opened_at) VALUES (?, 'Ana kasa', ?, ?, ?)", [$userId, self::amount($balance), self::amount($unit), utc_now()]);
            $this->move((int) $this->db->pdo->lastInsertId(), 'opening', $balance, 'Başlangıç kasası');
            return null;
        });
    }

    public function setUnit(?float $unit): ?string
    {
        $bankroll = $this->bankroll();
        if ($bankroll === null || $unit === null || $unit < 0.01 || $unit > (float) $bankroll['balance']) {
            return 'Birim tutarı sıfırdan büyük, kasadan küçük olmalı.';
        }
        $this->db->run('UPDATE bankroll SET unit_stake = ? WHERE id = ?', [self::amount($unit), $bankroll['id']]);
        return null;
    }

    /** Para ekleme veya çekme. */
    public function transfer(bool $deposit, ?float $amount, string $note): ?string
    {
        return $this->db->transaction(function () use ($deposit, $amount, $note): ?string {
            $bankroll = $this->lock();
            if ($bankroll === null || $amount === null || $amount < 0.01) {
                return 'Geçerli bir tutar yazın.';
            }
            if (!$deposit && $amount > (float) $bankroll['balance']) {
                return 'Kasada bu kadar para yok.';
            }
            $this->move((int) $bankroll['id'], $deposit ? 'deposit' : 'withdrawal', $deposit ? $amount : -$amount, mb_substr(trim($note), 0, 190));
            return null;
        });
    }

    /** @return list<array<string, mixed>> Yeniden eskiye */
    public function transactions(int $bankrollId, int $limit): array
    {
        return $this->db->rows('SELECT t.*, h.name AS home, a.name AS away FROM bankroll_transactions t LEFT JOIN bets b ON b.id = t.bet_id LEFT JOIN matches m ON m.id = b.match_id LEFT JOIN teams h ON h.id = m.home_team_id LEFT JOIN teams a ON a.id = m.away_team_id
            WHERE t.bankroll_id = ? ORDER BY t.id DESC LIMIT ' . $limit, [$bankrollId]);
    }

    /** @return array<string, mixed>|null Bahis eklenecek maç */
    public function match(int $id): ?array
    {
        return $this->db->row("SELECT m.id, m.match_date, m.kickoff_at, m.status, h.name AS home, a.name AS away, l.name AS league, p.code AS sport FROM matches m JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id
            JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id WHERE m.id = ? AND m.status <> 'postponed'", [$id]);
    }

    /** @return array<string, list<array<string, mixed>>> Lig => önümüzdeki günlerin ve dünün maçları */
    public function choices(): array
    {
        $groups = [];
        foreach ($this->db->rows("SELECT m.id, m.match_date, m.kickoff_at, h.name AS home, a.name AS away, l.name AS league FROM matches m JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id
            WHERE l.is_active = 1 AND m.status <> 'postponed' AND m.match_date BETWEEN ? AND ? ORDER BY l.id, m.match_date, m.kickoff_at, m.id", [gmdate('Y-m-d', time() - 2 * 86400), gmdate('Y-m-d', time() + 7 * 86400)]) as $row) {
            $groups[$row['league']][] = $row;
        }
        return $groups;
    }

    /** @return array<string, string> "market:seçenek" => ad; çizgi ayrıca yazılır */
    public static function selections(array $match): array
    {
        return $match['sport'] === 'football'
            ? ['1X2:HOME' => 'MS 1', '1X2:DRAW' => 'MS X', '1X2:AWAY' => 'MS 2', 'TOTAL:OVER' => 'Üst (çizgiyi yazın)', 'TOTAL:UNDER' => 'Alt (çizgiyi yazın)', 'BTTS:YES' => 'KG Var', 'BTTS:NO' => 'KG Yok']
            : ['HANDICAP:HOME' => $match['home'] . ' (kazanır: çizgi 0)', 'HANDICAP:AWAY' => $match['away'] . ' (kazanır: çizgi 0)', 'TOTAL:OVER' => 'Üst (çizgiyi yazın)', 'TOTAL:UNDER' => 'Alt (çizgiyi yazın)'];
    }

    /** Çizgi seçeneğe uygun mu? Maç sonucunda çizgi yoktur. */
    public static function line(string $code, string $sport, ?float $line): ?float
    {
        if (str_starts_with($code, '1X2') || str_starts_with($code, 'BTTS')) {
            return 0.0;
        }
        $valid = $line !== null && floor($line * 2) === $line * 2 && match (true) {
            str_starts_with($code, 'HANDICAP') => abs($line) <= 60,
            $sport === 'football' => $line >= 0.5 && $line <= 9.5,
            default => $line >= 100 && $line <= 350,
        };
        return $valid ? $line : null;
    }

    /**
     * @param array<string, mixed> $match match()
     * @return string|null Kaydedilemediyse nedeni
     */
    public function add(array $match, string $code, ?float $line, ?float $odds, ?float $stake, string $bookmaker): ?string
    {
        if (!isset(self::selections($match)[$code])) {
            return 'Bir seçenek seçin.';
        }
        $line = self::line($code, $match['sport'], $line);
        if ($line === null) {
            return 'Çizgiyi buçuklu veya tam sayı olarak yazın (örnek: 2,5).';
        }
        if ($odds === null || $odds <= 1 || $odds > 1000) {
            return 'Oran 1\'den büyük olmalı.';
        }
        if ($stake === null || $stake < 0.01) {
            return 'Yatırdığınız tutarı yazın.';
        }
        return $this->db->transaction(function () use ($match, $code, $line, $odds, $stake, $bookmaker): ?string {
            $bankroll = $this->lock();
            if ($bankroll === null) {
                return 'Önce Kasa Yönetimi bölümünden kasanızı açın.';
            }
            if ($stake > (float) $bankroll['balance']) {
                return 'Kasada bu kadar para yok. Güncel kasa: ' . money($bankroll['balance'], $bankroll['currency']) . '.';
            }
            [$market, $side] = explode(':', $code);
            $book = new OddsBook($this->db);
            $prediction = $book->prediction((int) $match['id']);
            $model = OddsBook::model($prediction, $market, $side, $line);
            $selection = (int) $this->db->value('SELECT x.id FROM market_selections x JOIN markets k ON k.id = x.market_id JOIN sports p ON p.id = k.sport_id WHERE p.code = ? AND k.code = ? AND x.code = ?', [$match['sport'], $market, $side]);
            $last = $this->db->row('SELECT MAX(analysis_session_id) AS session, MAX(model_version_id) AS version FROM predictions WHERE match_id = ?', [$match['id']]);
            $predictionId = $model === null ? false : $this->db->value('SELECT id FROM predictions WHERE match_id = ? AND analysis_session_id = ? AND market_selection_id = ? AND line_value = ?', [$match['id'], $last['session'], $selection, $line]);
            $this->db->run("INSERT INTO bets (bankroll_id, prediction_id, match_id, market_selection_id, bookmaker_id, line_value, odds, model_probability, fair_odds, model_version_id, data_source_id, stake, placed_at)
                SELECT ?, ?, ?, ?, b.id, ?, ?, ?, ?, ?, d.id, ?, ? FROM bookmakers b JOIN data_sources d ON d.code = 'manual' WHERE b.code = ?", [
                $bankroll['id'], $predictionId === false ? null : $predictionId, $match['id'], $selection, $line, number_format($odds, 3, '.', ''),
                $model === null ? null : number_format($model['win'], 8, '.', ''), $model === null ? null : number_format(min(999999, (1 - $model['push']) / max($model['win'], 1e-6)), 4, '.', ''),
                $model === null ? null : $last['version'], self::amount($stake), utc_now(), $book->manualBookmaker($bookmaker),
            ]);
            $this->move((int) $bankroll['id'], 'stake', -$stake, null, (int) $this->db->pdo->lastInsertId());
            return null;
        });
    }

    /** Biten maçların bekleyen bahislerini sonuçlandırır. Futbolda 90 dakika, basketbolda uzatma dahil skor geçerlidir. @return int Sonuçlanan bahis */
    public function settle(): int
    {
        $rows = $this->db->rows("SELECT b.id, CONCAT(k.code, ':', x.code) AS code, b.line_value, m.home_score_regular, m.away_score_regular, m.home_score, m.away_score, p.code AS sport
            FROM bets b JOIN matches m ON m.id = b.match_id JOIN market_selections x ON x.id = b.market_selection_id JOIN markets k ON k.id = x.market_id JOIN sports p ON p.id = k.sport_id WHERE b.status = 'pending' AND m.status = 'finished'");
        $count = 0;
        foreach ($rows as $row) {
            $score = $row['sport'] === 'football' ? [$row['home_score_regular'], $row['away_score_regular']] : [$row['home_score'], $row['away_score']];
            if (!in_array(null, $score, true)) {
                $count += (int) $this->setStatus((int) $row['id'], Value::outcome($row['code'], (float) $row['line_value'], (int) $score[0], (int) $score[1]), true);
            }
        }
        return $count;
    }

    /** Bahsin sonucunu yazar, farkı kasaya işler. $automatic yalnızca bekleyen bahsi değiştirir. */
    public function setStatus(int $betId, string $status, bool $automatic = false): bool
    {
        return $this->db->transaction(function () use ($betId, $status, $automatic): bool {
            $bankroll = $this->lock();
            $bet = $this->db->row('SELECT * FROM bets WHERE id = ? AND bankroll_id = ? FOR UPDATE', [$betId, $bankroll['id'] ?? 0]);
            if ($bet === null || $bet['status'] === $status || !in_array($status, ['won', 'lost', 'void'], true) || ($automatic && $bet['status'] !== 'pending')) {
                return false;
            }
            $payout = match ($status) { 'won' => round($bet['stake'] * $bet['odds'], 2), 'void' => (float) $bet['stake'], 'lost' => 0.0 };
            $this->db->run('UPDATE bets SET status = ?, payout = ?, settled_at = COALESCE(settled_at, ?) WHERE id = ?', [$status, self::amount($payout), utc_now(), $betId]);
            $change = round($payout - (float) $bet['payout'], 2);
            if ($change !== 0.0) {
                $this->move((int) $bankroll['id'], $bet['status'] !== 'pending' ? 'correction' : ($status === 'void' ? 'refund' : 'payout'), $change, null, $betId);
            }
            return true;
        });
    }

    /** @return array{rows: list<array<string, mixed>>, more: bool} */
    public function bets(bool $settled, int $page): array
    {
        $rows = $this->db->rows("SELECT b.*, k.code AS market, x.code AS side, o.name AS bookmaker, o.code AS bookmaker_code, m.match_date, m.kickoff_at, m.status AS match_status, h.name AS home, a.name AS away, l.name AS league, p.code AS sport,
                IF(p.code = 'football', m.home_score_regular, m.home_score) AS home_score, IF(p.code = 'football', m.away_score_regular, m.away_score) AS away_score
            FROM bets b JOIN matches m ON m.id = b.match_id JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id
            JOIN market_selections x ON x.id = b.market_selection_id JOIN markets k ON k.id = x.market_id LEFT JOIN bookmakers o ON o.id = b.bookmaker_id
            WHERE b.status " . ($settled ? '<>' : '=') . " 'pending' ORDER BY " . ($settled ? 'b.settled_at DESC, b.id DESC' : 'm.match_date, m.kickoff_at, b.id') . ' LIMIT ' . (self::PAGE_SIZE + 1) . ' OFFSET ' . (max(1, $page) - 1) * self::PAGE_SIZE);
        return ['rows' => array_slice($rows, 0, self::PAGE_SIZE), 'more' => count($rows) > self::PAGE_SIZE];
    }

    /**
     * İadeler hariç sonuçlanan bahislerin özeti.
     *
     * @return array{count: int, won: int, expected: float, with_model: int, model_won: int, staked: float, profit: float, roi: ?float, error: ?float} error: ROI'nin %95 aralığının yarısı
     */
    public function summary(): array
    {
        $rows = $this->db->rows("SELECT status, stake, odds, payout, model_probability FROM bets WHERE status IN ('won', 'lost')");
        $n = count($rows);
        $modelled = array_filter($rows, static fn (array $r): bool => $r['model_probability'] !== null);
        $won = static fn (array $list): int => count(array_filter($list, static fn (array $r): bool => $r['status'] === 'won'));
        $staked = (float) array_sum(array_column($rows, 'stake'));
        $profit = array_sum(array_column($rows, 'payout')) - $staked;
        $error = null;
        if ($n >= 2) {
            $roi = $profit / $staked;
            // Tutara göre ağırlıklı oranın standart hatası
            $squares = array_sum(array_map(static fn (array $r): float => ($r['payout'] - $r['stake'] - $roi * $r['stake']) ** 2, $rows));
            $error = 1.96 * sqrt($squares * $n / ($n - 1)) / $staked;
        }
        return ['count' => $n, 'won' => $won($rows), 'with_model' => count($modelled), 'model_won' => $won($modelled), 'expected' => (float) array_sum(array_column($modelled, 'model_probability')), 'staked' => $staked, 'profit' => $profit, 'roi' => $n === 0 ? null : $profit / $staked, 'error' => $error];
    }

    /**
     * Alınan oran, maç öncesi son piyasa oranından iyi miydi? Artı ortalama, az bahiste bile kazançtan daha güvenilir bir işarettir.
     *
     * @return array{count: int, mean: ?float, error: ?float}
     */
    public function closingValue(): array
    {
        $bets = $this->db->rows("SELECT b.match_id, b.odds, b.line_value, CONCAT(k.code, ':', x.code) AS code FROM bets b JOIN matches m ON m.id = b.match_id JOIN market_selections x ON x.id = b.market_selection_id JOIN markets k ON k.id = x.market_id
            WHERE m.status = 'finished' AND m.kickoff_at IS NOT NULL AND b.placed_at < m.kickoff_at");
        $closing = (new OddsBook($this->db))->closing(array_values(array_unique(array_map(intval(...), array_column($bets, 'match_id')))));
        $values = [];
        foreach ($bets as $b) {
            $last = $closing[(int) $b['match_id']][$b['code'] . '|' . (float) $b['line_value']] ?? null;
            if ($last !== null) {
                $values[] = (float) $b['odds'] * $last['probability'] - 1;
            }
        }
        $n = count($values);
        return ['count' => $n, 'mean' => $n === 0 ? null : array_sum($values) / $n, 'error' => Paired::test($values)['error'] ?? null];
    }

    /** @return array<string, mixed>|null Aynı anda gelen iki isteğin bakiyeyi bozmaması için kilitlenir */
    private function lock(): ?array
    {
        $this->db->row('SELECT id FROM bankroll WHERE is_active = 1 ORDER BY id LIMIT 1 FOR UPDATE');
        return $this->bankroll();
    }

    private function move(int $bankrollId, string $type, float $amount, ?string $note, ?int $betId = null): void
    {
        $balance = (float) $this->db->value('SELECT COALESCE(SUM(amount), 0) FROM bankroll_transactions WHERE bankroll_id = ?', [$bankrollId]) + $amount;
        $this->db->run('INSERT INTO bankroll_transactions (bankroll_id, bet_id, type, amount, balance_after, note, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [$bankrollId, $betId, $type, self::amount($amount), self::amount($balance), $note === '' ? null : $note, utc_now()]);
    }

    private static function amount(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
