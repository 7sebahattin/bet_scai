<?php
declare(strict_types=1);

namespace App\Football;

use RuntimeException;

final class DownloadError extends RuntimeException
{
    public function __construct(string $message, public readonly string $logCode, public readonly int $httpStatus = 0)
    {
        parent::__construct($message);
    }
}
