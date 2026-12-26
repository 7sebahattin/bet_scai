# Mimari

## Temel kararlar

| Konu | Karar |
|---|---|
| Çatı | Yok. Küçük bir PHP çekirdeği (yönlendirici, PDO, oturum, şablon). Composer veya SSH gerekmez. |
| Web kökü | Yalnızca `public/`. Hosting izin vermezse kalan klasörler `.htaccess` ile kapatılır. |
| Gizli bilgiler | Web klasörünün dışındaki `bet-ayar.php` |
| Uzun işler | Tarayıcıdan başlatılan kısa adımlar. Cron gerekmez, süre sınırına takılmaz. |
| Zaman | Veritabanında UTC, arayüzde Europe/Istanbul |
| Tema | Koyu ve açık. 3B ikonlar ve yazı tipi yerelden sunulur. |
| Grafik ve arayüz | Chart.js ve Bootstrap 5, yerel dosya olarak |

## Akış

```
Verileri Güncelle > Sağlayıcı > önbellek ve kota kontrolü > ham yanıt kaydı > maçlar, istatistikler, oranlar
Analizi Başlat    > özellikler (yalnızca maçtan önce bilinenler) > modeller > olasılık, adil oran, EV > tahmin kaydı
Sonuçları Güncelle > maç sonucu > tahmin değerlendirmesi (Brier, Log Loss) ve ayrıca gerçek bahis sonucu
```

## Klasörler

| Klasör | İçerik |
|---|---|
| `app/Core` | Yönlendirici, veritabanı, ayar, şablon |
| `app/Controllers`, `app/Models` | Sayfalar ve tablo erişimi |
| `app/Services` | Güncelleme, analiz, kasa iş akışları |
| `app/Providers` | Her veri kaynağı için ayrı sınıf |
| `app/Prediction` | Poisson, Dixon-Coles, Elo, basketbol modelleri, birleştirme |
| `app/Analytics` | Marj, EV, Brier, Log Loss, kalibrasyon, geriye dönük test |
| `app/Security`, `app/Helpers` | Giriş, CSRF, yardımcılar |
| `database/migrations` | Sürümlü SQL dosyaları |
| `public`, `views`, `storage` | Web kökü, şablonlar, günlük / önbellek / yedek |
| `faz0` | Geçici kontrol aracı |

## Veri kaynakları

Resmi API sayfaları geliştirme ortamından açılamadı. Aşağıdakiler arama sonuçlarına ve genel bilgiye dayanır. **Hiçbiri kesinleşmiş sayılmaz**, ücretsiz anahtarlarla sınanacak.

| Kaynak | Beklenen ücretsiz kapsam | Risk |
|---|---|---|
| API-Football | Günde 100 istek | **Ücretsiz plan güncel sezonu kapsamayabilir.** Öyleyse günlük fikstür buradan alınamaz. |
| football-data.co.uk | 6 ligin tamamı için sonuç, maç istatistiği ve oran CSV dosyaları; yaklaşan maç dosyası | Kullanım koşulları okunmadı. Canlı API değil, güncelleme aralıklı. |
| football-data.org | 12 yarışma, dakikada 10 istek | Süper Lig ücretsiz listede görünmüyor |
| The Odds API | Ayda 500 kredi. Her pazar ve bölge ayrı kredi harcar. | Lig kodları ve Süper Lig kapsamı sınanmalı |
| balldontlie (NBA) | Takım, oyuncu, maç. Dakikada 5 istek. | Maç istatistikleri ücretli görünüyor, pace ve rating hesaplanamayabilir |
| API-Basketball | API-Football ile benzer | Aynı sezon kısıtı olabilir |
| stats.nba.com | Ayrıntılı istatistik | Resmi açık API değil. Hosting IP'lerini engellediği bildiriliyor, NBA.com kullanım şartlarına tabi. Plana alınmadı. |

Sonuçlar:

- **Futbol için ilk aday football-data.co.uk**, koşulları uygunsa. API-Football güncel sezonu veriyorsa fikstür ve kadro için eklenir.
- **Basketbolda ilk sürüm** skor, Elo ve dinlenme süresiyle çalışabilir. Pace ve rating, ücretsiz ve izinli bir istatistik kaynağı doğrulanırsa eklenir.
- **Manuel oran girişi temel özelliktir.** EV ancak gerçekten oynayabileceğiniz oranla hesaplanırsa anlamlıdır, API'deki şirketlerin oranları sizinkinden farklı olabilir.

Resmi belgeler: [API-Football](https://www.api-football.com/documentation-v3), [football-data.co.uk](https://www.football-data.co.uk/data.php), [The Odds API](https://the-odds-api.com/), [balldontlie](https://docs.balldontlie.io/), [football-data.org](https://docs.football-data.org/general/v4/policies.html), [nba_api](https://pypi.org/project/nba_api)

## Fazlar

1. Temel altyapı, giriş, dashboard, kurulum
2. Futbol veri motoru (önce kaynakların ücretsiz anahtarla sınanması)
3. Futbol tahmin motoru
4. Basketbol veri ve tahmin motoru
5. Oran ve kasa
6. Performans, geriye dönük test, model sürümleri
7. Güvenlik testleri, yedekleme, canlıya alma

Tahminler Faz 3'ten itibaren kaydedildiği için `predictions`, `model_versions` ve ilgili tablolar Faz 1'de oluşturulur.
