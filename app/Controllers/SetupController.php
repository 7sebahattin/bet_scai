<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Config;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\Auth;
use App\Security\Password;
use Throwable;

/** Tabloları ve ilk yönetici hesabını oluşturur. Hesap varken App bu ekranı açmaz. */
final class SetupController
{
    public function handle(Request $request): Response
    {
        $error = null;
        $username = trim($request->input('username'));
        if ($request->method === 'POST') {
            $error = $this->install($request, $username);
            if ($error === null) {
                return Response::redirect('/');
            }
        }
        return Response::html(View::render('auth/setup', [
            'title' => 'Yönetici hesabı', 'error' => $error, 'username' => $username,
        ], 'guest'), $error === null ? 200 : 422);
    }

    private function install(Request $request, string $username): ?string
    {
        $db = App::db();
        // Anahtar denemeleri gecikmeyle ve teker teker işlenir; tablolar henüz olmayabilir.
        if ((int) $db->value("SELECT GET_LOCK('bet_setup', 0)") !== 1) {
            return 'Başka bir kurulum denemesi sürüyor. Birkaç saniye sonra tekrar deneyin.';
        }
        if (!hash_equals(hash('sha256', Config::current()->accessKey), hash('sha256', $request->input('access_key')))) {
            sleep(2);
            return 'Erişim anahtarı yanlış. İlk kurulumda belirlediğiniz anahtarı yazın.';
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            return 'Kullanıcı adı 3-50 karakter olmalı ve yalnızca harf (Türkçe karakter olmadan), rakam, nokta, tire veya alt çizgi içermeli.';
        }
        $problem = Password::problem($request->input('password'), $request->input('password_repeat'), $username);
        if ($problem !== null) {
            return $problem;
        }

        try {
            App::migrator()->migrate();
        } catch (Throwable $e) {
            Logger::exception($e);
            return 'Tablolar oluşturulamadı. Biten adımlar kayıtlı; yeniden denerseniz kaldığı yerden sürer. Sorun sürerse ayrıntı sunucudaki günlüktedir.';
        }
        if ((int) $db->value('SELECT COUNT(*) FROM users') > 0) {
            return 'Yönetici hesabı zaten oluşturulmuş. Giriş sayfasına gidin.';
        }
        $db->run('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)', [$username, Password::hash($request->input('password')), utc_now()]);
        Auth::login((array) $db->row('SELECT * FROM users WHERE username = ?', [$username]));
        return null;
    }
}
