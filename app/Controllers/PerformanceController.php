<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\BetService;
use App\Services\PerformanceService;
use App\Services\PredictionStore;
use App\Services\ResultService;
use App\Services\ScoreService;

/** Tahminlerin gerçek başarısı ve ayrı olarak gerçek bahislerin özeti. */
final class PerformanceController
{
    private const PERIODS = [0 => 'Tümü', 30 => 'Son 30 gün', 90 => 'Son 90 gün'];

    public function index(Request $request): Response
    {
        $db = App::db();
        (new ResultService($db))->settle();
        $bets = new BetService($db);
        $bets->settle();
        $sport = $request->query('spor') === 'basketbol' ? 'basketball' : 'football';
        $days = (int) $request->query('donem');
        $days = isset(self::PERIODS[$days]) ? $days : 0;
        $store = new PredictionStore($db);
        $version = $store->version($sport);
        return Response::html(View::render('performance/index', [
            'title' => 'Performans Analizi', 'active' => '/performans', 'sport' => $sport === 'football' ? 'futbol' : 'basketbol', 'days' => $days, 'periods' => self::PERIODS,
            'report' => (new PerformanceService($db))->report($sport, $days), 'version' => $version, 'tests' => $store->evaluations((int) $version['id']),
            'scores' => (new ScoreService($db))->report($sport, $days),
            'bankroll' => $bets->bankroll(), 'bets' => $bets->summary(), 'closing' => $bets->closingValue(),
            'scripts' => ['vendor/chart.umd.min.js', 'js/performans.js'],
        ]));
    }
}
