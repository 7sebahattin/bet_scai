# Futbol verileri

| Kaynak | Alınan | Sıklık |
|---|---|---|
| football-data.co.uk | Sonuçlar, istatistikler, Bet365 ve piyasa ortalaması oranları (son 4 sezon), yaklaşan maçlar | Dosya başına günde en çok 1 |
| openfootball (CC0) | Sezon programı, yaklaşık tarihlerle | Dosya başına günde en çok 1 |

- İndirme yalnızca Veri Kaynakları ekranındaki düğmeyle başlar. Biten sezonlar bir kez indirilir.
- Kaynak 401, 403 veya 429 yanıtı verirse ya da art arda iki kez yanıt vermezse o kaynağın kalan dosyaları denenmez. Engel aşılmaya çalışılmaz; CSV dosyaları topluca elle yüklenebilir.
- football-data.co.uk verisi kişisel kullanım içindir. İndirilen dosyalar depoya eklenmez.
- Skorlar yalnızca football-data.co.uk'den alınır. Programdaki tarih, kesin tarih gelene kadar "Tarih kesin değil" diye gösterilir.
- football-data saatleri İngiltere saatidir, veritabanına UTC yazılır.
- Kaynak, ilk oranların tam saatini vermez. Bu oranlar maçtan önceki son cuma veya salı 15.00 (İngiltere) sayılır ve `captured_estimated = 1` olur. Kapanış oranı `is_closing = 1` ile ayrılır.
- xG yalnızca 2026/27 sezonunda vardır.
- Kod: `app/Football/`. Takım adı eşlemesi: `app/Data/football_teams.php`. Yeni çıkan takımın adı eşleşmezse Veri Kaynakları ekranında elle seçilir.
