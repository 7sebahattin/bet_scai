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
use App\Football\SyncService;
use App\Football\TeamDirectory;
use App\Security\Session;
use App\Services\Automation;
use App\Services\BasketballService;
use App\Services\FootballService;

final class SourcesController
{
    public function handle(Request $request): Response
    {
        if ($request->method === 'GET') {
            return $this->page(null);
        }
        switch ($request->input('islem')) {
            case 'eslestir':
                $error = $this->linkTeam($request);
                if ($error !== null) {
                    return $this->page($error);
                }
                Session::flash('Takım eşleştirildi. Maçları sonraki güncellemede tamamlanır.');
                return Response::redirect('/veri-kaynaklari');
            case 'nba-anahtari':
                $error = $this->saveNbaKey(trim($request->input('anahtar')));
                if ($error !== null) {
                    return $this->page($error);
                }
                Session::flash('Anahtar çalışıyor ve kaydedildi. NBA maçları kendiliğinden inecek.');
                return Response::redirect('/veri-kaynaklari');
            default:
                throw new HttpException(400, 'Geçersiz istek.');
        }
    }

    private function linkTeam(Request $request): ?string
    {
        $db = App::db();
        $row = $db->row('SELECT u.id, d.code AS source, u.external_name, l.code, l.sport_id, l.country FROM unmatched_teams u JOIN leagues l ON l.id = u.league_id
            JOIN data_sources d ON d.id = u.data_source_id WHERE u.id = ?', [(int) $request->input('ad')]);
        $team = $row === null ? null : $db->row('SELECT id FROM teams WHERE id = ? AND sport_id = ? AND country = ?', [(int) $request->input('takim'), $row['sport_id'], $row['country']]);
        if ($row === null || $team === null) {
            return 'Listeden bir takım seçin.';
        }
        $db->transaction(static function () use ($db, $row, $team): void {
            (new TeamDirectory($db))->link($row['source'], $row['code'], $row['external_name'], (int) $team['id']);
            $db->run('DELETE FROM unmatched_teams WHERE id = ?', [$row['id']]);
            // Atlanan maçların haftaları beklemeden yeniden alınsın.
            $db->run("DELETE FROM data_files WHERE file_key LIKE ?", ['hafta-' . $row['code'] . '-%']);
        });
        return null;
    }

    private function saveNbaKey(#[\SensitiveParameter] string $key): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]{16,100}$/', $key) !== 1) {
            return 'Anahtarı balldontlie hesabınızdan kopyalayıp eksiksiz yapıştırın.';
        }
        $db = App::db();
        $error = (new SyncService($db))->checkNbaKey($key);
        if ($error !== null) {
            return $error . ' Anahtar kaydedilmedi.';
        }
        ApiKeys::set(NbaFiles::SOURCE, $key);
        $db->run('UPDATE data_files f JOIN data_sources d ON d.id = f.data_source_id SET f.failed_at = NULL WHERE d.code = ?', [NbaFiles::SOURCE]);
        return null;
    }

    private function page(?string $error): Response
    {
        $db = App::db();
        $sync = new SyncService($db);
        $label = DataFiles::label(DataFiles::currentSeason());
        $unmatched = $db->rows('SELECT u.id, u.external_name, l.name AS league, l.country FROM unmatched_teams u JOIN leagues l ON l.id = u.league_id WHERE l.is_active = 1 ORDER BY l.id, u.external_name');
        return Response::html(View::render('sources/index', [
            'title' => 'Veri Kaynakları',
            'active' => '/veri-kaynaklari',
            'error' => $error,
            'due' => count($sync->due()),
            'failures' => $sync->failures(),
            'season' => $label,
            'leagues' => (new FootballService($db))->leagueStatus($label),
            'pastResults' => (int) $db->value("SELECT COUNT(*) FROM matches m JOIN seasons s ON s.id = m.season_id JOIN leagues l ON l.id = s.league_id JOIN sports p ON p.id = l.sport_id
                WHERE p.code = 'football' AND l.is_active = 1 AND m.status = 'finished' AND s.label <> ?", [$label]),
            'nba' => (new BasketballService($db))->status($label),
            'hasNbaKey' => ApiKeys::get(NbaFiles::SOURCE) !== null,
            'lastRun' => Automation::lastRun($db),
            'command' => Automation::command(),
            'lastUpdate' => $db->value('SELECT MAX(imported_at) FROM data_files'),
            'unmatched' => $unmatched,
            'teams' => $unmatched === [] ? [] : $db->rows("SELECT t.id, t.name, t.country FROM teams t JOIN sports s ON s.id = t.sport_id WHERE s.code = 'football' ORDER BY t.name"),
        ]), $error === null ? 200 : 422);
    }
}
