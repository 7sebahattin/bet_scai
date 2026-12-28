<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Football\DataFiles;
use App\Security\Auth;
use App\Security\Session;
use App\Services\FootballAnalysis;
use App\Services\FootballService;
use App\Services\PaperService;
use App\Services\PredictionService;
use App\Services\PredictionStore;
use App\Services\ValueService;
use DateTimeImmutable;

final class AnalysisController
{
    private const MARKETS = ['' => 'Tümü', 'sonuc' => 'Maç sonucu', 'toplam' => '2.5 Alt / Üst'];
    private const MINIMUMS = [0, 40, 50, 60, 70];
    private const DAYS_AHEAD = 14;

    public function daily(Request $request): Response
    {
        if (($request->method === 'POST' ? $request->input('spor') : $request->query('spor')) === 'basketbol') {
            return (new BasketballController())->daily($request);
        }
        if ($request->method === 'GET' && $request->query('spor') === 'deger') {
            return (new OddsController())->values($request);
        }
        $db = App::db();
        $football = new FootballService($db);
        $store = new PredictionStore($db);
        $today = local_time(utc_now(), 'Y-m-d');
        $days = $football->matchDays($today, (new DateTimeImmutable($today))->modify('+' . self::DAYS_AHEAD . ' days')->format('Y-m-d'));

        if ($request->method === 'POST') {
            [$date, $leagues, $market, $minimum] = $this->filters($request->input(...), $today);
            if ($leagues === []) {
                Session::flash('En az bir lig seçin.');
                return Response::redirect('/gunluk-analiz?' . http_build_query(['tarih' => $date]));
            }
            $result = (new FootballAnalysis($db))->run((int) Auth::user()['id'], $date, $leagues, ['market' => $market, 'min_probability' => $minimum / 100]);
            Session::flash(self::message($result));
            $query = ['tarih' => $date, 'pazar' => $market, 'olasilik' => $minimum];
            foreach ($leagues as $league) {
                $query['lig_' . $league] = 1;
            }
            return Response::redirect('/gunluk-analiz?' . http_build_query($query));
        }

        [$date, $leagues, $market, $minimum] = $this->filters($request->query(...), array_key_first($days) ?? $today);
        $leagues = $leagues ?: array_keys(DataFiles::LEAGUES);
        $version = $store->version('football');
        $predictions = array_column((new PredictionService($db))->day($date, $leagues), null, 'id');
        return Response::html(View::render('analysis/index', [
            'title' => 'Günlük Analiz', 'active' => '/gunluk-analiz',
            'days' => $days, 'date' => $date, 'leagues' => $leagues, 'market' => $market, 'minimum' => $minimum,
            'allLeagues' => array_map(static fn (array $l): string => $l[0], DataFiles::LEAGUES), 'markets' => self::MARKETS, 'minimums' => self::MINIMUMS,
            'matches' => $football->dayMatches($date, $leagues),
            'predictions' => $predictions, 'decisions' => (new ValueService($db))->decisions($predictions),
            'waiting' => array_sum(array_column($football->leagueStatus(DataFiles::label(DataFiles::currentSeason())), 'waiting')),
            'version' => $version, 'evaluations' => $store->evaluations((int) $version['id']),
        ]));
    }

    public function history(Request $request): Response
    {
        if ($request->query('spor') === 'basketbol') {
            return (new BasketballController())->history($request);
        }
        $service = new PredictionService(App::db());
        $league = isset(DataFiles::LEAGUES[$request->query('lig')]) ? $request->query('lig') : null;
        $finished = $request->query('durum') === 'sonuclanan';
        $page = max(1, min(100, (int) $request->query('sayfa')));
        $history = $service->history($league, $finished, $page);
        return Response::html(View::render('predictions/index', $history + [
            'played' => (new PaperService(App::db()))->played(array_map(intval(...), array_column($history['rows'], 'id'))),
            'title' => 'Tahmin Geçmişi', 'active' => '/tahminler', 'league' => $league, 'finished' => $finished, 'page' => $page,
            'leagues' => array_map(static fn (array $l): string => $l[0], DataFiles::LEAGUES), 'summary' => $service->summary($league),
        ]));
    }

    /** @param callable(string): string $read @return array{string, list<string>, string, int} Tarih, ligler, market, en az olasılık */
    private function filters(callable $read, string $defaultDate): array
    {
        $date = preg_match('/^\d{4}-\d\d-\d\d$/D', $read('tarih')) === 1 ? DateTimeImmutable::createFromFormat('!Y-m-d', $read('tarih')) : false;
        $minimum = (int) $read('olasilik');
        return [
            $date !== false && $date->format('Y-m-d') === $read('tarih') ? $read('tarih') : $defaultDate,
            array_values(array_filter(array_keys(DataFiles::LEAGUES), static fn (string $code): bool => $read('lig_' . $code) === '1')),
            isset(self::MARKETS[$read('pazar')]) ? $read('pazar') : '',
            in_array($minimum, self::MINIMUMS, true) ? $minimum : 0,
        ];
    }

    /** @param array{matches: int, saved: int, started: int, problems: list<string>} $result */
    public static function message(array $result): string
    {
        $text = $result['matches'] === 0
            ? 'Analiz edilecek maç bulunamadı.'
            : "{$result['matches']} maç analiz edildi, " . ($result['saved'] === 0 ? 'tahminler öncekiyle aynı.' : "{$result['saved']} maçın yeni tahmini kaydedildi.");
        if ($result['started'] > 0) {
            $text .= " Başlamış {$result['started']} maça tahmin yazılmadı.";
        }
        return trim($text . ' ' . implode(' ', $result['problems']));
    }
}
