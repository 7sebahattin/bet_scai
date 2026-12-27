# Basketbol (NBA)

## Veri

- Kaynak: balldontlie ücretsiz planı (maçlar ve skorlar, dakikada 5 istek). Kart gerekmez, anahtar gerekir.
- Anahtar Veri Kaynakları sayfasından girilir. Önce tek istekle denenir, sonra web klasörünün dışındaki `bet-anahtarlar.php` dosyasına (0600) yazılır. Veritabanına ve günlüğe yazılmaz.
- Maçlar 10 günlük parçalarla iner. İlk indirme dört sezon için yaklaşık 105 istek, 25 dakika sürer. Son 4 ve gelecek 7 gün 3 saatte bir, uzak günler 14 günde bir yenilenir.
- Maç günü ABD (doğu) takvimidir; ekranda saat Türkiye saatidir. Skor uzatma dahildir.
- Ücretsiz planda takım istatistiği yoktur. Bu yüzden hücum/savunma puanı 100 pozisyon değil maç başınadır, tempo ayrı ölçülmez. Tempolu takım, attığı ve yediği sayının birlikte yüksek olmasından anlaşılır.
- EuroLeague: ücretsiz ve izinli bir kaynak doğrulanmadığı için kapalı.

## Model 1.0 (`app/Prediction/NbaModel.php`)

1. **Hücum/savunma puanı.** Her maçtan sonra beklenen ve atılan sayı arasındaki farkın %5'i kadar güncellenir; yeni sezonda %60'ı kalır.
2. **Elo.** K 25, ev sahibi 50 puan, fark çarpanlı; yeni sezonda %75'i kalır. 26 Elo = 1 sayı.
3. **Yorgunluk.** Bir gece önce de oynayan ev sahibi 2,2, deplasman 2,6 sayı kaybeder.
4. **Beklenen fark** = iki yöntemin ortalaması. **Beklenen toplam** hücum/savunma puanından, lig ortalamasına biraz yaklaştırılarak.
5. **Olasılık.** Normal dağılım: fark için standart sapma 14,4, toplam için 18,7. Tam sayı çizgide iade olasılığı ayrıca hesaplanır.

Kaydedilen seçenekler: maçı kazanan (0 handikap), beklenen farkın ve toplamın çevresinde üçer çizgi. Diğer çizgiler maç sayfasında hesaplanır.

## Sınav

Sabitler 2024/25 ve 2025/26 ile seçildi. 2026/27'nin 466 maçı (20.10 - 26.12.2026) yalnızca sınav için kullanıldı.

| | Model | Karşılaştırma |
|---|---|---|
| Kazanan, Log Loss | 0,634 | 0,698 (hep ev sahibi oranı) |
| Fark, tipik hata | 14,7 sayı | 15,6 (hep ortalama fark) |
| Toplam, tipik hata | 18,3 sayı | 18,9 (lig ortalaması) |
| Lig ortalaması çizgisinde Alt/Üst, Log Loss | 0,682 | 0,693 (yazı tura) |

- Toplam sayı tahmini zayıf. 466 maç, küçük farkları ayırt etmeye yetmez.
- Elimizde NBA oranı olmadığı için piyasayla karşılaştırma yapılamadı. Futbolda piyasa modelden iyiydi; burada da öyle beklenmeli.
- Sakatlık, kadro ve oyuncu dinlendirme modele girmez.
- Sınav, uygulamada kullanılmayan ayrı bir skor arşiviyle yapıldı; arşiv depoya konmadı.
