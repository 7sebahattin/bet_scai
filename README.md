# bet.scai.tr

Tek kullanıcılı futbol ve basketbol analiz paneli. PHP 8.5, MySQL / MariaDB, ücretsiz veri kaynakları.

Durum: **Faz 3** tamam (futbol tahminleri: Poisson, Dixon-Coles, Elo, birleşik model, tahmin geçmişi). Sırada Faz 4: basketbol.

- [Futbol verileri](docs/FUTBOL_VERILERI.md)
- [Futbol tahmin modeli](docs/FUTBOL_MODELI.md)
- [Yayınlama ve ilk kurulum](docs/FAZ0_KURULUM.md)
- [Mimari ve veri kaynakları](docs/MIMARI.md)
- [veritabanı şeması](docs/VERITABANI_SEMASI.md)

## Sunucudaki yerleşim

```
ana dizin/
├── bet-ayar.php     gizli ayarlar, yalnızca sunucuda
├── bet_app/         app, views, database, storage (web'den erişilemez)
└── bet.scai.tr/     public klasörü
```

Varsayılan dala giden her değişiklik testlerden sonra otomatik yayınlanır. Yeni göç dosyası varsa ilk girişte "Veritabanı güncellemesi" ekranı çıkar. Yayınlanmış bir göç dosyası değiştirilmez, yenisi eklenir.

**Yedek:** kod GitHub'dadır. Veritabanı ve `bet-ayar.php` için hosting panelindeki Yedekleme Yöneticisi kullanılır.

## Testler

`tests/` altındakiler bir MariaDB **test** sunucusu ister (`BET_DB_SUNUCU`, `TEST_DB_SIFRE`) ve oradaki tabloları siler. Sıra: `kurulum_testi.sh`, `goc_testi.php`, `futbol_testi.php`, `tahmin_testi.php`, `uygulama_testi.sh`.

3B ikonlar: Microsoft Fluent Emoji (MIT). Yazı tipi: Archivo (SIL OFL). Arayüz: Bootstrap 5 (MIT). Lisans metinleri dosyaların yanındadır.
