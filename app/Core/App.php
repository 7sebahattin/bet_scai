<?php
declare(strict_types=1);

namespace App\Core;

use App\Controllers\AnalysisController;
use App\Controllers\AuthController;
use App\Controllers\BankrollController;
use App\Controllers\BasketballController;
use App\Controllers\BetController;
use App\Controllers\DashboardController;
use App\Controllers\FootballController;
use App\Controllers\LabController;
use App\Controllers\ModelController;
use App\Controllers\OddsController;
use App\Controllers\PaperController;
use App\Controllers\PerformanceController;
use App\Controllers\SettingsController;
use App\Controllers\SetupController;
use App\Controllers\SourcesController;
use App\Controllers\UpdateController;
use App\Football\SyncService;
use App\Security\Auth;
use App\Security\Csrf;
use App\Security\Session;
use App\Services\Automation;
use Throwable;

final class App
{
    private static string $publicPath = '';
    private static ?Database $db = null;

    public static function publicPath(): string
    {
        return self::$publicPath;
    }

    public static function db(): Database
    {
        return self::$db ??= Database::connect(Config::load(dirname(self::$publicPath) . '/bet-ayar.php'));
    }

    public static function migrator(): Migrator
    {
        return new Migrator(self::db(), APP_ROOT . '/database/migrations');
    }

    public static function run(string $publicPath): void
    {
        self::$publicPath = $publicPath;
        try {
            self::handle()->send();
        } catch (HttpException $e) {
            self::errorPage($e->status, $e->getMessage())->send();
        } catch (Throwable $e) {
            Logger::exception($e);
            self::errorPage(500, 'Beklenmeyen bir sorun oluştu. Ayrıntı sunucudaki günlüğe yazıldı.')->send();
        }
    }

    private static function handle(): Response
    {
        $request = Request::capture();
        if (!$request->secure && PHP_SAPI !== 'cli-server') {
            throw new HttpException(403, 'Bu site yalnızca HTTPS ile çalışır. Adresin başına https:// yazın.');
        }
        if (!Config::exists(dirname(self::$publicPath) . '/bet-ayar.php')) {
            return Response::redirect('/bet-kontrol/kurulum.php');
        }
        Session::start($request->secure, $request->path === '/otomatik');
        if ($request->method === 'POST') {
            Csrf::verify($request);
        }

        // Yönetici hesabı yoksa yalnızca kurulum ekranı açıktır.
        $installed = Auth::isInstalled();
        if ($request->path === '/kurulum') {
            return $installed ? Response::redirect('/') : (new SetupController())->handle($request);
        }
        if (!$installed) {
            return Response::redirect('/kurulum');
        }
        if ($request->path === '/giris') {
            return (new AuthController())->login($request);
        }
        if ($request->path === '/sifre-sifirla') {
            return (new AuthController())->reset($request);
        }
        if (Auth::user() === null) {
            return Response::redirect('/giris');
        }

        if ($request->path === '/cikis' && $request->method === 'POST') {
            return (new AuthController())->logout();
        }
        if ($request->path === '/guncelleme') {
            return (new UpdateController())->handle($request);
        }
        if (self::migrator()->pending() !== []) {
            return Response::redirect('/guncelleme');
        }

        if ($request->path === '/ayarlar') {
            return (new SettingsController())->handle($request);
        }
        if ($request->path === '/veri-kaynaklari') {
            return (new SourcesController())->handle($request);
        }
        if ($request->path === '/otomatik' && $request->method === 'POST') {
            Session::release();
            $step = (new SyncService(self::db()))->next();
            if ($step['done'] && $step['ok']) {
                Automation::process(self::db());
            }
            return Response::json($step);
        }
        if ($request->path === '/oranlar' && $request->method === 'POST') {
            return (new OddsController())->save($request);
        }
        if ($request->path === '/bahisler') {
            return (new BetController())->index($request);
        }
        if ($request->path === '/bahisler/ekle') {
            return (new BetController())->add($request);
        }
        if ($request->path === '/kasa') {
            return (new BankrollController())->handle($request);
        }
        if ($request->path === '/sanal-kasa') {
            return (new PaperController())->handle($request);
        }
        if ($request->path === '/modeller') {
            return (new ModelController())->handle($request);
        }
        if ($request->path === '/modeller/adim' && $request->method === 'POST') {
            Session::release();
            return (new ModelController())->step();
        }
        if ($request->path === '/gunluk-analiz') {
            return (new AnalysisController())->daily($request);
        }
        if ($request->method !== 'GET') {
            throw new HttpException(405, 'Bu işlem bu sayfada yapılamaz.');
        }
        if ($request->path === '/') {
            return (new DashboardController())->index();
        }
        if ($request->path === '/tahminler') {
            return (new AnalysisController())->history($request);
        }
        if ($request->path === '/futbol') {
            return (new FootballController())->league($request);
        }
        if ($request->path === '/futbol/takim') {
            return (new FootballController())->team($request);
        }
        if ($request->path === '/futbol/mac') {
            return (new FootballController())->match($request);
        }
        if ($request->path === '/basketbol') {
            return (new BasketballController())->league($request);
        }
        if ($request->path === '/basketbol/takim') {
            return (new BasketballController())->team($request);
        }
        if ($request->path === '/basketbol/mac') {
            return (new BasketballController())->match($request);
        }
        if ($request->path === '/laboratuvar') {
            return (new LabController())->index($request);
        }
        if ($request->path === '/performans') {
            return (new PerformanceController())->index($request);
        }
        throw new HttpException(404, 'Aradığınız sayfa bulunamadı.');
    }

    private static function errorPage(int $status, string $message): Response
    {
        return Response::html(View::render('error', ['title' => 'Sayfa açılamadı', 'message' => $message], 'guest'), $status);
    }
}
