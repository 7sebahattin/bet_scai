<?php
declare(strict_types=1);

namespace App\Odds;

/** Kaynağın sayfasını ortak biçime çeviren okuyucu. Yeni kaynak bu kalıba uyar; eşleştirme ve kayıt OddsImporter'dadır. */
interface OddsProvider
{
    /** data_sources ve bookmakers tablolarındaki kod */
    public static function code(): string;

    /**
     * @param int $now Şu an; sayfada yıl yazmıyorsa en yakın tarih seçilir, eski sayfa reddedilir
     * @return array<string, list<array{home: string, away: string, start: int, quotes: list<array{bookmaker: string, market: string, line: float, odds: array<string, float>}>}>> Lig kodumuz => maçlar
     * @throws \App\Football\FormatError Sayfa beklenen biçimde değilse
     */
    public static function events(string $content, int $now): array;
}
