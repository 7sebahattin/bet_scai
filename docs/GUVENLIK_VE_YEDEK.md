# Güvenlik ve yedek

## Yedek

- Veritabanı günde bir kez kendiliğinden yedeklenir: zamanlayıcı kuruluysa her gün, değilse site açıldığında. Güncellemelerden (göç) önce ayrıca yedek alınır; alınamazsa güncelleme başlamaz.
- En yeni 10 yedek `bet_app/storage/backups` içinde durur, web'den erişilemez.
- Hosting hesabı kaybolursa bu dosyalar da kaybolur. Ayda bir **Ayarlar > Yedekler > İndir** ile bir kopyasını bilgisayara alın. Dosyada şifre özeti ve bahis kayıtları vardır, paylaşmayın.
- `bet-ayar.php` (veritabanı şifresi) ve `bet-anahtarlar.php` (API anahtarları) yedeğe girmez. Kaybolursa kurulum ekranı ve Veri Kaynakları sayfasından yeniden girilir.
- Giriş denemeleri ve API istek kayıtlarının yalnızca tablo yapısı yedeklenir.

### Geri yükleme

1. Ayarlar'dan güncel bir yedek indirin; geri dönmek gerekebilir.
2. Hosting panelinde **phpMyAdmin**'i açıp soldan `derspros_bets` veritabanını seçin.
3. **Yapı** sekmesinde bütün tabloları işaretleyip **Kaldır** (Drop) deyin. Atlanırsa yedekten sonra eklenmiş tablolar kalır ve sonraki güncelleme durur.
4. **İçe Aktar** sekmesinde `bet-….sql.gz` dosyasını olduğu gibi seçip başlatın.
5. Siteyi açın. "Veritabanı güncellemesi" ekranı çıkarsa düğmeye basın.

`tests/yedek_testi.php` bu döngüyü her yayından önce dener: yedek, silme, ayrı istemciyle geri yükleme, her tablonun satır satır karşılaştırması.

## Koruma

| Konu | Uygulama |
|---|---|
| Şifre | Argon2id (yoksa bcrypt), en az 12 karakter, varsayılan hesap yok, kayıt sayfası yok |
| Giriş denemesi | Aynı bağlantıdan 15 dakikada 5 hatalı deneme; yanıt süresi kullanıcı adını ele vermez |
| Oturum | HTTPS'e özel `__Host-` çerezi, HttpOnly, SameSite=Lax; 15 dakikada bir yeni kimlik; 2 saat hareketsizlikte veya 12 saatte kapanır; şifre değişince diğer cihazlar düşer |
| Formlar | Her POST isteğinde CSRF jetonu |
| Veritabanı | Kullanıcı girdisi yalnızca hazır sorgu (prepared statement) parametresi olarak gider |
| Sayfalar | Çıktı kaçışlanır; içerik güvenlik politikası (CSP) dış kaynak ve satır içi betik çalıştırmaz |
| Gizli dosyalar | `bet-ayar.php`, `bet-anahtarlar.php`, `bet_app/` web klasörünün dışında |
| Günlük | Şifreler, erişim anahtarı ve API anahtarları yazılmadan önce silinir |
| Kurulum | Ayar dosyası veya hesap varken kurulum ekranları açılmaz |

`tests/uygulama_testi.sh`, `App.php` içindeki bütün adresleri kendiliğinden bulur ve dener: girişsiz erişim, jetonsuz istek, SQL ve betik enjeksiyonu, bozuk karakter, dizi girdisi. `tests/guvenlik_testi.php` giriş sınırı, oturum ve günlüğü dener.

Bilinen sınır: iki adımlı giriş yok. Şifre yalnızca bu siteye ait olmalı.

## Aksama olunca

- **Ayarlar > Site durumu** son yedeği, zamanlayıcıyı, son veriyi, hataları ve hatalı girişleri gösterir. Hata kayıtlarında gizli bilgi yoktur, sohbete yapıştırılabilir.
- Şifre unutulursa giriş sayfasındaki **Şifremi unuttum** bağlantısı, ilk kurulumdaki erişim anahtarıyla yeni şifre belirletir. Anahtar `bet-ayar.php` dosyasında durur; denemeleri girişle aynı sınıra tabidir.
- Yayın başarısız olursa ikinci deneme başka bir makineden kendiliğinden yapılır. O da olmazsa GitHub > Actions > Re-run failed jobs.
- Hatalı bir sürüm geri alınacaksa GitHub'da ilgili değişiklik "Revert" edilir; site kendiliğinden eski koda döner.
