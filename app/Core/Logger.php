<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/** Hataları web klasörünün dışındaki günlüğe yazar. Gizli değerleri siler. */
final class Logger
{
    public static function exception(Throwable $e): void
    {
        $message = str_replace(["\r", "\n"], ' ', $e->getMessage());
        try {
            $config = Config::current();
            $message = str_replace([$config->dbPassword, $config->accessKey], '***', $message);
        } catch (Throwable) {
            // Ayar okunamadan oluşan hatada silinecek gizli değer de yoktur.
        }
        $line = sprintf("%s %s: %s (%s:%d)\n", utc_now(), $e::class, $message, basename($e->getFile()), $e->getLine());
        $directory = APP_ROOT . '/storage/logs';
        if (!is_dir($directory)) {
            @mkdir($directory, 0700, true);
        }
        if (@file_put_contents($directory . '/app-' . gmdate('Y-m') . '.log', $line, FILE_APPEND | LOCK_EX) === false) {
            error_log(rtrim($line));
        }
    }
}
