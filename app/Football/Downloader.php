<?php
declare(strict_types=1);

namespace App\Football;

/** Tek bir dosyayı HTTPS ile indirir. Engel aşmaya çalışmaz, tekrar denemez. */
class Downloader
{
    private const MAX_BYTES = 6_000_000;
    private const ASK_BYTES = 200_000;

    /** @var array<string, string> Son yanıtın başlıkları, küçük harfle */
    public array $responseHeaders = [];

    /**
     * @param list<string> $headers
     * @param (callable(string): bool)|null $enough Aranan parça geldiyse indirmeyi yarıda bitirir; her 200 KB'de bir sorulur
     */
    public function get(#[\SensitiveParameter] string $url, #[\SensitiveParameter] array $headers = [], ?callable $enough = null): string
    {
        $body = '';
        $asked = 0;
        $stopped = false;
        $this->responseHeaders = [];
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 18,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'PHP-cURL',
            CURLOPT_HEADERFUNCTION => function ($handle, string $line): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $this->responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$asked, &$stopped, $enough): int {
                $body .= $chunk;
                if ($enough !== null && strlen($body) - $asked > self::ASK_BYTES) {
                    $asked = strlen($body);
                    $stopped = $enough($body);
                    if ($stopped) {
                        return 0;
                    }
                }
                return strlen($body) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $error = curl_errno($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($ok === false && !($stopped && $status === 200)) {
            $ip = (string) curl_getinfo($curl, CURLINFO_PRIMARY_IP);
            $reason = match ($error) {
                CURLE_COULDNT_RESOLVE_HOST => 'Sunucu, kaynağın adresini bulamadı',
                CURLE_COULDNT_CONNECT => 'Kaynağa bağlanılamadı',
                CURLE_OPERATION_TIMEDOUT => 'Kaynak zamanında yanıt vermedi',
                CURLE_SSL_CONNECT_ERROR, CURLE_RECV_ERROR, CURLE_GOT_NOTHING => 'Bağlantı yarıda kesildi',
                CURLE_SSL_CACERT => 'Kaynağın güvenlik sertifikası doğrulanamadı',
                default => 'Dosya indirilemedi',
            };
            throw new DownloadError($reason . ' (cURL ' . $error . ($ip !== '' ? ', ' . $ip : '') . ').', 'CURL_' . $error, $status);
        }
        if ($status === 404) {
            throw new DownloadError('Dosya kaynakta henüz yok.', 'HTTP_404', 404);
        }
        if ($status === 429) {
            throw new DownloadError('Kaynağın dakikalık istek sınırı doldu. 10 dakika sonra tekrar deneyin.', 'HTTP_429', 429);
        }
        if ($status === 401) {
            throw new DownloadError('Kaynak, API anahtarını kabul etmedi.', 'HTTP_401', 401);
        }
        if ($status !== 200) {
            throw new DownloadError("Kaynak isteği kabul etmedi (HTTP $status).", 'HTTP_' . $status, $status);
        }
        // Robot koruması, sayfa yerine kısa bir doğrulama sayfası gösterir. Aşılmaz, ret sayılır.
        if (strlen($body) < 10_000 && str_contains($body, '_Incapsula_Resource')) {
            throw new DownloadError('Site, robot koruması gösterdi; sayfa okunamadı.', 'ROBOT', 403);
        }
        return $body;
    }
}
