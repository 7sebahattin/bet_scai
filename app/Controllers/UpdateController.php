<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\Session;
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
            try {
                $migrator->migrate();
                Session::flash('Veritabanı güncellendi.');
                return Response::redirect('/');
            } catch (Throwable $e) {
                Logger::exception($e);
                $error = 'Güncelleme tamamlanamadı. Biten adımlar kayıtlı; düğmeye yeniden basınca kaldığı yerden sürer. Sorun sürerse ayrıntı sunucudaki günlüktedir.';
                $pending = $migrator->pending();
            }
        }
        return Response::html(View::render('update', ['title' => 'Veritabanı güncellemesi', 'pending' => $pending, 'error' => $error], 'guest'), $error === null ? 200 : 500);
    }
}
