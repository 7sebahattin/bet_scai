# bet.scai.tr

Tek kullanıcılı futbol ve basketbol analiz paneli. PHP 8.5, MySQL / MariaDB, ücretsiz veri kaynakları.

Durum: **Faz 7** tamam: planlanan bütün aşamalar bitti, site canlı kullanımda.

- [Futbol verileri](docs/FUTBOL_VERILERI.md)
- [Futbol tahmin modeli](docs/FUTBOL_MODELI.md)
- [Basketbol verileri ve modeli](docs/BASKETBOL.md)
- [Oranlar, değer ve kasa](docs/ORAN_VE_KASA.md)
- [Performans ve öğrenme](docs/PERFORMANS_VE_OGRENME.md)
- [Sanal Kelly kasası](docs/SANAL_KASA.md)
- [Skor tahmini](docs/SKOR_TAHMINI.md)
- [Oran Laboratuvarı](docs/ORAN_LABORATUVARI.md)
- [Güvenlik ve yedek](docs/GUVENLIK_VE_YEDEK.md)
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

Yayında yalnızca değişen dosyalar yüklenir, depodan silinenler sunucudan da silinir (`.github/dagit.sh`). Sunucudaki kod elle değiştirildiyse Actions > Run workflow ekranında "Değişmeyen dosyaları da yeniden yükle" seçilir. Hata günlüğü sunucuda `bet_app/storage/logs/app.log` dosyasındadır.

**Yedek:** kod GitHub'dadır, veritabanı her gün kendiliğinden yedeklenir. Geri yükleme ve güvenlik: [Güvenlik ve yedek](docs/GUVENLIK_VE_YEDEK.md).

## Testler

`tests/` altındakiler bir MariaDB **test** sunucusu ister (`BET_DB_SUNUCU`, `TEST_DB_SIFRE`) ve oradaki tabloları siler. Sıra: `kurulum_testi.sh`, `goc_testi.php`, `guvenlik_testi.php`, `futbol_testi.php`, `tahmin_testi.php`, `basketbol_testi.php`, `oran_kasa_testi.php`, `performans_testi.php`, `yedek_testi.php`, `sanal_kasa_testi.php`, `skor_testi.php`, `iddaa_testi.php`, `uygulama_testi.sh`. `dagitim_testi.sh` veritabanı istemez, `lftp` ister.

3B ikonlar: Microsoft Fluent Emoji (MIT). Yazı tipi: Archivo (SIL OFL). Arayüz: Bootstrap 5 (MIT). Lisans metinleri dosyaların yanındadır.
