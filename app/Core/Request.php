<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** @param array<string, mixed> $post @param array<string, mixed> $query */
    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly bool $secure,
        public readonly string $ip,
        private readonly array $post,
        private readonly array $query,
        private readonly bool $json,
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
            $_GET,
            str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json'),
        );
    }

    public function input(string $key): string
    {
        $value = $this->post[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    public function query(string $key): string
    {
        $value = $this->query[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    /** Türkçe yazılmış sayı: "2,10" veya "2.10". $money ise "1.500" bin beş yüzdür. */
    public function decimal(string $key, bool $money = false): ?float
    {
        $text = str_replace([' ', '₺'], '', trim($this->input($key) !== '' ? $this->input($key) : $this->query($key)));
        if (str_contains($text, ',') || ($money && preg_match('/^\d{1,3}(\.\d{3})+$/D', $text) === 1)) {
            $text = str_replace(['.', ','], ['', '.'], $text);
        }
        return preg_match('/^[+-]?\d{1,9}(\.\d+)?$/D', $text) === 1 ? (float) $text : null;
    }

    public function wantsJson(): bool
    {
        return $this->json;
    }
}
