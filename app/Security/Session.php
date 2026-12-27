<?php
declare(strict_types=1);

namespace App\Security;

use App\Core\HttpException;

final class Session
{
    private const IDLE_SECONDS = 7200;
    private const ABSOLUTE_SECONDS = 43200;
    private const ROTATE_SECONDS = 900;

    public static function start(bool $secure): void
    {
        $directory = APP_ROOT . '/storage/sessions';
        if (is_dir($directory) || @mkdir($directory, 0700, true)) {
            session_save_path($directory);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) self::ABSOLUTE_SECONDS);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        session_name($secure ? '__Host-bet' : 'bet');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
        if (!session_start()) {
            throw new HttpException(500, 'Oturum açılamadı. Sunucuda disk alanı dolmuş olabilir.');
        }

        $now = time();
        $created = (int) ($_SESSION['created'] ?? $now);
        if ($now - (int) ($_SESSION['seen'] ?? $now) > self::IDLE_SECONDS || $now - $created > self::ABSOLUTE_SECONDS) {
            self::reset();
            $created = $now;
        }
        $_SESSION['created'] = $created;
        $_SESSION['seen'] = $now;
        if ($now - (int) ($_SESSION['rotated'] ?? $now) > self::ROTATE_SECONDS) {
            session_regenerate_id(true);
            $_SESSION['rotated'] = $now;
        }
        $_SESSION['rotated'] ??= $now;
    }

    /** Oturum dosyasını bırakır; uzun süren istek diğer sayfaları bekletmez. */
    public static function release(): void
    {
        session_write_close();
    }

    /** Oturumu boşaltır ve yeni kimlik verir. */
    public static function reset(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['created'] = $_SESSION['seen'] = $_SESSION['rotated'] = time();
    }

    public static function flash(string $message): void
    {
        $_SESSION['flash'] = $message;
    }

    public static function takeFlash(): ?string
    {
        $message = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $message;
    }
}
