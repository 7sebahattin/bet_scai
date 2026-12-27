#!/usr/bin/env bash
# Dağıtım betiğini FTP yerine yerel klasöre (lftp file://) karşı dener. lftp, jq ve git ister; ağ ve veritabanı kullanmaz.
set -euo pipefail
kok="$(cd "$(dirname "$0")/.." && pwd)"
g="$(mktemp -d)"
mkdir -p "$g/depo" "$g/sunucu/bet.scai.tr" "$g/sunucu/bet_app/storage/logs"
(cd "$kok" && git ls-files -co --exclude-standard app views database public .github | xargs -d '\n' cp --parents -t "$g/depo")
git -C "$g/depo" init -q
echo '<?php unlink(__FILE__); echo json_encode(["ok" => true, "betik_silindi" => true]);' >"$g/depo/.github/onbellek_temizle.php"
php -S 127.0.0.1:8097 -t "$g/sunucu/bet.scai.tr" >"$g/php.log" 2>&1 &
pid=$!
trap 'kill $pid 2>/dev/null || true; rm -rf "${g:?}"' EXIT
sleep 1
export ADRES="file://$g/sunucu" FTP_USER=x FTP_PASS=y REMOTE_DIR=bet.scai.tr APP_DIR=bet_app SITE=http://127.0.0.1:8097 BEKLE=0 no_proxy=127.0.0.1
s="$g/sunucu"

hata() { echo "BAŞARISIZ: $1" >&2; cat "$g/cikti" >&2; exit 1; }
dagit() { git -C "$g/depo" add -A; "$g/depo/.github/dagit.sh" >"$g/cikti" 2>&1; }
ozet() { grep -q "^Yüklenecek: $1, silinecek: $2, " "$g/cikti" || hata "$3"; }
# Sunucudaki kod depodakiyle aynı mı?
ayni() {
  for k in app views database public; do
    hedef="$s/bet_app/$k"; [ "$k" != public ] || hedef="$s/bet.scai.tr"
    diff <(icerik "$g/depo/$k") <(icerik "$hedef") >>"$g/cikti" || hata "$1: $k"
  done
}
icerik() { (cd "$1" && find . -type f ! -name .gitkeep ! -name yabanci.html -exec sha256sum {} + | sort); }

# Betiğin yüklemediği dosyalara hiçbir adımda dokunulmaz
printf gizli >"$s/bet-ayar.php"; printf kayit >"$s/bet_app/storage/logs/app.log"; printf x >"$s/bet.scai.tr/yabanci.html"
dagit || hata 'ilk yayın'
ayni 'ilk yayın'
dagit || hata 'değişiksiz yayın'
ozet 0 0 'değişmeyen dosya yüklenmez'

cd "$g/depo"
sed -i 's/Giriş yap/Giris yap/' views/auth/login.php
mkdir app/Yeni; echo '<?php' >app/Yeni/Dosya.php
rm views/planned.php public/assets/js/app.js
dagit || hata 'değişiklik yayını'
ozet 2 2 'yalnızca fark gider'
ayni 'değişiklik yayını'

# Yarıda kalan yayın: dosyalar gider ama bağlantı son liste yazılmadan kopar. Sonra değişiklik geri alınır.
mkdir "$g/sahte"
cat >"$g/sahte/lftp" <<EOF
#!/bin/sh
komut="\$(cat)"
printf '%s\\n' "\$komut" | sed '/\/yeni -o /,\$d' | "$(command -v lftp)" "\$@"
case "\$komut" in */yeni\ -o\ *) exit 1 ;; esac
EOF
chmod +x "$g/sahte/lftp"
cp app/bootstrap.php "$g/yedek"
echo '// yeni' >>app/bootstrap.php; echo '<?php' >app/gecici.php
if PATH="$g/sahte:$PATH" dagit; then hata 'yarım yayın başarılı sayıldı'; fi
grep -q '// yeni' "$s/bet_app/app/bootstrap.php" || hata 'yarım yayın denemesi'
cp "$g/yedek" app/bootstrap.php; rm app/gecici.php
dagit || hata 'yarım yayından sonra'
ozet 1 1 'yarım yayının dosyaları düzeltilir'
ayni 'yarım yayından sonra'

# Sunucudaki liste bozulsa da başka dosya silinmez
sifir="$(printf '0%.0s' {1..64})"
printf "$sifir  %s\n" ../bet-ayar.php app/../../bet-ayar.php storage/logs/app.log 'app/x; rm -r .' >>"$s/bet_app/yayin-listesi.txt"
dagit || hata 'bozuk liste'
ozet 0 0 'geçersiz satırlar yok sayılır'
export TAM=true
dagit || hata 'tam yayın'
grep -q ', değişmeyen: 0$' "$g/cikti" || hata 'tam yayın her şeyi yükler'
ayni 'tam yayın'

[ "$(cat "$s/bet-ayar.php" "$s/bet_app/storage/logs/app.log" "$s/bet.scai.tr/yabanci.html")" = gizlikayitx ] || hata 'başka dosyaya dokunuldu'
if compgen -G "$s/bet.scai.tr/onbellek-*" >/dev/null; then hata 'önbellek betiği sunucuda kaldı'; fi
if find "$s" -name '.in.*' | grep -q .; then hata 'geçici dosya kaldı'; fi
REMOTE_DIR=yok; if dagit; then hata 'olmayan web klasörü'; fi
[ ! -e "$s/yok" ] || hata 'yanlış yerde klasör açıldı'
echo 'Tüm dağıtım testleri geçti.'
