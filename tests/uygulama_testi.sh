#!/usr/bin/env bash
# Hesap kurulumu, giriş, sayfalar, CSRF, şifre değişimi ve deneme sınırını uçtan uca dener.
# Sunucudaki yerleşimi kullanır (bet_app, web klasörünün yanında). Boş test veritabanı ister.
set -euo pipefail
kok="$(cd "$(dirname "$0")/.." && pwd)"
g="$(mktemp -d)"
mkdir "$g/bet_app"
cp -r "$kok/public" "$g/web"
cp -r "$kok/app" "$kok/views" "$kok/database" "$g/bet_app/"
export ANAHTAR='deneme-anahtari-1234'
php -r 'echo "<?php return ", var_export(["erisim_anahtari" => getenv("ANAHTAR"), "veritabani" => ["sunucu" => getenv("BET_DB_SUNUCU"), "ad" => "derspros_bets", "kullanici" => "derspros_sebahattin", "sifre" => getenv("TEST_DB_SIFRE")]], true), ";";' >"$g/bet-ayar.php"
php -d opcache.enable=0 -S 127.0.0.1:8098 -t "$g/web" "$g/web/index.php" >"$g/php.log" 2>&1 &
pid=$!
trap 'kill $pid 2>/dev/null || true; rm -rf "${g:?}"' EXIT
sleep 1
a=http://127.0.0.1:8098
c="$g/c1"

hata() { echo "BAŞARISIZ: $1" >&2; cat "$g/yanit" "$g/php.log" "$g"/bet_app/storage/logs/* 2>/dev/null | tail -60 >&2; exit 1; }
istek() { curl -sS --noproxy '*' -b "$c" -c "$c" "$@"; }
# gonder YOL alan=değer...  HTTP kodunu yazar; gövde $g/yanit dosyasına gider
gonder() {
  local yol="$1" jeton x alanlar; shift
  jeton="$(istek "$a$yol" | grep -o 'name="_token" value="[a-f0-9]*' | sed -n '1s/.*"//p')"
  alanlar=(--data-urlencode "_token=$jeton"); for x in "$@"; do alanlar+=(--data-urlencode "$x"); done
  istek -o "$g/yanit" -w '%{http_code}' "${alanlar[@]}" "$a${HEDEF:-$yol}"
}
bekle() { [ "$1" = "$2" ] || hata "$3 (beklenen $2, gelen $1)"; }
yon() { istek -o /dev/null -w '%{redirect_url}' "$a$1"; }

s1='Uzun-Sifre-2026!'; s2='Baska-Parola-77?'
bekle "$(yon /)" "$a/kurulum" 'hesap yokken kurulum açılır'
bekle "$(gonder /kurulum access_key=yanlis username=yonetici "password=$s1" "password_repeat=$s1")" 422 'yanlış anahtar reddedilir'
bekle "$(gonder /kurulum "access_key=$ANAHTAR" username=yonetici password=kisa password_repeat=kisa)" 422 'kısa şifre reddedilir'
bekle "$(gonder /kurulum "access_key=$ANAHTAR" username=yonetici "password=$s1" "password_repeat=$s1")" 303 'hesap oluşur'
for y in / /gunluk-analiz /futbol /basketbol /tahminler /bahisler /kasa /sanal-kasa /performans /laboratuvar /modeller /veri-kaynaklari /ayarlar /assets/css/app.css; do
  bekle "$(istek -o "$g/yanit" -w '%{http_code}' "$a$y")" 200 "sayfa açılır: $y"
done
bekle "$(istek -o "$g/yanit" -w '%{http_code}' $a/yok-boyle)" 404 'olmayan sayfa'
bekle "$(istek -o "$g/yanit" -w '%{http_code}' "$a/futbol/mac?id=1")" 404 'olmayan maç'

# Yedek: alınır, listelenir, indirilir; listede olmayan dosya verilmez
bekle "$(gonder /ayarlar islem=yedek_al)" 303 'yedek alma'
yedek="$(istek $a/ayarlar | grep -o 'value="bet-[^"]*' | sed -n '1s/.*"//p')"
[ -n "$yedek" ] || hata 'yedek listede yok'
bekle "$(gonder /ayarlar islem=yedek_indir "dosya=$yedek")" 200 'yedek indirme'
gzip -dc "$g/yanit" | tail -1 | grep -q '^-- Yedek tamam$' || hata 'indirilen yedek eksik'
[ "$(stat -c %a "$g/bet_app/storage/backups/$yedek")" = 600 ] || hata 'yedek dosyasının izni'
for d in ../../../bet-ayar.php '../logs/app.log' "$yedek/../$yedek" bet-20200101-000000-abcdef.sql.gz ''; do
  bekle "$(gonder /ayarlar islem=yedek_indir "dosya=$d")" 404 "yedek dışındaki dosya verilmez: $d"
done

# Futbol ekranları: ağ kullanmadan, uydurma iki maçla
gun="$(php -r 'echo gmdate("Y-m-d", time() + 60 * 86400);')"
php "$kok/tests/ornek_maclar.php"
for y in '/futbol?bolum=sonuclar' '/futbol?bolum=puan' '/futbol/mac?id=1' '/futbol/takim?id=1' '/veri-kaynaklari' '/laboratuvar?market=nba' '/laboratuvar?market=bozuk'; do
  bekle "$(istek -o "$g/yanit" -w '%{http_code}' "$a$y")" 200 "sayfa açılır: $y"
done
istek "$a/futbol?bolum=sonuclar" | grep 'Arsenal' >/dev/null || hata 'maç verisi görünmüyor'
bekle "$(gonder /gunluk-analiz tarih=$gun lig_E0=1 olasilik=50)" 303 'analiz çalışır'
istek "$a/gunluk-analiz" | grep 'yeterli geçmiş sonuç yok' >/dev/null || hata 'yetersiz veri uyarısı'
for y in "/gunluk-analiz?tarih=$gun" '/gunluk-analiz?tarih=bozuk&olasilik=9' '/tahminler?durum=sonuclanan&lig=E0'; do
  bekle "$(istek -o "$g/yanit" -w '%{http_code}' "$a$y")" 200 "sayfa açılır: $y"
done
for y in '/basketbol?bolum=siralama' '/gunluk-analiz?spor=basketbol' '/gunluk-analiz?tarih=%00' '/gunluk-analiz?spor=basketbol&tarih=%00' '/tahminler?spor=basketbol&durum=sonuclanan'; do bekle "$(istek -o "$g/yanit" -w '%{http_code}' "$a$y")" 200 "$y"; done
bekle "$(istek -o "$g/yanit" -w '%{http_code}' "$a/basketbol/mac?id=1")" 404 'futbol maçı basketbol sayfasında açılmaz'
bekle "$(gonder /veri-kaynaklari islem=anahtar kaynak=manual anahtar=deneme-anahtari-123456)" 422 'bilinmeyen kaynağın anahtarı reddedilir'
for k in balldontlie odds_api oddspapi; do
  bekle "$(gonder /veri-kaynaklari islem=anahtar kaynak=$k anahtar=kisa)" 422 "bozuk anahtar reddedilir: $k"
  bekle "$(gonder /veri-kaynaklari islem=anahtar kaynak=$k anahtar=deneme-anahtari-123456)" 422 "denenemeyen anahtar kaydedilmez: $k"
done
[ ! -e "$g/bet-anahtarlar.php" ] || hata 'denenemeyen anahtar kaydedildi'

# Oranlar, kasa ve bahisler (2 numaralı maç 60 gün sonra)
bekle "$(yon '/bahisler/ekle?mac=2')" "$a/kasa" 'kasasız bahis kasaya yönlendirir'
bekle "$(gonder /kasa islem=ac kasa=abc birim=10)" 422 'bozuk tutar'
bekle "$(gonder /kasa islem=ac kasa=1.500 birim=15,00)" 303 'kasa açılır'
istek $a/kasa | grep '1.500,00 ₺' >/dev/null || hata 'kasa bakiyesi'
bekle "$(HEDEF=/oranlar gonder '/futbol/mac?id=2' mac=2 oran_1x2_home=2,10 oran_1x2_draw=3.4 oran_1x2_away=3,60 'site=<b>Site')" 303 'oran kaydı'
istek "$a/futbol/mac?id=2" | grep '&lt;b&gt;Site' >/dev/null || hata 'oran görünmüyor'
bekle "$(HEDEF=/oranlar gonder '/futbol/mac?id=2' mac=1 oran_1x2_home=2)" 303 'başlamış maça oran'
istek "$a/futbol/mac?id=1" | grep 'oran girilemez' >/dev/null || hata 'başlamış maç uyarısı'
bekle "$(gonder '/bahisler/ekle?mac=2' mac=2 secim=1X2:HOME oran=2,10 tutar=5000)" 422 'kasadan büyük bahis'
bekle "$(gonder '/bahisler/ekle?mac=2' mac=2 secim=1X2:HOME oran=2,10 tutar=30)" 303 'bahis kaydı'
istek $a/bahisler | grep 'üzerinde' >/dev/null || hata 'birim uyarısı'
bekle "$(gonder '/bahisler/ekle?mac=1' mac=1 secim=TOTAL:OVER cizgi=2,5 oran=2 tutar=15)" 303 'bitmiş maçın bahsi'
istek "$a/bahisler?durum=sonuclanan" | grep '+15,00 ₺' >/dev/null || hata 'bahis sonuçlanmadı'
bekle "$(gonder /bahisler bahis=1 sonuc=void)" 303 'bahis iadesi'
istek $a/kasa | grep '1.515,00 ₺' >/dev/null || hata 'kasa son bakiye'
bekle "$(gonder /sanal-kasa islem=yeniden kasa=5)" 422 'küçük sanal kasa'
bekle "$(gonder /sanal-kasa islem=yeniden kasa=5.000)" 303 'sanal kasa yeniden başlar'
istek $a/sanal-kasa | grep '5.000,00 ₺' >/dev/null || hata 'sanal kasa bakiyesi'
bekle "$(gonder /sanal-kasa islem=durdur)" 303 'sanal kasa durur'
istek $a/sanal-kasa | grep 'Yeniden oynat' >/dev/null || hata 'durdurulan sanal kasa'
istek "$a/sanal-kasa?kasa=piyasa" | grep 'value="durdur"' >/dev/null || hata 'öteki sanal kasa da durdu'
bekle "$(gonder /sanal-kasa islem=yeniden kaynak=piyasa kasa=7.000)" 303 'yurt dışı kasası yeniden başlar'
istek $a/sanal-kasa | grep '7.000,00 ₺' >/dev/null || hata 'iki kasa birlikte görünmüyor'
istek $a/ | grep 'Bugün ne yapmalıyım' >/dev/null || hata 'günün kararı'
istek $a/ | grep 'Sistem henüz bahis almadı' >/dev/null || hata 'alınan bahisler bölümü'
bekle "$(gonder /modeller islem=ara spor=futbol)" 303 'arama isteği'
istek $a/modeller | grep 'Yeterli sonuç yok' >/dev/null || hata 'az veriyle arama uyarısı'
bekle "$(HEDEF=/modeller/adim gonder /modeller x=1)" 200 'arama adımı'
bekle "$(gonder /modeller islem=onayla surum=99)" 303 'olmayan sürüm'
bekle "$(gonder /modeller islem=baska)" 400 'bilinmeyen model işlemi'
bekle "$(istek -o "$g/yanit" -w '%{http_code}' -d x=1 $a/modeller/adim)" 419 'jetonsuz arama adımı reddedilir'
istek $a/performans | grep 'Gerçek bahisleriniz' >/dev/null || hata 'performans sayfası'
for y in '/performans?spor=basketbol&donem=30' '/performans?donem=bozuk' '/modeller?spor=basketbol' /kasa '/gunluk-analiz?spor=deger' '/gunluk-analiz?spor=deger&en_az=1,5&deger=-100&tur=futbol'; do bekle "$(istek -o "$g/yanit" -w '%{http_code}' "$a$y")" 200 "$y"; done

php "$g/bet_app/app/otomatik.php" | grep 'güncellemesi bekliyor' >/dev/null && hata 'zamanlayıcı göç bekliyor sandı'
istek "$a/veri-kaynaklari" | grep 'Zamanlayıcı en son' >/dev/null || hata 'zamanlayıcı kaydı görünmüyor'
bekle "$(istek -o "$g/yanit" -w '%{http_code}' -d x=1 $a/otomatik)" 419 'jetonsuz otomatik istek reddedilir'
for x in http://example.com/a https://127.0.0.1/a https://localhost/a 'https://a@example.com/'; do bekle "$(gonder /veri-kaynaklari islem=adres "adres=$x")" 422 "uygunsuz adres reddedilir: $x"; done
bekle "$(gonder /veri-kaynaklari islem=yapistir sayfa=deneme)" 422 'oran verisi olmayan sayfa reddedilir'
bekle "$(gonder /veri-kaynaklari islem=baska)" 400 'bilinmeyen işlem'
bekle "$(yon /kurulum)" "$a/" 'kurulum kilitlenir'
bekle "$(istek -o "$g/yanit" -w '%{http_code}' -d x=1 $a/cikis)" 419 'CSRF jetonsuz istek reddedilir'
istek -D "$g/baslik" -o /dev/null $a/; grep -qi '^content-security-policy' "$g/baslik" || hata 'güvenlik başlığı'

# Tarama: App.php'deki her adres kendiliğinden denenir, yeni eklenen adres de kapsama girer
adresler="$(grep -oP "path === '\K/[^']+" "$kok/app/Core/App.php" | sort -u)"
[ "$(wc -l <<<"$adresler")" -gt 18 ] || hata 'adres listesi okunamadı'
alanlar="$(grep -rhoP "(query|decimal|input)\('\K\w+" "$kok/app/Controllers" | sort -u | grep -v '^password\|_token')"
jeton="$(istek "$a/ayarlar" | grep -o 'name="_token" value="[a-f0-9]*' | sed -n '1s/.*"//p')"
for kotu in "'\"><script>alert(1)</script>" "1' OR '1'='1" '-1' '99999999999999999999' '../../etc/passwd' $'\xff\xfe'; do
  sorgu=(); dizi=()
  for x in $alanlar; do sorgu+=(--data-urlencode "$x=$kotu"); dizi+=(-d "$x[]=1"); done
  for y in / $adresler; do
    kod="$(istek -G -o "$g/yanit" -w '%{http_code}' "${sorgu[@]}" "$a$y")"
    [ "$kod" -lt 500 ] || hata "bozuk girdi hataya yol açıyor: $y ($kotu)"
    if grep -q '<script>alert(1)' "$g/yanit"; then hata "kaçışsız çıktı: $y"; fi
    # Aynı girdiler form olarak; veri indiren ve oturumu kapatan adresler dışında. mac=2, bahis formunun açılması içindir.
    case "$y" in /otomatik|/cikis|/kurulum|/giris|/sifre-sifirla) continue ;; esac
    for sabit in x=1 mac=2; do
      [ "$(istek -o "$g/yanit" -w '%{http_code}' -d "_token=$jeton" "${sorgu[@]}" -d $sabit "$a$y")" -lt 500 ] || hata "bozuk form: $y ($kotu)"
      if grep -q '<script>alert(1)' "$g/yanit"; then hata "kaçışsız form yanıtı: $y"; fi
    done
  done
done
for y in / $adresler; do
  bekle "$(istek -o "$g/yanit" -w '%{http_code}' -d x=1 "$a$y")" 419 "jetonsuz istek reddedilir: $y"
  [ "$(istek -G -o "$g/yanit" -w '%{http_code}' "${dizi[@]}" "$a$y")" -lt 500 ] || hata "dizi girdisi: $y"
  case "$y" in /otomatik|/cikis|/kurulum|/giris|/sifre-sifirla) continue ;; esac
  [ "$(istek -o "$g/yanit" -w '%{http_code}' -d "_token=$jeton" "${dizi[@]}" "$a$y")" -lt 500 ] || hata "dizi formu: $y"
done
c="$g/c0"
for y in / $adresler; do
  case "$y" in /kurulum|/giris|/sifre-sifirla) continue ;; esac
  bekle "$(yon "$y")" "$a/giris" "girişsiz kapalı: $y"
  bekle "$(HEDEF="$y" gonder /giris x=1)" 303 "girişsiz form kapalı: $y"
done
for y in /giris /sifre-sifirla; do
  bekle "$(gonder $y "username='\"><script>alert(1)</script>" 'access_key=<script>alert(1)</script>' password=x)" 422 "bozuk giriş: $y"
  if grep -q '<script>alert(1)' "$g/yanit"; then hata "kaçışsız form yanıtı: $y"; fi
done
c="$g/c1"
curl -sS --noproxy '*' -o /dev/null -D "$g/baslik" -H 'X-Forwarded-Proto: https' $a/giris
grep -i '^set-cookie: __Host-bet=' "$g/baslik" | grep -i secure | grep -i httponly | grep -qi 'samesite=lax' || hata 'oturum çerezi'

# Göç yarıda kalınca açıklama çıkar, düzelince kaldığı yerden sürer
log="$g/bet_app/storage/logs/app.log"
[ ! -e "$log" ] || hata 'beklenmeyen günlük kaydı'
goc="$g/bet_app/database/migrations/999_deneme.sql"
printf 'CREATE TABLE deneme (id INT);\n\nINSERT INTO olmayan VALUES (1);\n' >"$goc"
bekle "$(yon /)" "$a/guncelleme" 'yeni göç güncelleme ekranını açar'
bekle "$(gonder /guncelleme)" 500 'hatalı göç'
[ "$(ls "$g/bet_app/storage/backups" | wc -l)" = 2 ] || hata 'göçten önce yedek alınmadı'
bekle "$(gonder /guncelleme)" 500 'hatalı göç, yeniden'
[ "$(ls "$g/bet_app/storage/backups" | wc -l)" = 2 ] || hata 'yarım göçte yeniden yedek alındı'
grep -q 'kaldığı yerden sürer' "$g/yanit" && grep -q 'PDOException' "$log" || hata 'yarım göç açıklaması'
rm "$goc"
istek $a/ayarlar | grep 'Hata kayıtları' >/dev/null || hata 'hata kayıtları görünmüyor'

# Yakalanamayan PHP hatasında boş sayfa yerine açıklama
sinif="$g/bet_app/app/Controllers/PerformanceController.php"
cp "$sinif" "$g/yedek"
echo '<?php ini_set("memory_limit", "8M"); ob_start(); echo "yarım"; $x = str_repeat("x", 20000000);' >"$sinif"
bekle "$(istek -o "$g/yanit" -w '%{http_code}' $a/performans)" 500 'bellek hatası'
grep -q '^<!doctype html>.*sınırlarını aştı' "$g/yanit" || hata 'bellek hatası açıklaması'
cp "$g/yedek" "$sinif"
rm "$log"

# İkinci cihaz: şifre değişince oturumu kapanır
c="$g/c2"
bekle "$(yon /)" "$a/giris" 'girişsiz erişim kapalı'
bekle "$(gonder /giris username=yonetici "password=$s1")" 303 'giriş çalışır'
c="$g/c1"
bekle "$(gonder /ayarlar current_password=yanlis "password=$s2" "password_repeat=$s2")" 422 'yanlış mevcut şifre'
bekle "$(gonder /ayarlar "current_password=$s1" "password=$s2" "password_repeat=$s2")" 303 'şifre değişir'
bekle "$(istek -o /dev/null -w '%{http_code}' $a/)" 200 'bu cihaz açık kalır'
c="$g/c2"; bekle "$(yon /)" "$a/giris" 'diğer cihaz kapanır'
c="$g/c1"; bekle "$(HEDEF=/cikis gonder /)" 303 'çıkış'
bekle "$(yon /)" "$a/giris" 'çıkıştan sonra kapalı'

# Unutulan şifre, erişim anahtarıyla değişir; yanlış anahtar aynı deneme sınırına girer
bekle "$(gonder /sifre-sifirla access_key=yanlis "password=$s1" "password_repeat=$s1")" 422 'yanlış anahtarla sıfırlama'
bekle "$(gonder /sifre-sifirla "access_key=$ANAHTAR" password=kisa password_repeat=kisa)" 422 'kısa şifreyle sıfırlama'
bekle "$(gonder /sifre-sifirla "access_key=$ANAHTAR" "password=$s1" "password_repeat=$s1")" 303 'şifre sıfırlama'
bekle "$(istek -o /dev/null -w '%{http_code}' $a/ayarlar)" 200 'sıfırlayan cihaz girer'
bekle "$(HEDEF=/cikis gonder /)" 303 'çıkış'
bekle "$(gonder /giris username=yonetici "password=$s2")" 422 'eski şifre geçmez'
bekle "$(gonder /giris username=yonetici "password=$s1")" 303 'yeni şifre geçer'
bekle "$(HEDEF=/cikis gonder /)" 303 'çıkış'; s2="$s1"
for i in 1 2 3 4 5; do bekle "$(gonder /giris username=yonetici password=yanlis)" 422 "hatalı giriş $i"; done
bekle "$(gonder /sifre-sifirla "access_key=$ANAHTAR" "password=$s1" "password_repeat=$s1")" 422 'sınır sıfırlamayı da kapsar'
bekle "$(gonder /giris username=yonetici "password=$s2")" 422 'sınır dolunca doğru şifre de bekler'
grep -q '15 dakika' "$g/yanit" || hata 'sınır mesajı'
if grep -qiE 'warning|fatal|deprecated|notice' "$g/php.log" || compgen -G "$g/bet_app/storage/logs/*" >/dev/null; then hata 'PHP uyarısı veya günlük kaydı var'; fi

# Veritabanı kapalıyken açıklama çıkar
sed -i "s/'sunucu' => .*/'sunucu' => '127.0.0.1', 'port' => 1,/" "$g/bet-ayar.php"
bekle "$(istek -o "$g/yanit" -w '%{http_code}' $a/)" 503 'veritabanı kapalı'
grep -q 'Veritabanına bağlanılamadı' "$g/yanit" || hata 'veritabanı açıklaması'
# Oturum kaydedilemiyorsa giriş ekranı sessizce başa dönmek yerine nedeni yazar
kill $pid; wait $pid 2>/dev/null || true
(trap '' XFSZ; ulimit -f 0; exec php -d opcache.enable=0 -S 127.0.0.1:8098 -t "$g/web" "$g/web/index.php" >/dev/null 2>&1) &
pid=$!
sleep 1
c="$g/c3"; bekle "$(istek -o "$g/yanit" -w '%{http_code}' $a/giris)" 500 'oturum kaydedilemiyor'
grep -q 'disk alanı dolmuş' "$g/yanit" || hata 'disk açıklaması'
echo 'Tüm uygulama testleri geçti.'
