<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\Session;
use App\Services\BackupService;
use Throwable;

/** Yeni sürümle gelen veritabanı göçlerini onayla uygular. */
final class UpdateController
{
    public function handle(Request $request): Response
    {
        $migrator = App::migrator();
        $pending = $migrator->pending();
        if ($pending === []) {
            return Response::redirect('/');
        }
        $error = null;
        if ($request->method === 'POST') {
            $stage = 'backup';
            try {
                // Yarım kalmış göçün yedeği ilk denemede alınmıştır.
                if (array_filter($migrator->records(), static fn (array $r): bool => $r['applied_at'] === null) === []) {
                    (new BackupService(App::db()))->create();
                }
                $stage = 'migrate';
                $migrator->migrate();
                Session::flash('Yedek alındı ve veritabanı güncellendi.');
                return Response::redirect('/');
            } catch (Throwable $e) {
                Logger::exception($e);
                $error = $stage === 'backup' ? 'Yedek alınamadığı için güncelleme başlatılmadı, veriler değişmedi. Hostingde disk alanı dolmuş olabilir; yer açıp yeniden deneyin.' : 'Güncelleme tamamlanamadı. Biten adımlar kayıtlı; düğmeye yeniden basınca kaldığı yerden sürer. Sorun sürerse ayrıntı sunucudaki günlüktedir.';
                $pending = $migrator->pending();
            }
        }
        return Response::html(View::render('update', ['title' => 'Veritabanı güncellemesi', 'pending' => $pending, 'error' => $error], 'guest'), $error === null ? 200 : 500);
    }
}
