<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** API anahtarları web klasörünün dışındaki bet-anahtarlar.php dosyasında durur; veritabanına ve günlüğe yazılmaz. */
final class ApiKeys
{
    /** Testler değiştirebilir. */
    public static ?string $directory = null;

    public static function get(string $source): ?string
    {
        return self::all()[$source] ?? null;
    }

    public static function set(string $source, #[\SensitiveParameter] string $key): void
    {
        $file = self::file();
        $temporary = $file . '.' . bin2hex(random_bytes(4));
        $content = "<?php\nreturn " . var_export([$source => $key] + self::all(), true) . ";\n";
        $old = umask(0077);
        $saved = @file_put_contents($temporary, $content) === strlen($content) && @rename($temporary, $file);
        umask($old);
        if (!$saved) {
            @unlink($temporary);
            throw new RuntimeException('Anahtar dosyası yazılamadı.');
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    /** Günlükten silinecek değerler. @return list<string> */
    public static function secrets(): array
    {
        return array_values(array_filter(self::all(), static fn (mixed $key): bool => is_string($key) && $key !== ''));
    }

    /** @return array<string, string> */
    private static function all(): array
    {
        $keys = is_file(self::file()) ? require self::file() : [];
        return is_array($keys) ? $keys : [];
    }

    private static function file(): string
    {
        return (self::$directory ?? dirname((string) realpath(APP_ROOT))) . '/bet-anahtarlar.php';
    }
}
