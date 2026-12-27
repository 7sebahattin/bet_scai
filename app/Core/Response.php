<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** @param array<string, string> $headers */
    private function __construct(private readonly string $body, private readonly int $status, private readonly array $headers, private readonly ?string $file = null)
    {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data): self
    {
        return new self(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /** Dosyayı indirtir. $path güvenilir olmalı, kullanıcı girdisinden oluşmamalı. */
    public static function download(string $path): self
    {
        return new self('', 200, ['Content-Type' => 'application/gzip', 'Content-Length' => (string) filesize($path), 'Content-Disposition' => 'attachment; filename="' . basename($path) . '"'], $path);
    }

    public static function redirect(string $path): self
    {
        return new self('', 303, ['Location' => $path]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header_remove('X-Powered-By');
        $common = [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'same-origin',
            'Strict-Transport-Security' => 'max-age=15552000',
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
        ];
        foreach ($this->headers + $common as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->file !== null) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            readfile($this->file);
            return;
        }
        echo $this->body;
    }
}
