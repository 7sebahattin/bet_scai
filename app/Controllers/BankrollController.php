<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\Auth;
use App\Security\Session;
use App\Services\BetService;

/** Kasa: açılış, birim tutarı, para ekleme ve çekme, hareketler. */
final class BankrollController
{
    private const SHOWN = 200;

    public function handle(Request $request): Response
    {
        $bets = new BetService(App::db());
        $error = null;
        if ($request->method === 'POST') {
            [$error, $message] = match ($request->input('islem')) {
                'ac' => [$bets->open((int) Auth::user()['id'], $request->decimal('kasa', true), $request->decimal('birim', true)), 'Kasa açıldı.'],
                'birim' => [$bets->setUnit($request->decimal('birim', true)), 'Birim tutarı değişti.'],
                'ekle' => [$bets->transfer(true, $request->decimal('tutar', true), $request->input('aciklama')), 'Para kasaya eklendi.'],
                'cek' => [$bets->transfer(false, $request->decimal('tutar', true), $request->input('aciklama')), 'Para kasadan çekildi.'],
                default => throw new HttpException(400, 'Geçersiz istek.'),
            };
            if ($error === null) {
                Session::flash($message);
                return Response::redirect('/kasa');
            }
        } else {
            $bets->settle();
        }
        $bankroll = $bets->bankroll();
        return Response::html(View::render('bankroll/index', [
            'title' => 'Kasa Yönetimi', 'active' => '/kasa', 'error' => $error, 'bankroll' => $bankroll,
            'transactions' => $bankroll === null ? [] : $bets->transactions((int) $bankroll['id'], self::SHOWN),
            'scripts' => ['vendor/chart.umd.min.js', 'js/kasa.js'],
        ]), $error === null ? 200 : 422);
    }
}
