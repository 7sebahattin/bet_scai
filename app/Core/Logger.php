<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/** Hataları PHP günlüğüne (bootstrap.php: storage/logs) yazar. Gizli değerleri siler. */
final class Logger
{
    public static function exception(Throwable $e): void
    {
        $message = str_replace(["\r", "\n"], ' ', $e->getMessage());
        foreach ([static fn (): array => [Config::current()->dbPassword, Config::current()->accessKey], ApiKeys::secrets(...)] as $secrets) {
            try {
                $message = str_replace($secrets(), '***', $message);
            } catch (Throwable) {
                // Ayar okunamadan oluşan hatada silinecek gizli değer de yoktur.
            }
        }
        error_log(sprintf('%s: %s (%s:%d)', $e::class, $message, basename($e->getFile()), $e->getLine()));
    }
}
