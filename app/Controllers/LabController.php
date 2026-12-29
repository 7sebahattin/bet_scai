<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiKeys;
use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Odds\OddsPapi;
use App\Services\LabService;

/** Oran Laboratuvarı: geçmiş oranlarla yöntem sınavı. Yalnızca gösterir, bahis önermez. */
final class LabController
{
    public function index(Request $request): Response
    {
        $lab = new LabService(App::db());
        $tab = isset(LabService::TABS[$request->query('market')]) ? $request->query('market') : 'kg';
        $books = array_column(App::db()->rows('SELECT code, name FROM bookmakers WHERE is_manual = 0'), 'name', 'code');
        return Response::html(View::render('lab/index', [
            'title' => 'Oran Laboratuvarı', 'active' => '/laboratuvar', 'tab' => $tab, 'hasKey' => ApiKeys::get(OddsPapi::SOURCE) !== null,
            'progress' => $lab->progress(), 'report' => $lab->report($tab), 'names' => $books,
            'scripts' => ['vendor/chart.umd.min.js', 'js/laboratuvar.js'],
        ]));
    }
}
