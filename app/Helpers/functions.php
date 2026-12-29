<?php
declare(strict_types=1);

/** HTML çıktısı için kaçış. */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Sürüm eklenmiş statik dosya adresi; dosya değişince tarayıcı yenisini alır. */
function asset(string $path): string
{
    $file = App\Core\App::publicPath() . '/assets/' . $path;
    return '/assets/' . $path . '?v=' . (is_file($file) ? filemtime($file) : 0);
}

function icon(string $name, int $size = 32): string
{
    return '<img src="' . e(asset('images/icons/' . $name . '.webp')) . '" alt="" width="' . $size . '" height="' . $size . '">';
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(App\Security\Csrf::token()) . '">';
}

/** UTC veritabanı zamanını İstanbul saatiyle gösterir. */
function local_time(?string $utc, string $format = 'd.m.Y H:i'): string
{
    if ($utc === null) {
        return '-';
    }
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Europe/Istanbul'))->format($format);
}

/** "2026-12-27" => "27 Aralık 2026 Pazar" */
function long_date(string $date): string
{
    $months = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    $days = [1 => 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];
    $d = new DateTimeImmutable($date);
    return $d->format('j ') . $months[(int) $d->format('n')] . $d->format(' Y ') . $days[(int) $d->format('N')];
}

function number(string|float|null $value, int $decimals = 2): string
{
    return $value === null ? '-' : number_format((float) $value, $decimals, ',', '.');
}

function money(string|float $amount, string $currency = 'TRY'): string
{
    return number_format((float) $amount, 2, ',', '.') . ' ' . ($currency === 'TRY' ? '₺' : $currency);
}

/** Bahis tutarı: kuruş yoksa yazılmaz (200 ₺). Kuruşlu eski bahisler olduğu gibi görünür. */
function stake_text(string|float $amount): string
{
    return str_replace(',00 ', ' ', money($amount));
}

function utc_now(): string
{
    return gmdate('Y-m-d H:i:s');
}
