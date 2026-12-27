# Faz 0: Siteyi GitHub üzerinden yayınlama

Dosyalar elle yüklenmez. Varsayılan dala giden her değişiklikte `.github/workflows/deploy.yml` testleri çalıştırır ve `public/` klasörünü FTPS ile sunucudaki `bet.scai.tr` klasörüne aktarır (`servis.scai.tr` ile aynı düzen).

## 1. FTP bilgileri (bir kez)

GitHub'da `bet_scai` deposunda **Settings > Secrets and variables > Actions > New repository secret**:

| Ad | Değer |
|---|---|
| `FTP_USER` | `servis` deposundakiyle aynı FTP kullanıcı adı |
| `FTP_PASS` | Aynı FTP şifresi |

Sonra **Actions** sekmesinde son çalışmayı açıp **Re-run jobs > Re-run all jobs** deyin.

## 2. İlk kurulum (bir kez)

1. Panelde **Veritabanları** bölümünde `derspros_bets` veritabanına `derspros_sebahattin` kullanıcısının tüm yetkilerle ekli olduğunu kontrol edin.
2. `https://bet.scai.tr` adresini açın. En az 16 karakterlik bir erişim anahtarı belirleyin ve veritabanı şifresini yazın.

Şifre, web'den erişilemeyen ana dizindeki `bet-ayar.php` dosyasına yazılır. GitHub'a veya günlüklere gitmez. Kurulum ekranı bundan sonra açılmaz. Sıfırlamak için bu dosyayı silmek gerekir.

## 3. Testler

**Veritabanını test et** ve **Bağlantıları test et** düğmelerine basın, **Raporu kopyala** ile iki raporu sohbete yapıştırın. Raporlarda gizli bilgi yoktur.

## PHP eklentileri

Zorunlu: pdo, pdo_mysql, curl, json, openssl, mbstring, ctype, filter, hash, session. Önerilen: intl, fileinfo, zip, OPcache.
