# Futbol verileri

Ligler: Premier League, La Liga, Bundesliga, Serie A, Ligue 1. Bu sezon ve önceki üç sezon tutulur.

| Kaynak | Alınan | Sıklık |
|---|---|---|
| openfootball (CC0) | Geçmiş sezonların sonuçları, bu sezonun programı | Biten sezon bir kez, süren sezon günde en çok 1 |
| TheSportsDB (açık anahtar: 123) | Bu sezonun sonuçları, yakın maçların kesin saatleri, geçmişin eksik sonuçları | Yakın haftalar en çok 3 saatte, uzak haftalar 14 günde bir, istekler arası 3 saniye |

- İndirme kendiliğinden yapılır: hosting zamanlayıcısı (`app/otomatik.php`, 15 dakikada bir) ve açık sayfalar sıradaki dosyayı ister. Aynı anda yalnızca biri çalışır; yarıda kesilirse kaldığı yerden sürer.
- "Yakın hafta": tarihi 10 gün içinde veya geçmişte olup sonucu gelmemiş maçı bulunan hafta. Uzak haftalar, öne alınan maçlar kaçmasın diye yenilenir.
- İstek sınırı dolarsa (429) ekran 65 saniye bekleyip kendiliğinden sürer. Sonraki 10 dakika istekler arası 6 saniyeye çıkar. Arada hiç veri alınamadan dört kez dolarsa durur.
- Kaynak 401 veya 403 yanıtı verirse ya da üç kez üst üste yanıt vermezse 10 dakika denenmez. Engel aşılmaya çalışılmaz.
- Biten maçın sonucunu başka kaynak değiştiremez. Yaklaşık program tarihi "Tarih kesin değil" diye gösterilir.
- Saatler veritabanında UTC, ekranda İstanbul saatidir.
- Kod: `app/Football/`. Takım adı eşlemesi: `app/Data/football_teams.php`. Eşleşmeyen ad, Veri Kaynakları ekranında elle seçilir.

## Kullanılmayanlar

- **football-data.co.uk:** Spor Toto Teşkilat Başkanlığı'nın 24.05.2021 tarihli, 40 sayılı kararıyla Türkiye'den erişime kapalı. Kullanılmaz, engel dolanılmaz. Bu yüzden geçmiş oran, şut, korner ve xG verisi yoktur.
- **Süper Lig:** kapsam dışı.

## Doğrulama (27.12.2026)

Dört sezonun ortak 5.998 maçında skorlar ikinci bir kaynakla karşılaştırıldı, fark çıkmadı. Bir La Liga maçının tarihi farklı (0-5; 10.10.2026 yerine 09.12.2026), Ligue 1 2025/26'da bir maçın sonucu kaynakta yok.
