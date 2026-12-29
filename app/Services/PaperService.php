<?php
declare(strict_types=1);

namespace App\Services;

use App\Analytics\Paired;
use App\Core\Database;
use App\Odds\Decision;
use App\Odds\OddsBook;
use App\Odds\Value;

/**
 * Sanal kasa: değer görülen bahisleri Kelly tutarıyla kendiliğinden "oynar" ve sonuçlandırır.
 * İki ayrı kasa vardır: biri iddaa, öteki yabancı sitelerin ortalama oranıyla oynar; kuralları aynıdır.
 * Hiçbir bahis sitesine bağlanmaz; gerçek kasa ve gerçek bahislere dokunmaz.
 */
final class PaperService
{
    /** Tam Kelly tutarının bu kadarı oynanır; tahmin hatası fazla bahse yol açtığı için küçültülür. */
    public const FRACTION = 0.25;
    /** Tek bahis, kasanın en çok bu kadarı */
    public const MAX_BET = 0.02;
    /** 24 saatte oynanan toplam, kasanın en çok bu kadarı */
    public const MAX_DAY = 0.10;
    /** Kötü gidişi erken görmek için: son oranı bilinen bu kadar bahiste piyasanın belirgin gerisindeyse yöntem bırakılır. */
    public const EARLY = 100;
    /** Karar için gereken sonuçlanmış bahis */
    public const ENOUGH = 300;
    /** Tutarlar bunun katıdır, kuruşlu ya da küsuratlı bahis oynanmaz. */
    public const STEP = 10;
    private const HOURS_AHEAD = 24;
    /** Bundan eski oranla oynanmaz. */
    private const FRESH_HOURS = 9;

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed> Kaynağın açık denemesi: initial_balance, is_paused, balance (oynanabilir), waiting (bekleyen bahislerde) ve attempt (kaçıncı deneme) */
    public function account(string $source): array
    {
        return (array) $this->db->row("SELECT a.*, a.initial_balance + COALESCE(SUM(b.payout - b.stake), 0) AS balance, COALESCE(SUM(IF(b.status = 'pending', b.stake, 0)), 0) AS waiting, (SELECT COUNT(*) FROM paper_accounts x WHERE x.source = a.source) AS attempt
            FROM paper_accounts a LEFT JOIN paper_bets b ON b.paper_account_id = a.id WHERE a.id = (SELECT MAX(id) FROM paper_accounts WHERE source = ?) GROUP BY a.id", [$source]);
    }

    public function pause(string $source, bool $paused): void
    {
        $this->db->run('UPDATE paper_accounts SET is_paused = ? WHERE id = ?', [(int) $paused, $this->account($source)['id']]);
    }

    /** Yeni deneme başlatır; eskisinin kayıtları kalır. @return string|null Başlatılamadıysa nedeni */
    public function restart(string $source, ?float $balance): ?string
    {
        if ($balance === null || $balance < 100 || $balance > 10_000_000) {
            return 'Sanal kasa 100 ile 10.000.000 arasında olmalı.';
        }
        $this->db->run('INSERT INTO paper_accounts (source, initial_balance, started_at) VALUES (?, ?, ?)', [$source, self::amount($balance), utc_now()]);
        return null;
    }

    /** Kasanın uzun vadede en hızlı büyüdüğü pay. İade olasılığı kasayı değiştirmediği için hesaptan çıkar. Değer yoksa 0. */
    public static function kelly(float $win, float $odds, float $push = 0.0): float
    {
        $lose = 1 - $win - $push;
        return $win <= 0 ? 0.0 : max(0.0, ($win * ($odds - 1) - $lose) / (($odds - 1) * ($win + $lose)));
    }

    /**
     * Şu anda oynanabilecek bahisler: maç başına değeri en yüksek seçenek.
     *
     * @return array{bets: list<array<string, mixed>>, matches: int, priced: int, alone: int} matches: 24 saat içinde başlayacak tahminli maç, priced: kaynağın taze oranı olan, alone: bunlardan karşılaştırılacak piyasa oranı olmayan
     */
    public function candidates(string $source): array
    {
        $now = utc_now();
        $until = gmdate('Y-m-d H:i:s', time() + self::HOURS_AHEAD * 3600);
        $matches = array_filter((new PredictionService($this->db))->upcoming() + (new BasketballService($this->db))->upcoming(), static fn (array $m): bool => $m['kickoff_at'] !== null && $m['kickoff_at'] > $now && $m['kickoff_at'] <= $until);
        $bets = [];
        $priced = $alone = 0;
        foreach ((new OddsBook($this->db))->read($matches) as $id => $groups) {
            $decision = Decision::make($groups, $matches[$id]['confidence'], $source, self::FRESH_HOURS);
            $priced += (int) ($decision['state'] !== 'none');
            $alone += (int) ($decision['state'] === 'alone');
            if ($decision['state'] === 'play') {
                $o = $decision['option'];
                $probability = Value::blend($o['p'], $o['market'], $o['push']);
                $bets[] = $o + ['match_id' => $id, 'probability' => $probability, 'kelly' => self::kelly($probability, $o['odds'], $o['push'])];
            }
        }
        usort($bets, static fn (array $a, array $b): int => $b['value'] <=> $a['value'] ?: $a['match_id'] <=> $b['match_id']);
        return ['bets' => $bets, 'matches' => count($matches), 'priced' => $priced, 'alone' => $alone];
    }

    /** Biten bahisleri sonuçlandırır ve iki kasada uygun yeni bahisleri oynar. @return int Yeni bahis sayısı */
    public function run(): int
    {
        // Zamanlayıcı ile açık sayfa aynı anda çalışırsa ikincisi atlar.
        if ((int) $this->db->value("SELECT GET_LOCK('bet_paper', 0)") !== 1) {
            return 0;
        }
        try {
            $this->settle();
            return array_sum(array_map($this->place(...), array_keys(Decision::SOURCES)));
        } finally {
            $this->db->value("SELECT RELEASE_LOCK('bet_paper')");
        }
    }

    /** Ertelenen maç iadedir. Skoru sonradan düzelen maç yeniden hesaplanır. */
    public function settle(): void
    {
        foreach ($this->db->rows("SELECT b.id, b.status, b.stake, b.odds, b.line_value, CONCAT(k.code, ':', x.code) AS code, m.status AS match_status,
                IF(q.code = 'football', m.home_score_regular, m.home_score) AS home, IF(q.code = 'football', m.away_score_regular, m.away_score) AS away
            FROM paper_bets b JOIN matches m ON m.id = b.match_id JOIN market_selections x ON x.id = b.market_selection_id JOIN markets k ON k.id = x.market_id JOIN sports q ON q.id = k.sport_id
            WHERE (b.status = 'pending' AND m.status IN ('finished', 'postponed')) OR (b.status IN ('won', 'lost') AND m.status = 'finished' AND m.fetched_at > b.settled_at)") as $b) {
            if ($b['match_status'] === 'finished' && ($b['home'] === null || $b['away'] === null)) {
                continue;
            }
            $status = $b['match_status'] === 'postponed' ? 'void' : Value::outcome($b['code'], (float) $b['line_value'], (int) $b['home'], (int) $b['away']);
            if ($status !== $b['status']) {
                $payout = match ($status) { 'won' => $b['stake'] * $b['odds'], 'void' => (float) $b['stake'], 'lost' => 0.0 };
                $this->db->run('UPDATE paper_bets SET status = ?, payout = ?, settled_at = COALESCE(settled_at, ?) WHERE id = ?', [$status, self::amount($payout), utc_now(), $b['id']]);
            }
        }
    }

    private function place(string $source): int
    {
        $account = $this->account($source);
        if ($account['is_paused']) {
            return 0;
        }
        $id = (int) $account['id'];
        $balance = (float) $account['balance'];
        // Bekleyen bahisler dahil bütün kasa; pay buna göre hesaplanır, böylece aynı turdaki bahislerin sırası tutarı değiştirmez.
        $equity = $balance + (float) $account['waiting'];
        $today = (float) $this->db->value('SELECT COALESCE(SUM(stake), 0) FROM paper_bets WHERE paper_account_id = ? AND placed_at > ?', [$id, gmdate('Y-m-d H:i:s', time() - 86400)]);
        $room = self::MAX_DAY * $equity - $today;
        $played = array_flip(array_map(intval(...), array_column($this->db->rows('SELECT match_id FROM paper_bets WHERE paper_account_id = ?', [$id]), 'match_id')));
        $count = 0;
        foreach ($this->candidates($source)['bets'] as $c) {
            $stake = self::stake(min($room, $equity * min(self::MAX_BET, self::FRACTION * $c['kelly'])), $balance);
            if (isset($played[$c['match_id']]) || $stake <= 0) {
                continue;
            }
            $this->db->run('INSERT INTO paper_bets (paper_account_id, match_id, market_selection_id, odds_snapshot_id, model_version_id, line_value, odds, model_probability, probability, kelly, stake, placed_at)
                SELECT ?, o.match_id, o.market_selection_id, o.id, (SELECT p.model_version_id FROM predictions p WHERE p.match_id = o.match_id ORDER BY p.analysis_session_id DESC LIMIT 1), o.line_value, o.decimal_odds, ?, ?, ?, ?, ? FROM odds_snapshots o WHERE o.id = ?',
                [$id, round($c['p'], 8), round($c['probability'], 8), round($c['kelly'], 8), self::amount($stake), utc_now(), $c['id']]);
            $room -= $stake;
            $balance -= $stake;
            $count++;
        }
        return $count;
    }

    /** Oynanacak tutar: hep bir üst onluğa yuvarlanır (191 yerine 200). Sınırları bu yüzden 10 liradan az aşabilir, kasadaki parayı aşamaz. */
    public static function stake(float $wanted, float $balance): float
    {
        return $wanted < 0.01 ? 0.0 : max(0.0, min(ceil(round($wanted, 2) / self::STEP), floor(round($balance, 2) / self::STEP)) * self::STEP);
    }

    /** @return list<array<string, mixed>> İki kasanın açık denemelerinde en son alınan bahisler, kaynağıyla */
    public function latest(int $limit): array
    {
        $rows = [];
        foreach (array_keys(Decision::SOURCES) as $source) {
            $id = (int) $this->account($source)['id'];
            foreach ([...$this->bets($id, false, 100), ...$this->bets($id, true, $limit)] as $b) {
                $rows[] = $b + ['source' => $source];
            }
        }
        usort($rows, static fn (array $a, array $b): int => [$b['placed_at'], $b['id']] <=> [$a['placed_at'], $a['id']]);
        return array_slice($rows, 0, $limit);
    }

    /** @return list<array<string, mixed>> */
    public function bets(int $accountId, bool $settled, int $limit): array
    {
        return $this->db->rows("SELECT b.*, k.code AS market, x.code AS side, h.name AS home, a.name AS away, m.kickoff_at, m.match_date, q.code AS sport, l.name AS league,
                IF(q.code = 'football', m.home_score_regular, m.home_score) AS home_score, IF(q.code = 'football', m.away_score_regular, m.away_score) AS away_score
            FROM paper_bets b JOIN matches m ON m.id = b.match_id JOIN teams h ON h.id = m.home_team_id JOIN teams a ON a.id = m.away_team_id JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id
            JOIN market_selections x ON x.id = b.market_selection_id JOIN markets k ON k.id = x.market_id JOIN sports q ON q.id = k.sport_id
            WHERE b.paper_account_id = ? AND b.status " . ($settled ? '<>' : '=') . " 'pending' ORDER BY " . ($settled ? 'b.settled_at DESC, b.id DESC' : 'm.kickoff_at, b.id') . ' LIMIT ' . $limit, [$accountId]);
    }

    /**
     * Maçlara oynanmış sanal bahisler, her kaynağın en son denemesinden.
     *
     * @param list<int> $matchIds
     * @return array<int, array<string, array<string, mixed>>> Maç => kaynak => bahis
     */
    public function played(array $matchIds): array
    {
        $result = [];
        foreach ($matchIds === [] ? [] : $this->db->rows('SELECT b.match_id, a.source, b.status, b.odds, b.stake, b.payout, b.line_value, k.code AS market, x.code AS side
            FROM paper_bets b JOIN paper_accounts a ON a.id = b.paper_account_id JOIN market_selections x ON x.id = b.market_selection_id JOIN markets k ON k.id = x.market_id
            WHERE b.match_id IN (' . implode(', ', array_fill(0, count($matchIds), '?')) . ') ORDER BY b.id', $matchIds) as $b) {
            $result[(int) $b['match_id']][$b['source']] = $b;
        }
        return $result;
    }

    /**
     * Denemenin özeti. "flat", aynı bahislere eşit tutar yatırılsaydı bahis başına getiridir: birkaç büyük bahis sonucu gizlemez.
     *
     * @return array{count: int, won: int, expected: float, flat: array{mean: ?float, error: ?float}, closing: array{count: int, mean: ?float, error: ?float}, drop: float, points: list<array{0: string, 1: float, 2: string}>, verdict: string}
     */
    public function report(array $account): array
    {
        $rows = $this->db->rows("SELECT b.match_id, b.odds, b.stake, b.payout, b.status, b.probability, b.line_value, b.settled_at, CONCAT(k.code, ':', x.code) AS code FROM paper_bets b JOIN market_selections x ON x.id = b.market_selection_id JOIN markets k ON k.id = x.market_id
            WHERE b.paper_account_id = ? AND b.status <> 'pending' ORDER BY b.settled_at, b.id", [$account['id']]);
        $equity = $top = (float) $account['initial_balance'];
        $drop = 0.0;
        $points = [[local_time($account['started_at']), $equity, 'Başlangıç']];
        foreach ($rows as $r) {
            $equity = round($equity + $r['payout'] - $r['stake'], 2);
            $top = max($top, $equity);
            $drop = max($drop, 1 - $equity / $top);
            $time = local_time($r['settled_at']);
            // Aynı dakikada sonuçlananlar grafikte tek noktadır.
            if (count($points) > 1 && $points[count($points) - 1][0] === $time) {
                array_pop($points);
            }
            $points[] = [$time, $equity, 'Sonuç'];
        }
        $decided = array_values(array_filter($rows, static fn (array $r): bool => $r['status'] !== 'void'));
        $flat = array_map(static fn (array $r): float => $r['status'] === 'won' ? $r['odds'] - 1 : -1.0, $decided);
        $last = (new OddsBook($this->db))->closing(array_map(intval(...), array_column($decided, 'match_id')));
        $closing = [];
        foreach ($decided as $r) {
            $c = $last[(int) $r['match_id']][$r['code'] . '|' . (float) $r['line_value']] ?? null;
            if ($c !== null) {
                $closing[] = $r['odds'] * $c['probability'] - 1;
            }
        }
        $summary = static fn (array $v): array => ['mean' => $v === [] ? null : array_sum($v) / count($v), 'error' => Paired::test($v)['error'] ?? null];
        $report = ['count' => count($decided), 'won' => count(array_filter($decided, static fn (array $r): bool => $r['status'] === 'won')), 'expected' => (float) array_sum(array_column($decided, 'probability')),
            'flat' => $summary($flat), 'closing' => ['count' => count($closing)] + $summary($closing), 'drop' => $drop, 'points' => $points];
        return $report + ['verdict' => self::verdict($report)];
    }

    /** @return string stop (son orana üstünlük erkenden belirgin ekside), wait, good veya bad */
    private static function verdict(array $r): string
    {
        $clear = static fn (array $x): bool => $x['mean'] !== null && $x['error'] !== null && $x['mean'] - $x['error'] > 0;
        return match (true) {
            $r['closing']['count'] >= self::EARLY && $r['closing']['error'] !== null && $r['closing']['mean'] + $r['closing']['error'] < 0 => 'stop',
            $r['count'] < self::ENOUGH => 'wait',
            $clear($r['flat']) && $clear($r['closing']) && $r['closing']['count'] >= self::ENOUGH / 2 => 'good',
            default => 'bad',
        };
    }

    private static function amount(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
