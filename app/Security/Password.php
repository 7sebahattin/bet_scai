<?php
declare(strict_types=1);

namespace App\Security;

final class Password
{
    public static function hash(#[\SensitiveParameter] string $password): string
    {
        return password_hash($password, self::algorithm());
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, self::algorithm());
    }

    /** Sorun varsa açıklamasını döndürür. bcrypt 72 bayttan sonrasını yok saydığı için üst sınır var. */
    public static function problem(#[\SensitiveParameter] string $password, #[\SensitiveParameter] string $repeat, string $username): ?string
    {
        return match (true) {
            mb_strlen($password) < 12 => 'Şifre en az 12 karakter olmalı.',
            strlen($password) > 72 => 'Şifre çok uzun. En fazla 72 karakter kullanın, Türkçe harfler iki karakter sayılır.',
            $username !== '' && str_contains(mb_strtolower($password), mb_strtolower($username)) => 'Şifre, kullanıcı adınızı içermemeli.',
            count(array_unique(mb_str_split($password))) < 5 => 'Şifre çok basit. Daha çeşitli karakterler kullanın.',
            !hash_equals($password, $repeat) => 'İki şifre aynı değil.',
            default => null,
        };
    }

    private static function algorithm(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }
}
