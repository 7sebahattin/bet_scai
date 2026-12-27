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
use App\Services\LearningService;

/** Model sürümleri: arama, onay, ret ve önceki sürüme dönüş. */
final class ModelController
{
    private const STEP_SECONDS = 3.0;

    public function handle(Request $request): Response
    {
        $learning = new LearningService(App::db());
        $sport = ($request->method === 'POST' ? $request->input('spor') : $request->query('spor')) === 'basketbol' ? 'basketbol' : 'futbol';
        $code = $sport === 'futbol' ? 'football' : 'basketball';
        if ($request->method === 'POST') {
            $version = (int) $request->input('surum');
            Session::flash(match ($request->input('islem')) {
                'ara' => $learning->start($code) ?? 'Arama başladı.',
                'durdur' => self::cancel($learning),
                'onayla' => $learning->approve($version, (int) Auth::user()['id']) ? 'Sürüm etkinleşti. Yeni tahminler bu sürümle yapılacak, eski tahminler değişmedi.' : 'Bu sürüm etkinleştirilemez.',
                'reddet' => $learning->reject($version) ? 'Aday sürüm reddedildi.' : 'Bu sürüm onay beklemiyor.',
                default => throw new HttpException(400, 'Geçersiz istek.'),
            });
            return Response::redirect('/modeller' . ($sport === 'futbol' ? '' : '?spor=basketbol'));
        }
        return Response::html(View::render('models/index', [
            'title' => 'Model Yönetimi', 'active' => '/modeller', 'sport' => $sport,
            'versions' => $learning->versions($code), 'running' => $learning->running(), 'last' => $learning->last($code), 'obstacle' => $learning->obstacle($code),
            'scripts' => ['js/modeller.js'],
        ]));
    }

    public function step(): Response
    {
        return Response::json((new LearningService(App::db()))->advance(self::STEP_SECONDS));
    }

    private static function cancel(LearningService $learning): string
    {
        $learning->cancel();
        return 'Arama durduruldu.';
    }
}
