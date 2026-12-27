<?php
declare(strict_types=1);

namespace App\Football;

use RuntimeException;

/** Dosya beklenen biçimde değil; mesaj kullanıcıya gösterilir. */
final class FormatError extends RuntimeException
{
}
