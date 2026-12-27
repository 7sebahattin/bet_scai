<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Football\FormatError;
use App\Football\SyncService;
use App\Football\TeamDirectory;
use App\Security\Session;

final class SourcesController
{
    private const MAX_UPLOAD = 3_000_000;

    public function handle(Request $request): Response
    {
        $db = App::db();
        $sync = new SyncService($db);
        if ($request->method === 'GET') {
            return $this->page($sync, null);
        }
        $error = null;
        switch ($request->input('islem')) {
            case 'indir':
                $result = $sync->sync($request->input('dosya'));
                if ($request->wantsJson()) {
                    return Response::json($result);
                }
                if (!$result['ok']) {
                    return $this->page($sync, $result['message']);
                }
                Session::flash($result['message']);
                break;
            case 'yukle':
                $content = $request->upload('csv', self::MAX_UPLOAD);
                $ok = false;
                if ($content === null) {
                    $message = 'Dosya alınamadı. En fazla 3 MB boyutunda bir CSV seçin.';
                } else {
                    try {
                        $message = $sync->importUpload($content);
                        $ok = true;
                    } catch (FormatError $e) {
                        $message = $e->getMessage();
                    }
                }
                if ($request->wantsJson()) {
                    return Response::json(['ok' => $ok, 'message' => $message]);
                }
                if (!$ok) {
                    return $this->page($sync, $message);
                }
                Session::flash($message);
                break;
            case 'eslestir':
                $error = $this->linkTeam($request);
                if ($error !== null) {
                    return $this->page($sync, $error);
                }
                Session::flash('Takım eşleştirildi. Maçları, sezon programı bir sonraki güncellemede tamamlar.');
                break;
            default:
                throw new HttpException(400, 'Geçersiz istek.');
        }
        return Response::redirect('/veri-kaynaklari');
    }

    private function linkTeam(Request $request): ?string
    {
        $db = App::db();
        $row = $db->row('SELECT u.id, u.data_source_id, u.external_name, l.code, l.sport_id, l.country FROM unmatched_teams u JOIN leagues l ON l.id = u.league_id WHERE u.id = ?', [(int) $request->input('ad')]);
        $team = $row === null ? null : $db->row('SELECT id FROM teams WHERE id = ? AND sport_id = ? AND country = ?', [(int) $request->input('takim'), $row['sport_id'], $row['country']]);
        if ($row === null || $team === null) {
            return 'Listeden bir takım seçin.';
        }
        $db->transaction(static function () use ($db, $row, $team): void {
            (new TeamDirectory($db))->link((int) $row['data_source_id'], $row['code'] . ':' . $row['external_name'], (int) $team['id']);
            $db->run('DELETE FROM unmatched_teams WHERE id = ?', [$row['id']]);
        });
        return null;
    }

    private function page(SyncService $sync, ?string $error): Response
    {
        $db = App::db();
        $unmatched = $db->rows('SELECT u.id, u.external_name, l.name AS league, l.country FROM unmatched_teams u JOIN leagues l ON l.id = u.league_id ORDER BY l.id, u.external_name');
        return Response::html(View::render('sources/index', [
            'title' => 'Veri Kaynakları',
            'active' => '/veri-kaynaklari',
            'error' => $error,
            'files' => $sync->files(),
            'unmatched' => $unmatched,
            'teams' => $unmatched === [] ? [] : $db->rows("SELECT t.id, t.name, t.country FROM teams t JOIN sports s ON s.id = t.sport_id WHERE s.code = 'football' ORDER BY t.name"),
        ]), $error === null ? 200 : 422);
    }
}
