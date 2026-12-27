<?php
declare(strict_types=1);

namespace App\Analytics;

/** Bir modelin denenecek ayarları ve sınavı. Maçlar her zaman eskiden yeniye sıralı ve tek liga aittir. */
interface SearchSpace
{
    /** @return list<array{string, float, bool}> Ayar, değişim, çarpan mı (değilse eklenir). Aynı ayarın iki yönü art arda gelir. */
    public function trials(): array;

    /** @param array<string, float> $params @return array<string, float>|null Yeni ayarlar; geçersizse null */
    public function change(array $params, string $key, float $amount, bool $factor): ?array;

    /** Seçim dönemindeki hata; düşük olan iyidir. @param list<array<string, int>> $matches @param array<string, float> $params @return array{sum: float, count: int} */
    public function score(array $matches, array $params, int $from, int $to): array;

    /** Arama bitince seçim döneminden hesaplanan ayarlar. @param list<array<string, int>> $matches @param array<string, float> $params @return array<string, float> */
    public function finish(array $matches, array $params, int $from, int $to): array;

    /**
     * Eski ve yeni ayarların aynı maçlardaki sınavı.
     *
     * @param list<array<string, int>> $matches
     * @param array<string, float> $old
     * @param array<string, float> $new
     * @return list<array<string, array{old: list<float>, new: list<float>, plain: list<float>, actual: int, errors?: array{float, float, float}}>> Maç => market kodu => olasılıklar (eski, yeni, geçmiş ortalama), gerçekleşen, kare hatalar
     */
    public function compare(array $matches, array $old, array $new, int $from, int $to): array;
}
