# Faz 0: Hosting kontrolü

Menü adları hosting paneline göre değişebilir.

## 1. PHP sürümü

Hosting panelinde PHP sürümü bölümünü ("MultiPHP Manager", "Select PHP Version" gibi) açın ve `bet.scai.tr` için **PHP 8.5** seçin. 26.12.2026'daki kontrolde alan adı **PHP 7.2.34** ile çalışıyordu, bu yüzden bu adım zorunlu.

| Eklenti | Durum | Neden |
|---|---|---|
| pdo, pdo_mysql | Zorunlu | Veritabanı |
| curl, json, openssl | Zorunlu | API bağlantıları |
| mbstring | Zorunlu | Türkçe karakterler |
| ctype, filter, hash, session | Zorunlu | Doğrulama ve giriş |
| intl, fileinfo, zip, OPcache | Önerilir | Tarih biçimi, dosya denetimi, yedek, hız |

## 2. Veritabanı bilgileri

1. Panelde MySQL veritabanları bölümünü açın.
2. `derspros_bets` veritabanının ve `derspros_sebahattin` kullanıcısının göründüğünü kontrol edin.
3. Kullanıcıyı veritabanına ekleyip **tüm yetkileri** verin.
4. MySQL sunucu adını not edin. Panelde yazmıyorsa hosting desteğine "PHP'den bağlanırken MySQL host adı nedir?" diye sorun.

## 3. Klasörü yükleyin

1. Panelde dosya yöneticisini açın, gizli dosyaları gösterme ayarını etkinleştirin. `.htaccess` dosyaları ancak böyle görünür.
2. `bet.scai.tr` alan adının web klasörünü bulun. Panelde alan adları bölümünde "Document Root" olarak yazar.
3. `bet-kontrol` klasörünü bu web klasörünün içine yükleyin.

## 4. Ayar dosyasını hazırlayın

1. `bet-ayar.ornek.php` dosyasını web klasörünün **dışına**, ana dizine yükleyin. Hesabınızda `public_html` varsa dosya onun içinde değil, yanında durmalı.
2. Adını `bet-ayar.php` yapın.
3. Dosya yöneticisindeki düzenleyiciyle açıp `BURAYI_DOLDURUN` yazan üç yeri doldurun: erişim anahtarı (en az 16 karakter, sizin belirleyeceğiniz), MySQL sunucusu, veritabanı şifresi.
4. Dosya izni ayarı varsa `600` yapın. Kontrol sayfası dosyayı okuyamazsa `640` deneyin.

Örnek yerleşim (alt alan adının klasörü sizde farklı olabilir):

```
ana dizin/
├── bet-ayar.php          şifre burada, web'den erişilemez
├── public_html/
└── bet.scai.tr/          alan adının web klasörü
    └── bet-kontrol/
```

## 5. Testleri çalıştırın

1. `https://bet.scai.tr/bet-kontrol/` adresini açıp erişim anahtarınızla giriş yapın.
2. **Bağlantıları test et** düğmesine basın.
3. **Raporu kopyala** ile raporu alın.
4. Üst menüden **Veritabanı** sayfasına geçin, **Veritabanını test et** düğmesine basın ve o raporu da kopyalayın.
5. İki raporu sohbete yapıştırın. Raporlarda şifre, kullanıcı adı, sunucu adresi veya dosya yolu yoktur.

"Hata" görünen satırlar Faz 1'den önce çözülmeli. "Uyarı" satırları kurulumu durdurmaz.

## 6. Temizlik

Raporları gönderdikten sonra `bet-kontrol` klasörünü silin. `bet-ayar.php` kalsın, uygulama da onu kullanacak.

## Sorun giderme

| Gördüğünüz | Yapılacak |
|---|---|
| "bet-ayar.php bulunamadı" | Dosya adını ve konumunu kontrol edin. Doğruysa hosting desteğine `open_basedir` kısıtını sorun. |
| Hata kodu 1045 | Şifre veya kullanıcı adı yanlış |
| Hata kodu 1044 | Kullanıcı veritabanına eklenmemiş |
| Hata kodu 2002 | MySQL sunucu adı yanlış |
| Sayfa 500 hatası veriyor | Hosting `.htaccess` kurallarını reddediyor olabilir. Paneldeki hata günlüğünün son satırını iletin. |
