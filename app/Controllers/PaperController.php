<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiKeys;
use App\Core\App;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Odds\OddsFiles;
use App\Security\Session;
use App\Services\PaperService;

/** Sanal Kelly kasası. Gerçek para kullanılmaz. */
final class PaperController
{
    private const SHOWN = 100;

    public function handle(Request $request): Response
    {
        $paper = new PaperService(App::db());
        $error = null;
        if ($request->method === 'POST') {
            switch ($request->input('islem')) {
                case 'durdur':
                    $paper->pause(true);
                    $message = 'Sanal kasa durduruldu. Bekleyen bahisler yine sonuçlanır.';
                    break;
                case 'surdur':
                    $paper->pause(false);
                    $message = 'Sanal kasa yeniden oynuyor.';
                    break;
                case 'yeniden':
                    $error = $paper->restart($request->decimal('kasa', true));
                    $message = 'Yeni deneme başladı.';
                    break;
                default:
                    throw new HttpException(400, 'Geçersiz istek.');
            }
            if ($error === null) {
                Session::flash($message);
                return Response::redirect('/sanal-kasa');
            }
        }
        $paper->run();
        $account = $paper->account();
        return Response::html(View::render('paper/index', [
            'title' => 'Sanal Kasa', 'active' => '/sanal-kasa', 'error' => $error, 'account' => $account, 'report' => $paper->report($account), 'now' => $paper->candidates(),
            'pending' => $paper->bets((int) $account['id'], false, self::SHOWN), 'settled' => $paper->bets((int) $account['id'], true, self::SHOWN), 'limit' => self::SHOWN,
            'hasKey' => ApiKeys::get(OddsFiles::SOURCE) !== null, 'scripts' => ['vendor/chart.umd.min.js', 'js/kasa.js'],
        ]), $error === null ? 200 : 422);
    }
}
