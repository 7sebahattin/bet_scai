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
use App\Services\ValueService;

/** Elle oran girişi ve değer listesi. */
final class OddsController
{
    private const PROBABILITIES = [0, 30, 40, 50, 60, 70];
    private const VALUES = [-100 => 'Hepsi', 0 => '%0 ve üstü', 2 => '%2 ve üstü', 5 => '%5 ve üstü', 10 => '%10 ve üstü'];

    public function save(Request $request): Response
    {
        $db = App::db();
        $match = (new BetService($db))->match((int) $request->input('mac')) ?? throw new HttpException(404, 'Bu maç bulunamadı.');
        $error = $this->store(new OddsBook($db), $match, $request);
        Session::flash($error ?? 'Oranlar kaydedildi.');
        return Response::redirect(($match['sport'] === 'football' ? '/futbol' : '/basketbol') . '/mac?id=' . $match['id'] . '#oranlar');
    }

    public function values(Request $request): Response
    {
        $probability = (int) $request->query('olasilik');
        $value = $request->query('deger') === '' ? 0 : (int) $request->query('deger');
        $filters = [
            'spor' => in_array($request->query('tur'), ['futbol', 'basketbol'], true) ? $request->query('tur') : '',
            'en_az' => $request->decimal('en_az'), 'en_cok' => $request->decimal('en_cok'),
            'olasilik' => in_array($probability, self::PROBABILITIES, true) ? $probability : 0, 'deger' => isset(self::VALUES[$value]) ? $value : 0,
        ];
        return Response::html(View::render('odds/values', (new ValueService(App::db()))->find($filters) + [
            'title' => 'Bahis adayları', 'active' => '/gunluk-analiz', 'filters' => $filters, 'probabilities' => self::PROBABILITIES, 'values' => self::VALUES,
        ]));
    }

    /** @param array<string, mixed> $match @return string|null Kaydedilemediyse nedeni */
    private function store(OddsBook $book, array $match, Request $request): ?string
    {
        if ($match['status'] !== 'scheduled' || ($match['kickoff_at'] !== null && $match['kickoff_at'] <= utc_now())) {
            return 'Maç başladığı için oran girilemez.';
        }
        $sport = $match['sport'];
        $quotes = [];
        foreach ($sport === 'football' ? ['1X2' => 0.0, 'TOTAL' => 2.5, 'BTTS' => 0.0] : ['HANDICAP' => $request->decimal('cizgi_handicap'), 'TOTAL' => $request->decimal('cizgi_total'), 'WINNER' => 0.0] as $name => $line) {
            $market = $name === 'WINNER' ? 'HANDICAP' : $name;
            $odds = [];
            foreach (OddsBook::MARKETS[$market] as $side) {
                $key = strtolower("oran_{$name}_$side");
                $value = $request->decimal($key);
                if ($value === null ? trim($request->input($key)) !== '' : $value <= 1 || $value > 1000) {
                    return 'Oranları 1,85 gibi, 1\'den büyük sayı olarak yazın.';
                }
                if ($value !== null) {
                    $odds[$side] = $value;
                }
            }
            if ($odds === []) {
                continue;
            }
            $line = BetService::line("$market:" . array_key_first($odds), $sport, $line);
            if ($line === null) {
                return 'Handikap veya toplam çizgisini de yazın (örnek: -4,5 veya 221,5).';
            }
            $quotes[] = [$market, $line, $odds];
        }
        if ($quotes === []) {
            return 'En az bir oran yazın.';
        }
        App::db()->transaction(static function () use ($book, $match, $request, $quotes): void {
            $bookmaker = $book->manualBookmaker($request->input('site'));
            foreach ($quotes as [$market, $line, $odds]) {
                $book->save((int) $match['id'], $bookmaker, $market, $line, $odds, 'manual');
            }
            $book->attach((int) $match['id']);
        });
        return null;
    }
}
