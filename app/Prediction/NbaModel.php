<?php
declare(strict_types=1);

namespace App\Prediction;

/**
 * NBA sayı farkı ve toplam sayı modeli. Her maçtan sonra takımların hücum, savunma ve Elo puanını günceller.
 * Yöntem, sabitlerin seçimi ve test sonuçları: docs/BASKETBOL.md
 */
final class NbaModel
{
    public const DEFAULTS = [
        'elo_k' => 25.0, 'elo_home' => 50.0, 'elo_carry' => 0.75, 'elo_per_point' => 26.0, 'learn' => 0.05, 'carry' => 0.6, 'home_points' => 2.0, 'league_learn' => 0.003,
        'tired_home' => 2.2, 'tired_away' => 2.6, 'total_spread' => 0.85, 'weight_elo' => 0.5, 'sd_margin' => 14.4, 'sd_total' => 18.7,
    ];
    private const START_ELO = 1500.0;
    private const START_POINTS = 114.0;

    /** @var array<string, float> */
    private readonly array $p;
    /** @var array<int, array{elo: float, attack: float, defence: float}> attack: ortalamanın kaç sayı üstünde attığı, defence: yediği */
    private array $teams = [];
    private float $average = self::START_POINTS;
    private ?int $season = null;

    /** @param array<string, float> $params */
    public function __construct(array $params = [])
    {
        $this->p = $params + self::DEFAULTS;
    }

    /** @param array{season: int, home: int, away: int, h: int, a: int} $m Maçlar oynanma sırasıyla verilmeli */
    public function learn(array $m): void
    {
        $this->startSeason($m['season']);
        [$home, $away] = [$this->team($m['home']), $this->team($m['away'])];
        [$expectedHome, $expectedAway] = $this->points($home, $away);
        $margin = $m['h'] - $m['a'];
        $lead = $home['elo'] - $away['elo'] + $this->p['elo_home'];
        $won = $margin > 0 ? 1 : 0;
        $change = $this->p['elo_k'] * (abs($margin) + 3) ** 0.8 / (7.5 + 0.006 * ($won === 1 ? $lead : -$lead)) * ($won - 1 / (1 + 10 ** (-$lead / 400)));
        $missHome = $this->p['learn'] * ($m['h'] - $expectedHome);
        $missAway = $this->p['learn'] * ($m['a'] - $expectedAway);
        $this->teams[$m['home']] = ['elo' => $home['elo'] + $change, 'attack' => $home['attack'] + $missHome, 'defence' => $home['defence'] + $missAway];
        $this->teams[$m['away']] = ['elo' => $away['elo'] - $change, 'attack' => $away['attack'] + $missAway, 'defence' => $away['defence'] + $missHome];
        $this->average += $this->p['league_learn'] * ($m['h'] + $m['a'] - 2 * $this->average);
    }

    /**
     * @return array{margin: float, total: float, sd_margin: float, sd_total: float, home_win: float, margins: array{points: float, elo: float}, rest: float,
     *     points: array{float, float}, elo: array{float, float}, attack: array{float, float}, defence: array{float, float}, average: float}
     */
    public function predict(int $homeId, int $awayId, int $season, bool $homeTired, bool $awayTired): array
    {
        $this->startSeason($season);
        [$home, $away] = [$this->team($homeId), $this->team($awayId)];
        [$pointsHome, $pointsAway] = $this->points($home, $away);
        $rest = ($awayTired ? $this->p['tired_away'] : 0.0) - ($homeTired ? $this->p['tired_home'] : 0.0);
        $byPoints = $pointsHome - $pointsAway + $rest;
        $byElo = ($home['elo'] - $away['elo'] + $this->p['elo_home']) / $this->p['elo_per_point'] + $rest;
        $margin = $this->p['weight_elo'] * $byElo + (1 - $this->p['weight_elo']) * $byPoints;
        $total = 2 * $this->average + $this->p['total_spread'] * ($pointsHome + $pointsAway - 2 * $this->average);
        return [
            'margin' => $margin, 'total' => $total, 'sd_margin' => $this->p['sd_margin'], 'sd_total' => $this->p['sd_total'], 'home_win' => self::above(0, $margin, $this->p['sd_margin']),
            'margins' => ['points' => $byPoints, 'elo' => $byElo], 'rest' => $rest, 'points' => [($total + $margin) / 2, ($total - $margin) / 2],
            'elo' => [$home['elo'], $away['elo']], 'attack' => [$home['attack'], $away['attack']], 'defence' => [$home['defence'], $away['defence']], 'average' => $this->average,
        ];
    }

    /** Ev sahibinin handikaplı kazanması. @return array{win: float, push: float, lose: float} */
    public static function handicap(float $margin, float $deviation, float $line): array
    {
        // Beraberlik olmadığı için 0 çizgisinde iade yoktur.
        return self::split(-$line, $margin, $deviation, $line !== 0.0);
    }

    /** Toplamın çizgiyi aşması. @return array{win: float, push: float, lose: float} */
    public static function total(float $total, float $deviation, float $line): array
    {
        return self::split($line, $total, $deviation, true);
    }

    /** İki takımın da beklenen sayısının en çok 5 uzağında kalması. Fark ile toplam bağımsız sayılır: |fark hatası| + |toplam hatası| <= 11 (buçuk düzeltmesiyle). */
    public static function near(float $deviationMargin, float $deviationTotal): float
    {
        $sum = 0.0;
        for ($i = 0; $i < 110; $i++) {
            $from = -11 + $i * 0.2;
            $rest = 11 - abs($from + 0.1);
            $sum += (self::normal(($from + 0.2) / $deviationMargin) - self::normal($from / $deviationMargin)) * (2 * self::normal($rest / $deviationTotal) - 1);
        }
        return $sum;
    }

    /** Adil oran; iade olursa bahis tutarı geri döner. */
    public static function fairOdds(float $win, float $push): float
    {
        return (1 - $push) / max($win, 1e-6);
    }

    /** @return array{win: float, push: float, lose: float} Tam sayı çizgide sonuç tam çizgiye gelirse iade */
    private static function split(float $line, float $mean, float $deviation, bool $canPush): array
    {
        $half = $canPush && floor($line) === $line ? 0.5 : 0.0;
        $win = self::above($line + $half, $mean, $deviation);
        $lose = 1 - self::above($line - $half, $mean, $deviation);
        return ['win' => $win, 'push' => max(0.0, 1 - $win - $lose), 'lose' => $lose];
    }

    private static function above(float $line, float $mean, float $deviation): float
    {
        return self::normal(($mean - $line) / $deviation);
    }

    /** Standart normal dağılımın birikimli olasılığı (Abramowitz-Stegun 26.2.17, hata < 1e-7). */
    private static function normal(float $z): float
    {
        $t = 1 / (1 + 0.2316419 * abs($z));
        $tail = exp(-$z * $z / 2) / sqrt(2 * M_PI) * $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429))));
        return $z >= 0 ? 1 - $tail : $tail;
    }

    /** @param array<string, float> $home @param array<string, float> $away @return array{float, float} */
    private function points(array $home, array $away): array
    {
        return [$this->average + $this->p['home_points'] / 2 + $home['attack'] + $away['defence'], $this->average - $this->p['home_points'] / 2 + $away['attack'] + $home['defence']];
    }

    /** @return array{elo: float, attack: float, defence: float} */
    private function team(int $id): array
    {
        return $this->teams[$id] ?? ['elo' => self::START_ELO, 'attack' => 0.0, 'defence' => 0.0];
    }

    /** Yeni sezonda takımlar ortalamaya yaklaştırılır. */
    private function startSeason(int $season): void
    {
        if ($this->season !== null && $season > $this->season) {
            foreach ($this->teams as &$team) {
                $team = ['elo' => self::START_ELO + $this->p['elo_carry'] * ($team['elo'] - self::START_ELO), 'attack' => $this->p['carry'] * $team['attack'], 'defence' => $this->p['carry'] * $team['defence']];
            }
            unset($team);
        }
        $this->season = max($season, $this->season ?? $season);
    }
}
