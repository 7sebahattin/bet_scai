<?php
declare(strict_types=1);

namespace App\Security;

use App\Core\HttpException;
use App\Core\Request;

final class Csrf
{
    public static function token(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function verify(Request $request): void
    {
        if (!hash_equals(self::token(), $request->input('_token'))) {
            throw new HttpException(419, 'Formun süresi doldu. Önceki sayfaya dönüp yenileyin ve tekrar deneyin.');
        }
    }
}
