<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\Auth;
use App\Security\Password;
use App\Security\Session;
use App\Services\BackupService;
use App\Services\HealthService;
use Throwable;

final class SettingsController
{
    public function handle(Request $request): Response
    {
        $error = null;
        $backups = new BackupService(App::db());
        if ($request->method === 'POST' && $request->input('islem') === 'yedek_al') {
            try {
                $backups->create();
                Session::flash('Yedek alındı.');
            } catch (Throwable $e) {
                Logger::exception($e);
                Session::flash('Yedek alınamadı. Hostingde disk alanı dolmuş olabilir.');
            }
            return Response::redirect('/ayarlar');
        }
        if ($request->method === 'POST' && $request->input('islem') === 'yedek_indir') {
            $path = $backups->path($request->input('dosya')) ?? throw new HttpException(404, 'Bu yedek artık yok.');
            Session::release();
            return Response::download($path);
        }
        if ($request->method === 'POST') {
            $new = $request->input('password');
            $error = Password::problem($new, $request->input('password_repeat'), (string) Auth::user()['username'])
                ?? Auth::changePassword($request->input('current_password'), $new, $request->ip);
            if ($error === null) {
                Session::flash('Şifre değiştirildi. Diğer cihazlardaki oturumlar kapatıldı.');
                return Response::redirect('/ayarlar');
            }
        }
        $health = new HealthService(App::db());
        return Response::html(View::render('settings/index', [
            'title' => 'Ayarlar',
            'active' => '/ayarlar',
            'error' => $error,
            'user' => Auth::user(),
            'migrations' => App::migrator()->records(),
            'keep' => BackupService::KEEP,
            'backups' => $backups->all(),
            'checks' => $health->checks(),
            'log' => $health->log(),
            'dbVersion' => (string) App::db()->value('SELECT VERSION()'),
        ]), $error === null ? 200 : 422);
    }
}
