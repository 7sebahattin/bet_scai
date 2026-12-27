<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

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
        try {
            $data = require $file;
        } catch (Throwable) {
            // Yazım hatasının iletisi şifrenin bir parçasını içerebilir; günlüğe geçirilmez.
            $data = null;
        }
        $db = is_array($data) ? ($data['veritabani'] ?? null) : null;
        if (!is_array($db) || !isset($db['sunucu'], $db['ad'], $db['kullanici'], $db['sifre']) || strlen((string) ($data['erisim_anahtari'] ?? '')) < 16) {
            throw new HttpException(500, 'Ayar dosyası (bet-ayar.php) eksik veya bozuk. Hosting panelinden dosyadaki tırnak ve virgülleri kontrol edin.');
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
