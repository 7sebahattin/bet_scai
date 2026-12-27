<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Football\DataFiles;
use App\Odds\OddsBook;
use App\Services\FootballService;
use App\Services\PredictionService;

final class FootballController
{
    private const SECTIONS = ['program' => 'Program', 'sonuclar' => 'Sonuçlar', 'puan' => 'Puan durumu'];

    private readonly FootballService $football;

    public function __construct()
    {
        $this->football = new FootballService(App::db());
    }

    public function league(Request $request): Response
    {
        $league = isset(DataFiles::LEAGUES[$request->query('lig')]) ? $request->query('lig') : 'E0';
        $section = isset(self::SECTIONS[$request->query('bolum')]) ? $request->query('bolum') : 'program';
        $seasons = $this->football->seasons($league);
        $season = $this->pick($seasons, $request->query('sezon'));
        $page = max(1, min(100, (int) $request->query('sayfa')));
        $data = ['rows' => [], 'more' => false];
        if ($season !== null) {
            $data = $section === 'puan'
                ? ['rows' => $this->football->standings((int) $season['id']), 'more' => false]
                : $this->football->matches((int) $season['id'], $section === 'sonuclar', $page);
        }
        return $this->page('football/league', 'Futbol', $data + [
            'leagues' => array_map(static fn (array $l): string => $l[0], DataFiles::LEAGUES), 'league' => $league,
            'sections' => self::SECTIONS, 'section' => $section, 'seasons' => $seasons, 'season' => $season, 'page' => $page,
        ]);
    }

    public function team(Request $request): Response
    {
        $team = $this->football->team((int) $request->query('id')) ?? throw new HttpException(404, 'Bu takım bulunamadı.');
        $id = (int) $team['id'];
        $seasons = $this->football->teamSeasons($id);
        $season = $this->pick($seasons, $request->query('sezon')) ?? throw new HttpException(404, 'Bu takımın maçı bulunamadı.');
        return $this->page('football/team', $team['name'], [
            'team' => $team, 'seasons' => $seasons, 'season' => $season,
            'stats' => $this->football->teamStats($id, (int) $season['id']),
            'results' => $this->football->teamMatches($id, (int) $season['id'], true, 10),
            'upcoming' => $this->football->teamMatches($id, (int) $season['id'], false, 5),
        ]);
    }

    public function match(Request $request): Response
    {
        $match = $this->football->match((int) $request->query('id')) ?? throw new HttpException(404, 'Bu maç bulunamadı.');
        $prediction = (new PredictionService(App::db()))->match((int) $match['id']);
        $book = new OddsBook(App::db());
        return $this->page('football/match', $match['home'] . ' - ' . $match['away'], [
            'match' => $match,
            'prediction' => $prediction, 'odds' => $book->read([(int) $match['id'] => $prediction])[(int) $match['id']] ?? [], 'sites' => $book->manualNames(),
            'teams' => array_map(fn (int $id): array => [
                'stats' => $this->football->teamStats($id, (int) $match['season_id'], $match['match_date']),
                'matches' => $this->football->lastMatches($id, $match['match_date'], 5),
            ], ['home' => (int) $match['home_team_id'], 'away' => (int) $match['away_team_id']]),
            'meetings' => $this->football->meetings((int) $match['home_team_id'], (int) $match['away_team_id'], $match['match_date']),
        ]);
    }

    /** @param list<array<string, mixed>> $seasons @return array<string, mixed>|null */
    private function pick(array $seasons, string $id): ?array
    {
        foreach ($seasons as $season) {
            if ((string) $season['id'] === $id) {
                return $season;
            }
        }
        return $seasons[0] ?? null;
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, string $title, array $data): Response
    {
        return Response::html(View::render($view, $data + ['title' => $title, 'active' => '/futbol']));
    }
}
