<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\Session;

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
        if ($request->method === 'POST') {
            $migrator->migrate();
            Session::flash('Veritabanı güncellendi.');
            return Response::redirect('/');
        }
        return Response::html(View::render('update', ['title' => 'Veritabanı güncellemesi', 'pending' => $pending], 'guest'));
    }
}
