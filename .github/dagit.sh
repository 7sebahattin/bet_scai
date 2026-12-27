#!/usr/bin/env bash
# Değişen dosyaları FTPS ile sunucuya yükler, depodan silinenleri sunucudan kaldırır, PHP önbelleğini temizler.
# Gerekli ortam: ADRES (ftp://sunucu:21), FTP_USER, FTP_PASS, REMOTE_DIR, APP_DIR, SITE. TAM=true bütün dosyaları yeniden yükler.
#
# Son yayındaki dosyaların özeti sunucuda $APP_DIR/yayin-listesi.txt içindedir. Yalnızca o listede olan,
# yani bu betiğin daha önce yüklediği dosyalar silinebilir; storage/, bet-ayar.php ve başka hiçbir şeye dokunulmaz.
set -euo pipefail
cd "$(dirname "$0")/.."
gecici="$(mktemp -d)"
trap 'rm -rf "${gecici:?}"' EXIT
liste="$APP_DIR/yayin-listesi.txt"
export LC_ALL=C

cat >"$gecici/ayar" <<EOF
set cmd:fail-exit true
set ftp:ssl-force true
set ftp:ssl-protect-data true
set ssl:verify-certificate yes
set ssl:check-hostname yes
set ftp:passive-mode true
set ftp:prefer-epsv false
set net:timeout 15
set net:max-retries 2
set net:reconnect-interval-base 5
set xfer:use-temp-file true
EOF

# ftp_calistir SANİYE <komutlar: tek oturumda çalıştırır. lftp'nin kendi zaman aşımı bağlantı kurulurken işlemediği için
# oturumun süresi dışarıdan sınırlanır; dolarsa yeni oturumla baştan denenir. Yüklenmiş dosyalar yeniden yüklenmez.
# "cd" ilk komuttur: web klasörü yoksa dağıtım durur, yanlış yerde klasör açılmaz.
ftp_calistir() {
  local deneme
  { cat "$gecici/ayar"; printf 'cd %s\ncd ..\n' "$REMOTE_DIR"; cat; echo bye; } >"$gecici/komut"
  for deneme in 1 2 3 4; do
    if timeout "$1" lftp -u "$FTP_USER,$FTP_PASS" "$ADRES" <"$gecici/komut"; then return 0; fi
    echo "FTPS oturumu tamamlanamadı (deneme $deneme / 4)."
    [ "$deneme" = 4 ] || sleep "${BEKLE:-15}"
  done
  echo '::error::Sunucuya yüklenemedi. FTPS bağlantısı dört denemede de tamamlanamadı.'
  return 1
}

git ls-files app views database public | { grep -v '/\.gitkeep$' || true; } >"$gecici/yollar"
if grep -vE '^[A-Za-z0-9._/-]+$' "$gecici/yollar"; then
  echo '::error::Dosya adlarında yalnızca harf (Türkçe karakter olmadan), rakam, nokta, tire ve alt çizgi kullanılabilir.'
  exit 1
fi
xargs -d '\n' sha256sum <"$gecici/yollar" | sort >"$gecici/yeni"

ftp_calistir 45 <<EOF
mkdir -p -f $APP_DIR
mirror --no-recursion --include-glob yayin-listesi.txt $APP_DIR/ $gecici/sunucu/
EOF
[ -e "$gecici/sunucu/yayin-listesi.txt" ] || { mkdir -p "$gecici/sunucu"; touch "$gecici/sunucu/yayin-listesi.txt"; }
{ grep -E '^[0-9a-f]{64}  (app|views|database|public)/[A-Za-z0-9._/-]+$' "$gecici/sunucu/yayin-listesi.txt" || true; } | { grep -vF '..' || true; } | sort >"$gecici/eski"
if [ "${TAM:-}" = true ]; then : >"$gecici/ayni"; else comm -12 "$gecici/yeni" "$gecici/eski" >"$gecici/ayni"; fi
comm -23 "$gecici/yeni" "$gecici/ayni" | cut -c67- >"$gecici/yukle"
comm -13 <(cut -c67- "$gecici/yeni" | sort) <(cut -c67- "$gecici/eski" | sort) >"$gecici/sil"
echo "Yüklenecek: $(wc -l <"$gecici/yukle"), silinecek: $(wc -l <"$gecici/sil"), değişmeyen: $(wc -l <"$gecici/ayni")"

# Dağıtım yarıda kalırsa sonraki, durumu belirsiz dosyaları yeniden yüklesin diye önce onların özeti sıfırlanır.
sifir="$(printf '0%.0s' {1..64})"
sed "s/^/$sifir  /" "$gecici/yukle" "$gecici/sil" | cat "$gecici/ayni" - >"$gecici/ara"
mkdir "$gecici/paket"
xargs -r -d '\n' cp --parents -t "$gecici/paket" <"$gecici/yukle"

# Önbellek betiğinin adı tahmin edilemesin ve kayıtlarda görünmesin
betik="onbellek-$(openssl rand -hex 24).php"
echo "::add-mask::$betik"
{
  echo "put $gecici/ara -o $liste"
  for klasor in database views app public; do
    hedef="$APP_DIR/$klasor/"
    [ "$klasor" != public ] || hedef="$REMOTE_DIR/"
    [ ! -d "$gecici/paket/$klasor" ] || echo "mirror --reverse --verbose --no-perms --parallel=2 $gecici/paket/$klasor/ $hedef"
  done
  sed -E "s#^public/#$REMOTE_DIR/#; t s; s#^#$APP_DIR/#; :s s#^#rm -f #" "$gecici/sil"
  echo "put $gecici/yeni -o $liste"
  echo "put .github/onbellek_temizle.php -o $REMOTE_DIR/$betik"
} | ftp_calistir 300

sonuc="$(curl -sS --fail --max-time 30 --retry 3 --retry-all-errors --retry-delay 5 "$SITE/$betik" || true)"
echo "PHP önbelleği: ${sonuc:0:1000}"
if ! jq -e '.betik_silindi' <<<"$sonuc" >/dev/null 2>&1; then
  ftp_calistir 45 <<<"rm -f $REMOTE_DIR/$betik" || echo '::warning::Geçici önbellek betiği sunucudan silinemedi.'
fi
if ! jq -e '.ok' <<<"$sonuc" >/dev/null 2>&1; then
  echo '::error::Dosyalar yüklendi ama PHP önbelleği temizlenemedi.'
  exit 1
fi
