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
use App\Football\DownloadError;
use App\Football\FormatError;
use App\Football\SyncService;
use App\Football\TeamDirectory;
use App\Odds\IddaaBulletin;
use App\Odds\OddsFiles;
use App\Odds\OddsImporter;
use App\Odds\OddsPapi;
use App\Odds\TempobetReader;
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
            case 'anahtar':
                $source = $request->input('kaynak');
                $error = $this->saveKey($source, trim($request->input('anahtar')));
                if ($error !== null) {
                    return $this->page($error);
                }
                Session::flash('Anahtar çalışıyor ve kaydedildi. ' . ($source === NbaFiles::SOURCE ? 'NBA maçları' : 'Oranlar') . ' kendiliğinden inecek.');
                return Response::redirect('/veri-kaynaklari');
            case 'yapistir':
            case 'adres':
                try {
                    $message = $this->savePage($request->input('islem') === 'adres'
                        ? (new SyncService(App::db()))->page(TempobetReader::code(), trim($request->input('adres')))
                        : $request->input('sayfa'));
                } catch (DownloadError | FormatError $e) {
                    return $this->page('Tempobet: ' . $e->getMessage() . ($e instanceof DownloadError ? ' Sayfayı yapıştırarak da ekleyebilirsiniz.' : ''));
                }
                Session::flash($message);
                return Response::redirect('/veri-kaynaklari#tempobet');
            default:
                throw new HttpException(400, 'Geçersiz istek.');
        }
    }

    /** Sayfanın kendisi saklanmaz, yalnızca oranları kaydedilir. */
    private function savePage(string $content): string
    {
        $parts = [];
        foreach (TempobetReader::events($content, time()) as $league => $events) {
            $parts[] = (new OddsImporter(App::db()))->import($events, $league, TempobetReader::code());
        }
        return 'Tempobet: ' . implode(' ', $parts);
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

    private function saveKey(string $source, #[\SensitiveParameter] string $key): ?string
    {
        if (!in_array($source, [NbaFiles::SOURCE, OddsFiles::SOURCE, OddsPapi::SOURCE], true)) {
            return 'Geçersiz kaynak.';
        }
        if (preg_match('/^[A-Za-z0-9_-]{16,100}$/', $key) !== 1) {
            return 'Anahtarı kaynağın size verdiği yerden kopyalayıp eksiksiz yapıştırın.';
        }
        $db = App::db();
        $error = (new SyncService($db))->checkKey($source, $key);
        if ($error !== null) {
            return $error . ' Anahtar kaydedilmedi.';
        }
        ApiKeys::set($source, $key);
        $db->run('UPDATE data_files f JOIN data_sources d ON d.id = f.data_source_id SET f.failed_at = NULL WHERE d.code = ?', [$source]);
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
            'hasOddsKey' => ApiKeys::get(OddsFiles::SOURCE) !== null, 'credits' => OddsFiles::remaining($db),
            'lastOdds' => $db->value("SELECT MAX(o.captured_at) FROM odds_snapshots o JOIN data_sources d ON d.id = o.data_source_id WHERE d.code = 'odds_api'") ?: null,
            'hasPapiKey' => ApiKeys::get(OddsPapi::SOURCE) !== null, 'papiLeft' => OddsPapi::remaining($db),
            'iddaa' => $db->row("SELECT imported_at, message FROM data_files WHERE file_key = ?", [IddaaBulletin::KEY]) ?: null,
            'tempobetUrl' => (string) $db->value("SELECT base_url FROM data_sources WHERE code = 'tempobet'"),
            'lastPaste' => $db->value("SELECT MAX(o.captured_at) FROM odds_snapshots o JOIN data_sources d ON d.id = o.data_source_id WHERE d.code = 'tempobet'") ?: null,
            'lastRun' => Automation::lastRun($db),
            'command' => Automation::command(),
            'lastUpdate' => $db->value('SELECT MAX(imported_at) FROM data_files'),
            'unmatched' => $unmatched,
            'teams' => $unmatched === [] ? [] : $db->rows("SELECT t.id, t.name, t.country FROM teams t JOIN sports s ON s.id = t.sport_id WHERE s.code = 'football' ORDER BY t.name"),
        ]), $error === null ? 200 : 422);
    }
}
