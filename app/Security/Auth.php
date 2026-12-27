<?php
declare(strict_types=1);

namespace App\Security;

use App\Core\App;
use App\Core\Config;

final class Auth
{
    private const MAX_FAILURES = 5;
    private const WINDOW_SECONDS = 900;

    /** @var array<string, mixed>|null */
    private static ?array $user = null;

    public static function isInstalled(): bool
    {
        return App::db()->tableExists('users') && (bool) App::db()->value('SELECT COUNT(*) FROM users');
    }

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (self::$user === null && isset($_SESSION['user_id'], $_SESSION['user_version'])) {
            self::$user = App::db()->row(
                'SELECT id, username, session_version, last_login_at FROM users WHERE id = ? AND session_version = ?',
                [$_SESSION['user_id'], $_SESSION['user_version']],
            );
        }
        return self::$user;
    }

    /** Başarısızsa kullanıcıya gösterilecek açıklamayı, başarılıysa null döndürür. */
    public static function attempt(string $username, #[\SensitiveParameter] string $password, string $ip): ?string
    {
        $attemptId = self::registerAttempt($ip);
        if ($attemptId === null) {
            return 'Çok fazla hatalı deneme yapıldı. 15 dakika sonra tekrar deneyin.';
        }
        $user = App::db()->row('SELECT * FROM users WHERE username = ?', [$username]);
        if ($user === null) {
            // Doğrulama kadar süren bir özet hesaplanır; yanıt süresi kullanıcı adını ele vermez.
            Password::hash($password);
        }
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            return 'Kullanıcı adı veya şifre yanlış.';
        }
        if (Password::needsRehash($user['password_hash'])) {
            App::db()->run('UPDATE users SET password_hash = ? WHERE id = ?', [Password::hash($password), $user['id']]);
        }
        self::clearAttempts($ip, $attemptId);
        self::login($user);
        return null;
    }

    /**
     * Denemeyi doğrulamadan önce kaydeder; aynı anda gelen istekler sınırı aşamaz.
     * Sınır dolduysa null döner.
     */
    public static function registerAttempt(string $ip): ?int
    {
        $db = App::db();
        $db->run('DELETE FROM login_attempts WHERE attempted_at < ?', [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
        $db->run('INSERT INTO login_attempts (ip_hash, attempted_at) VALUES (?, ?)', [self::ipHash($ip), utc_now()]);
        $id = (int) $db->pdo->lastInsertId();
        $since = gmdate('Y-m-d H:i:s', time() - self::WINDOW_SECONDS);
        $failures = (int) $db->value(
            'SELECT COUNT(*) FROM login_attempts WHERE ip_hash = ? AND success = 0 AND attempted_at > ?',
            [self::ipHash($ip), $since],
        );
        return $failures > self::MAX_FAILURES ? null : $id;
    }

    /** @param array<string, mixed> $user */
    public static function login(array $user): void
    {
        Session::reset();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_version'] = (int) $user['session_version'];
        App::db()->run('UPDATE users SET last_login_at = ? WHERE id = ?', [utc_now(), $user['id']]);
        self::$user = null;
    }

    public static function logout(): void
    {
        self::$user = null;
        Session::reset();
    }

    /** Şifre değişince diğer cihazlardaki oturumlar kapanır. */
    public static function changePassword(#[\SensitiveParameter] string $current, #[\SensitiveParameter] string $new, string $ip): ?string
    {
        $attemptId = self::registerAttempt($ip);
        if ($attemptId === null) {
            return 'Çok fazla hatalı deneme yapıldı. 15 dakika sonra tekrar deneyin.';
        }
        $id = (int) (self::user()['id'] ?? 0);
        if (!password_verify($current, (string) App::db()->value('SELECT password_hash FROM users WHERE id = ?', [$id]))) {
            return 'Mevcut şifre yanlış.';
        }
        self::clearAttempts($ip, $attemptId);
        App::db()->run('UPDATE users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?', [Password::hash($new), $id]);
        self::login((array) App::db()->row('SELECT * FROM users WHERE id = ?', [$id]));
        return null;
    }

    /** Şifresini unutan yönetici, sunucudaki erişim anahtarıyla yenisini belirler. Deneme sınırı girişle ortaktır. */
    public static function resetPassword(#[\SensitiveParameter] string $accessKey, #[\SensitiveParameter] string $new, #[\SensitiveParameter] string $repeat, string $ip): ?string
    {
        $attemptId = self::registerAttempt($ip);
        if ($attemptId === null) {
            return 'Çok fazla hatalı deneme yapıldı. 15 dakika sonra tekrar deneyin.';
        }
        if (!hash_equals(hash('sha256', Config::current()->accessKey), hash('sha256', $accessKey))) {
            return 'Erişim anahtarı yanlış.';
        }
        self::clearAttempts($ip, $attemptId);
        $user = (array) App::db()->row('SELECT id, username FROM users ORDER BY id LIMIT 1');
        $problem = Password::problem($new, $repeat, (string) $user['username']);
        if ($problem !== null) {
            return $problem;
        }
        App::db()->run('UPDATE users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?', [Password::hash($new), $user['id']]);
        self::login((array) App::db()->row('SELECT * FROM users WHERE id = ?', [$user['id']]));
        return null;
    }

    public static function clearAttempts(string $ip, int $attemptId): void
    {
        App::db()->run('DELETE FROM login_attempts WHERE ip_hash = ? AND success = 0 AND id <> ?', [self::ipHash($ip), $attemptId]);
        App::db()->run('UPDATE login_attempts SET success = 1 WHERE id = ?', [$attemptId]);
    }

    /** IPv6'da tek bağlantı 2^64 adres kullanabildiği için sınır, adresin ilk yarısına uygulanır. */
    private static function ipHash(string $ip): string
    {
        $binary = (string) @inet_pton($ip);
        if (strlen($binary) === 16 && !str_starts_with($binary, "\0\0\0\0\0\0\0\0\0\0\xff\xff")) {
            $ip = bin2hex(substr($binary, 0, 8));
        }
        return hash_hmac('sha256', $ip, Config::current()->accessKey);
    }
}
