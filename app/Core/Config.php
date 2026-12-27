<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Web klasörünün dışındaki bet-ayar.php dosyasını okur. */
final class Config
{
    private static ?self $current = null;

    private function __construct(
        public readonly string $accessKey,
        public readonly string $dbHost,
        public readonly int $dbPort,
        public readonly string $dbName,
        public readonly string $dbUser,
        #[\SensitiveParameter] public readonly string $dbPassword,
    ) {
    }

    public static function exists(string $file): bool
    {
        return is_file($file);
    }

    public static function load(string $file): self
    {
        if (self::$current !== null) {
            return self::$current;
        }
        $data = require $file;
        $db = is_array($data) ? ($data['veritabani'] ?? null) : null;
        if (!is_array($db) || strlen((string) ($data['erisim_anahtari'] ?? '')) < 16) {
            throw new RuntimeException('bet-ayar.php eksik veya bozuk.');
        }
        return self::$current = new self(
            (string) $data['erisim_anahtari'],
            (string) $db['sunucu'],
            (int) ($db['port'] ?? 3306),
            (string) $db['ad'],
            (string) $db['kullanici'],
            (string) $db['sifre'],
        );
    }

    public static function current(): self
    {
        return self::$current ?? throw new RuntimeException('Ayarlar henüz yüklenmedi.');
    }
}
