<?php
declare(strict_types=1);

namespace App\Football;

use RuntimeException;

final class DownloadError extends RuntimeException
{
    /** @param bool $stop Kaynak bizi geri çevirdiyse diğer dosyalar da denenmez. */
    public function __construct(string $message, public readonly string $logCode, public readonly int $httpStatus = 0, public readonly bool $stop = false)
    {
        parent::__construct($message);
    }
}
