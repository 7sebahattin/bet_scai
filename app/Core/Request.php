<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** @param array<string, mixed> $post */
    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly bool $secure,
        public readonly string $ip,
        private readonly array $post,
    ) {
    }

    public static function capture(): self
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = '/' . trim(rawurldecode(is_string($path) ? $path : '/'), '/');
        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path,
            ($https !== '' && $https !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https',
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            $_POST,
        );
    }

    public function input(string $key): string
    {
        $value = $this->post[$key] ?? '';
        return is_string($value) ? $value : '';
    }
}
