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

    public function wantsJson(): bool
    {
        return $this->json;
    }

    /** Yüklenen dosyanın içeriği; dosya gelmediyse veya sınırı aşıyorsa null. */
    public function upload(string $key, int $maxBytes): ?string
    {
        $file = $_FILES[$key] ?? null;
        if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
            || !is_uploaded_file($file['tmp_name']) || filesize($file['tmp_name']) > $maxBytes) {
            return null;
        }
        $content = file_get_contents($file['tmp_name']);
        return $content === false ? null : $content;
    }
}
