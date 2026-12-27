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
php -S 127.0.0.1:8098 -t "$g/web" "$g/web/index.php" >"$g/php.log" 2>&1 &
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
for y in / /gunluk-analiz /futbol /basketbol /tahminler /bahisler /kasa /performans /modeller /veri-kaynaklari /ayarlar /assets/css/app.css; do
  bekle "$(istek -o "$g/yanit" -w '%{http_code}' "$a$y")" 200 "sayfa açılır: $y"
done
bekle "$(istek -o "$g/yanit" -w '%{http_code}' $a/yok-boyle)" 404 'olmayan sayfa'
bekle "$(istek -o "$g/yanit" -w '%{http_code}' "$a/futbol/mac?id=1")" 404 'olmayan maç'

# Elle dosya yükleme ve futbol ekranları
yukle() {
  local jeton; jeton="$(istek "$a/veri-kaynaklari" | grep -o 'name="_token" value="[a-f0-9]*' | sed -n '1s/.*"//p')"
  istek -o "$g/yanit" -w '%{http_code}' --form-string "_token=$jeton" --form-string islem=yukle -F "csv=@$1" "$a/veri-kaynaklari"
}
echo 'a,b' >"$g/bozuk.csv"
bekle "$(yukle "$g/bozuk.csv")" 422 'bozuk dosya reddedilir'
bekle "$(yukle "$kok/tests/ornek/sonuclar.csv")" 303 'dosya yüklenir'
for y in '/futbol?bolum=sonuclar' '/futbol?bolum=puan' '/futbol/mac?id=1' '/futbol/takim?id=1'; do
  bekle "$(istek -o "$g/yanit" -w '%{http_code}' "$a$y")" 200 "sayfa açılır: $y"
  grep -q 'Galatasaray' "$g/yanit" || hata "maç verisi görünmüyor: $y"
done
grep -q 'Elle yüklendi' <(istek "$a/veri-kaynaklari") || hata 'elle yükleme listede görünmüyor'
bekle "$(gonder /veri-kaynaklari islem=indir dosya=yok)" 422 'bilinmeyen dosya indirilmez'
bekle "$(gonder /veri-kaynaklari islem=baska)" 400 'bilinmeyen işlem'
bekle "$(yon /kurulum)" "$a/" 'kurulum kilitlenir'
bekle "$(istek -o "$g/yanit" -w '%{http_code}' -d x=1 $a/cikis)" 419 'CSRF jetonsuz istek reddedilir'
istek -D "$g/baslik" -o /dev/null $a/; grep -qi '^content-security-policy' "$g/baslik" || hata 'güvenlik başlığı'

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

for i in 1 2 3 4 5; do bekle "$(gonder /giris username=yonetici password=yanlis)" 422 "hatalı giriş $i"; done
bekle "$(gonder /giris username=yonetici "password=$s2")" 422 'sınır dolunca doğru şifre de bekler'
grep -q '15 dakika' "$g/yanit" || hata 'sınır mesajı'
if grep -qiE 'warning|fatal|deprecated|notice' "$g/php.log" || compgen -G "$g/bet_app/storage/logs/*" >/dev/null; then hata 'PHP uyarısı veya günlük kaydı var'; fi
echo 'Tüm uygulama testleri geçti.'
