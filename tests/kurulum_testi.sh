#!/usr/bin/env bash
# Kurulum, giriş ve veritabanı testini gerçek bir MySQL / MariaDB ile uçtan uca dener.
# Gerekli ortam: BET_DB_SUNUCU, TEST_DB_SIFRE
set -euo pipefail
kok="$(cd "$(dirname "$0")/.." && pwd)"
gecici="$(mktemp -d)"
cp -r "$kok/public" "$gecici/public"
php -S 127.0.0.1:8099 -t "$gecici/public" >"$gecici/php.log" 2>&1 &
pid=$!
trap 'kill $pid 2>/dev/null || true; rm -rf "$gecici"' EXIT
sleep 1
adres=http://127.0.0.1:8099/bet-kontrol
anahtar='deneme-anahtari-1234'

hata() { echo "BAŞARISIZ: $1" >&2; cat "$gecici/php.log" >&2; exit 1; }
istek() { curl -sS --noproxy '*' -b "$gecici/c" -c "$gecici/c" "$@"; }
jeton() { istek "$1" | grep -o 'name="csrf" value="[a-f0-9]*' | sed -n '1s/.*"//p'; }
kur() { istek --data-urlencode "csrf=$(jeton $adres/kurulum.php)" --data-urlencode "anahtar=$anahtar" --data-urlencode "tekrar=$anahtar" --data-urlencode "sifre=$1" "${@:2}" $adres/kurulum.php; }

[ "$(istek -o /dev/null -w '%{redirect_url}' $adres/index.php)" = "$adres/kurulum.php" ] || hata 'kurulum ekranına yönlenmedi'
kur 'yanlis-sifre' >"$gecici/yanit"
grep -q 'şifresi yanlış' "$gecici/yanit" || hata 'yanlış şifre bildirilmedi'
[ ! -e "$gecici/bet-ayar.php" ] || hata 'yanlış şifreyle ayar dosyası oluştu'
[ "$(kur "$TEST_DB_SIFRE" -o /dev/null -w '%{http_code}')" = 303 ] || hata 'kurulum tamamlanmadı'
[ "$(stat -c %a "$gecici/bet-ayar.php")" = 600 ] || hata 'ayar dosyasının izni 600 değil'
[ "$(istek -o /dev/null -w '%{http_code}' $adres/kurulum.php)" = 303 ] || hata 'kurulum ekranı kapanmadı'

rapor="$(istek -d "csrf=$(jeton $adres/veritabani.php)&islem=vt_test" $adres/veritabani.php)"
grep -q 'GECTI - Test tablolarını silme' <<<"$rapor" || hata 'veritabanı testi tamamlanmadı'
if grep -q '^HATA' <<<"$rapor"; then hata 'veritabanı raporunda hata var'; fi
if grep -qF "$TEST_DB_SIFRE" <<<"$rapor"; then hata 'şifre sayfada göründü'; fi

rm "$gecici/c"
istek $adres/index.php | grep -q 'erişim anahtarını girin' || hata 'giriş ekranı açılmadı'
gir() { istek "${@:2}" -d "csrf=$(jeton $adres/index.php)&islem=giris&anahtar=$1" $adres/index.php; }
gir yanlis | grep 'Anahtar yanlış' >/dev/null || hata 'yanlış anahtar reddedilmedi'
kilit="${TMPDIR:-/tmp}/bet-kontrol-$(printf %s "$gecici/public/bet-kontrol/inc" | md5sum | cut -c-32).lock"
exec 9<"$kilit"; flock 9
gir "$anahtar" | grep 'Başka bir deneme sürüyor' >/dev/null || hata 'aynı anda ikinci deneme yapılabildi'
exec 9<&-
[ "$(gir "$anahtar" -o /dev/null -w '%{http_code}')" = 303 ] || hata 'doğru anahtarla giriş yapılamadı'
rm "$kilit"
if grep -qiE 'warning|fatal|deprecated|notice' "$gecici/php.log"; then hata 'PHP uyarısı var'; fi
echo 'Tüm kurulum testleri geçti.'
