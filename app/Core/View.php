<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    /** @param array<string, mixed> $data */
    public static function render(string $view, array $data = [], string $layout = 'app'): string
    {
        $content = self::capture($view, $data);
        return self::capture('layouts/' . $layout, $data + ['content' => $content, 'title' => 'bet.scai.tr']);
    }

    /** Tema çerezden okunur, böylece sayfa açılırken renk değişmez. */
    public static function theme(): string
    {
        return ($_COOKIE['tema'] ?? '') === 'light' ? 'light' : 'dark';
    }

    /** @param array<string, mixed> $__data */
    private static function capture(string $__view, array $__data): string
    {
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            require APP_ROOT . '/views/' . $__view . '.php';
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
