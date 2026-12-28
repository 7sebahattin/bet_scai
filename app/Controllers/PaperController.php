<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Odds\Decision;
use App\Security\Session;
use App\Services\PaperService;

/** İki sanal Kelly kasası: iddaa ve yurt dışı oranlarıyla. Gerçek para kullanılmaz. */
final class PaperController
{
    private const SHOWN = 100;

    public function handle(Request $request): Response
    {
        $paper = new PaperService(App::db());
        $chosen = $request->method === 'POST' ? $request->input('kaynak') : $request->query('kasa');
        $source = isset(Decision::SOURCES[$chosen]) ? $chosen : 'iddaa';
        $error = null;
        if ($request->method === 'POST') {
            switch ($request->input('islem')) {
                case 'durdur':
                    $paper->pause($source, true);
                    $message = 'Sanal kasa durduruldu. Bekleyen bahisler yine sonuçlanır.';
                    break;
                case 'surdur':
                    $paper->pause($source, false);
                    $message = 'Sanal kasa yeniden oynuyor.';
                    break;
                case 'yeniden':
                    $error = $paper->restart($source, $request->decimal('kasa', true));
                    $message = 'Yeni deneme başladı.';
                    break;
                default:
                    throw new HttpException(400, 'Geçersiz istek.');
            }
            if ($error === null) {
                Session::flash($message);
                return Response::redirect('/sanal-kasa?kasa=' . $source);
            }
        }
        $paper->run();
        $boxes = [];
        foreach (array_keys(Decision::SOURCES) as $code) {
            $account = $paper->account($code);
            $boxes[$code] = ['account' => $account, 'report' => $paper->report($account), 'now' => $paper->candidates($code), 'pending' => $paper->bets((int) $account['id'], false, self::SHOWN)];
        }
        return Response::html(View::render('paper/index', [
            'title' => 'Sanal Kasa', 'active' => '/sanal-kasa', 'error' => $error, 'source' => $source, 'boxes' => $boxes,
            'settled' => $paper->bets((int) $boxes[$source]['account']['id'], true, self::SHOWN), 'limit' => self::SHOWN,
            'scripts' => ['vendor/chart.umd.min.js', 'js/kasa.js'],
        ]), $error === null ? 200 : 422);
    }
}
