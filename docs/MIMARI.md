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
| `public/bet-kontrol` | Kurulum ekranı ve hosting kontrolü |

## Veri kaynakları

Kontrol tarihi: 26.12.2026.

| Kaynak | Ücretsiz kapsam | Doğrulama | Risk |
|---|---|---|---|
| football-data.co.uk | 6 ligin 2026/27 sonuçları, şut verisi, MS ve 2.5 Alt/Üst oranları, kapanış oranları. Ayrıca yaklaşan maç dosyası. | Dosyalar incelendi, sütunlar 6 ligde de dolu | Aşağıdaki kullanım koşulu. Yaklaşan maç oranları yalnızca salı ve cuma toplanıyor. |
| The Odds API | Ayda 500 kredi. Kredi = pazar sayısı × bölge sayısı. Süper Lig, NBA ve EuroLeague listede. | Resmi sayfa okundu | 6 lig ve NBA her gün çekilirse kota yetmeyebilir |
| balldontlie (NBA) | Takım, oyuncu, maç. Dakikada 5 istek. | Resmi sayfa okundu | Maç istatistikleri, sakatlık ve oranlar ücretli |
| API-Football | Günde 100 istek | Resmi sayfa açılmadı (403), bilgi üçüncü taraf | **Ücretsiz plan güncel sezonu kapsamayabilir** |
| API-Basketball | Bilinmiyor | Doğrulanmadı | Aynı sezon kısıtı olabilir |
| football-data.org | 12 yarışma, dakikada 10 istek | Resmi sayfa okunmadı | Süper Lig ücretsiz listede görünmüyor |
| stats.nba.com | Ayrıntılı istatistik | Doğrulanmadı | Resmi açık API değil, NBA.com şartlarına tabi, hosting IP'lerini engellediği bildiriliyor. Plana alınmadı. |

**football-data.co.uk kullanım koşulu.** Site verinin ücretsiz olduğunu, ancak yalnızca özel kişiler için sunulduğunu yazıyor: "intended for private individuals only, NOT commerical or data training products using automated bots/scrapers/AI". Kişisel ve ticari olmayan kullanım buna uyuyor görünüyor. Otomatik indirme ve model eğitimi kısmı ise yoruma açık. Karar:

- Dosyalar yalnızca düğmeyle, dosya başına günde en fazla bir kez alınır. CSV dosyasını elle yükleme seçeneği de olur.
- Veri yayımlanmaz, depoya eklenmez.
- Faz 2'den önce site sahibine kısa bir e-posta ile bu kullanımın uygun olup olmadığının sorulması önerilir.

Sonuçlar:

- **Futbol için ilk aday football-data.co.uk.** API-Football güncel sezonu veriyorsa günlük fikstür ve kadro için eklenir.
- **Yaklaşan maç dosyasında 26.12.2026'da altı ligden yalnızca Premier League vardı.** Diğerlerinin maç haftalarında yer alıp almadığı Faz 2'de izlenecek.
- **Basketbolda ilk sürüm** skor, Elo ve dinlenme süresiyle çalışabilir. Pace ve rating, ücretsiz ve izinli bir istatistik kaynağı doğrulanırsa eklenir.
- **Manuel oran girişi temel özelliktir.** EV ancak gerçekten oynayabileceğiniz oranla hesaplanırsa anlamlıdır.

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
