<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\Auth;
use App\Security\Password;
use App\Security\Session;

final class SettingsController
{
    public function handle(Request $request): Response
    {
        $error = null;
        if ($request->method === 'POST') {
            $new = $request->input('password');
            $error = Password::problem($new, $request->input('password_repeat'), (string) Auth::user()['username'])
                ?? Auth::changePassword($request->input('current_password'), $new, $request->ip);
            if ($error === null) {
                Session::flash('Şifre değiştirildi. Diğer cihazlardaki oturumlar kapatıldı.');
                return Response::redirect('/ayarlar');
            }
        }
        return Response::html(View::render('settings/index', [
            'title' => 'Ayarlar',
            'active' => '/ayarlar',
            'error' => $error,
            'user' => Auth::user(),
            'migrations' => App::migrator()->records(),
            'dbVersion' => (string) App::db()->value('SELECT VERSION()'),
        ]), $error === null ? 200 : 422);
    }
}
