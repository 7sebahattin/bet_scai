# Futbol verileri

Ligler: Premier League, La Liga, Bundesliga, Serie A, Ligue 1. Bu sezon ve önceki üç sezon tutulur.

| Kaynak | Alınan | Sıklık |
|---|---|---|
| openfootball (CC0) | Geçmiş sezonların sonuçları, bu sezonun programı | Biten sezon bir kez, süren sezon günde en çok 1 |
| TheSportsDB (açık anahtar: 123) | Bu sezonun sonuçları, yakın maçların kesin saatleri, geçmişin eksik sonuçları | Yakın haftalar en çok 3 saatte, uzak haftalar 14 günde bir, istekler arası 2 saniye |

- İndirme yalnızca Veri Kaynakları ekranındaki düğmeyle başlar. Tarayıcı, iş bitene kadar sıradaki dosyayı ister; yarıda kesilirse kaldığı yerden sürer.
- "Yakın hafta": tarihi 10 gün içinde veya geçmişte olup sonucu gelmemiş maçı bulunan hafta. Uzak haftalar, öne alınan maçlar kaçmasın diye yenilenir.
- Kaynak 401, 403 veya 429 yanıtı verirse ya da üç kez üst üste yanıt vermezse 10 dakika denenmez. Engel aşılmaya çalışılmaz.
- Biten maçın sonucunu başka kaynak değiştiremez. Yaklaşık program tarihi "Tarih kesin değil" diye gösterilir.
- Saatler veritabanında UTC, ekranda İstanbul saatidir.
- Kod: `app/Football/`. Takım adı eşlemesi: `app/Data/football_teams.php`. Eşleşmeyen ad, Veri Kaynakları ekranında elle seçilir.

## Kullanılmayanlar

- **football-data.co.uk:** Spor Toto Teşkilat Başkanlığı'nın 24.05.2021 tarihli, 40 sayılı kararıyla Türkiye'den erişime kapalı. Kullanılmaz, engel dolanılmaz. Bu yüzden geçmiş oran, şut, korner ve xG verisi yoktur.
- **Süper Lig:** kapsam dışı.

## Doğrulama (27.12.2026)

2026/27'nin 720 oynanmış maçında TheSportsDB skorları ikinci bir kaynakla karşılaştırıldı, fark çıkmadı. openfootball'un önceki üç sezonunda 5.256 maçın 11'inin sonucu eksikti, yanlış sonuç bulunmadı.
