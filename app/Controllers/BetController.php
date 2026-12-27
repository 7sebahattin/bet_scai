<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Odds\OddsBook;
use App\Security\Session;
use App\Services\BetService;

/** Gerçek bahisler: liste, ekleme ve sonucu elle düzeltme. */
final class BetController
{
    private readonly BetService $bets;

    public function __construct()
    {
        $this->bets = new BetService(App::db());
    }

    public function index(Request $request): Response
    {
        if ($request->method === 'POST') {
            $status = $request->input('sonuc');
            $changed = in_array($status, ['won', 'lost', 'void'], true) && $this->bets->setStatus((int) $request->input('bahis'), $status);
            Session::flash($changed ? 'Bahsin sonucu kaydedildi, kasa güncellendi.' : 'Değişiklik yapılmadı.');
            return Response::redirect('/bahisler' . ($request->input('durum') === 'sonuclanan' ? '?durum=sonuclanan' : ''));
        }
        $this->bets->settle();
        $settled = $request->query('durum') === 'sonuclanan';
        $page = max(1, min(100, (int) $request->query('sayfa')));
        return $this->page('bets/index', 'Gerçek Bahislerim', $this->bets->bets($settled, $page) + [
            'settled' => $settled, 'page' => $page, 'summary' => $this->bets->summary(), 'bankroll' => $this->bets->bankroll(), 'choices' => $this->bets->choices(),
        ]);
    }

    public function add(Request $request): Response
    {
        $bankroll = $this->bets->bankroll();
        if ($bankroll === null) {
            Session::flash('Bahis kaydetmeden önce kasanızı açın.');
            return Response::redirect('/kasa');
        }
        $post = $request->method === 'POST';
        $read = $post ? $request->input(...) : $request->query(...);
        $match = $this->bets->match((int) $read('mac')) ?? throw new HttpException(404, 'Bu maç bulunamadı.');
        $error = null;
        if ($post) {
            $stake = $request->decimal('tutar', true);
            $error = $this->bets->add($match, $request->input('secim'), $request->decimal('cizgi'), $request->decimal('oran'), $stake, $request->input('site'));
            if ($error === null) {
                Session::flash('Bahis kaydedildi, tutar kasadan düşüldü.' . ($stake > (float) $bankroll['unit_stake'] ? ' Tutar, belirlediğiniz birimin (' . money($bankroll['unit_stake'], $bankroll['currency']) . ') üzerinde. Kaybı çıkarmak için tutar artırmak kasayı en hızlı eriten yoldur.' : ''));
                return Response::redirect('/bahisler' . ($match['status'] === 'finished' ? '?durum=sonuclanan' : ''));
            }
        }
        $form = array_map($read, ['secim' => 'secim', 'cizgi' => 'cizgi', 'oran' => 'oran', 'tutar' => 'tutar', 'site' => 'site']);
        $form['tutar'] = $form['tutar'] !== '' ? $form['tutar'] : number($bankroll['unit_stake']);
        return $this->page('bets/add', 'Bahis kaydet', ['match' => $match, 'bankroll' => $bankroll, 'form' => $form, 'error' => $error, 'selections' => BetService::selections($match), 'sites' => (new OddsBook(App::db()))->manualNames()], $error === null ? 200 : 422);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, string $title, array $data, int $status = 200): Response
    {
        return Response::html(View::render($view, $data + ['title' => $title, 'active' => '/bahisler']), $status);
    }
}
