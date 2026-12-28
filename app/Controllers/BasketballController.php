<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Basketball\NbaFiles;
use App\Core\ApiKeys;
use App\Core\App;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Football\DataFiles;
use App\Odds\OddsBook;
use App\Prediction\NbaModel;
use App\Security\Auth;
use App\Security\Session;
use App\Services\BasketballAnalysis;
use App\Services\BasketballService;
use App\Services\PaperService;
use App\Services\PredictionStore;
use App\Services\ValueService;
use DateTimeImmutable;

final class BasketballController
{
    private const SECTIONS = ['program' => 'Program', 'sonuclar' => 'Sonuçlar', 'siralama' => 'Sıralama'];
    private const MINIMUMS = [0, 55, 60, 65, 70, 75, 80];
    private const DAYS_AHEAD = 10;

    private readonly BasketballService $basketball;

    public function __construct()
    {
        $this->basketball = new BasketballService(App::db());
    }

    public function league(Request $request): Response
    {
        $section = isset(self::SECTIONS[$request->query('bolum')]) ? $request->query('bolum') : 'program';
        $seasons = $this->basketball->seasons();
        $season = $this->pick($seasons, $request->query('sezon'));
        $page = max(1, min(100, (int) $request->query('sayfa')));
        $data = ['rows' => [], 'more' => false];
        if ($season !== null) {
            $data = $section === 'siralama' ? ['rows' => $this->basketball->standings((int) $season['id']), 'more' => false] : $this->basketball->matches((int) $season['id'], $section === 'sonuclar', $page);
        }
        return $this->page('basketball/league', 'Basketbol', $data + ['sections' => self::SECTIONS, 'section' => $section, 'seasons' => $seasons, 'season' => $season, 'page' => $page]);
    }

    public function team(Request $request): Response
    {
        $team = $this->basketball->team((int) $request->query('id')) ?? throw new HttpException(404, 'Bu takım bulunamadı.');
        $season = $this->pick($this->basketball->seasons(), $request->query('sezon')) ?? throw new HttpException(404, 'Bu takımın maçı bulunamadı.');
        [$id, $seasonId] = [(int) $team['id'], (int) $season['id']];
        return $this->page('basketball/team', $team['name'], [
            'team' => $team, 'season' => $season, 'seasons' => $this->basketball->seasons(), 'stats' => $this->basketball->teamStats($id, $seasonId),
            'results' => $this->basketball->teamMatches($id, $seasonId, true, 10), 'upcoming' => $this->basketball->teamMatches($id, $seasonId, false, 5),
        ]);
    }

    public function match(Request $request): Response
    {
        $match = $this->basketball->match((int) $request->query('id')) ?? throw new HttpException(404, 'Bu maç bulunamadı.');
        $prediction = $this->basketball->prediction((int) $match['id']);
        $book = new OddsBook(App::db());
        $lines = null;
        if ($prediction !== null) {
            $f = $prediction['features'];
            $handicap = self::line($request->query('handikap'), -60, 60) ?? -(floor($f['margin']) + 0.5);
            $total = self::line($request->query('toplam'), 100, 350) ?? floor($f['total']) + 0.5;
            $lines = ['handicap' => $handicap, 'total' => $total, 'spread' => NbaModel::handicap($f['margin'], $f['sd_margin'], $handicap), 'points' => NbaModel::total($f['total'], $f['sd_total'], $total)];
        }
        return $this->page('basketball/match', $match['home'] . ' - ' . $match['away'], [
            'match' => $match, 'prediction' => $prediction, 'lines' => $lines, 'custom' => $request->query('handikap') . $request->query('toplam') !== '',
            'odds' => $book->read([(int) $match['id'] => $prediction])[(int) $match['id']] ?? [], 'sites' => $book->manualNames(),
            'teams' => array_map(fn (int $id): array => [
                'stats' => $this->basketball->teamStats($id, (int) $match['season_id'], $match['match_date']), 'matches' => $this->basketball->lastMatches($id, $match['match_date'], 5),
            ], ['home' => (int) $match['home_team_id'], 'away' => (int) $match['away_team_id']]),
        ]);
    }

    public function daily(Request $request): Response
    {
        $today = NbaFiles::today();
        if ($request->method === 'POST') {
            [$date, $minimum] = $this->filters($request->input(...), $today);
            $result = (new BasketballAnalysis(App::db()))->run((int) Auth::user()['id'], $date, $minimum);
            Session::flash(AnalysisController::message($result));
            return Response::redirect('/gunluk-analiz?' . http_build_query(['spor' => 'basketbol', 'tarih' => $date, 'olasilik' => $minimum]));
        }
        $days = $this->basketball->matchDays($today, (new DateTimeImmutable($today))->modify('+' . self::DAYS_AHEAD . ' days')->format('Y-m-d'));
        [$date, $minimum] = $this->filters($request->query(...), array_key_first($days) ?? $today);
        $store = new PredictionStore(App::db());
        $version = $store->version('basketball');
        $predictions = $this->basketball->dayPredictions($date);
        return $this->page('basketball/analysis', 'Günlük Analiz', [
            'active' => '/gunluk-analiz', 'days' => $days, 'date' => $date, 'minimum' => $minimum, 'minimums' => self::MINIMUMS,
            'matches' => $this->basketball->dayMatches($date), 'predictions' => $predictions, 'decisions' => (new ValueService(App::db()))->decisions($predictions),
            'waiting' => (int) ($this->basketball->status(DataFiles::label(DataFiles::currentSeason()))['waiting'] ?? 0), 'hasKey' => ApiKeys::get(NbaFiles::SOURCE) !== null,
            'version' => $version, 'evaluations' => $store->evaluations((int) $version['id']),
        ]);
    }

    public function history(Request $request): Response
    {
        $finished = $request->query('durum') === 'sonuclanan';
        $page = max(1, min(100, (int) $request->query('sayfa')));
        $history = $this->basketball->history($finished, $page);
        return $this->page('basketball/history', 'Tahmin Geçmişi', $history + ['played' => (new PaperService(App::db()))->played(array_map(intval(...), array_column($history['rows'], 'id'))), 'active' => '/tahminler', 'finished' => $finished, 'page' => $page, 'summary' => $this->basketball->summary()]);
    }

    /** @param callable(string): string $read @return array{string, int} */
    private function filters(callable $read, string $defaultDate): array
    {
        $date = preg_match('/^\d{4}-\d\d-\d\d$/D', $read('tarih')) === 1 ? DateTimeImmutable::createFromFormat('!Y-m-d', $read('tarih')) : false;
        $minimum = (int) $read('olasilik');
        return [$date !== false && $date->format('Y-m-d') === $read('tarih') ? $read('tarih') : $defaultDate, in_array($minimum, self::MINIMUMS, true) ? $minimum : 0];
    }

    /** Kullanıcının yazdığı çizgi: virgül veya nokta, yarım sayılık adımlarla. */
    private static function line(string $value, float $from, float $to): ?float
    {
        $number = filter_var(str_replace(',', '.', trim($value)), FILTER_VALIDATE_FLOAT);
        return $number !== false && $number >= $from && $number <= $to ? round($number * 2) / 2 : null;
    }

    /** @param list<array<string, mixed>> $seasons @return array<string, mixed>|null */
    private function pick(array $seasons, string $id): ?array
    {
        return array_find($seasons, static fn (array $s): bool => (string) $s['id'] === $id) ?? $seasons[0] ?? null;
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, string $title, array $data): Response
    {
        return Response::html(View::render($view, $data + ['title' => $title, 'active' => '/basketbol']));
    }
}
