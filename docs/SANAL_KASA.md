# Sanal Kelly kasası

Değer görülen bahisleri kendiliğinden "oynar" ve sonuçlandırır (`PaperService`). Gerçek para kullanmaz, bahis sitesine bağlanmaz, gerçek kasa ve bahis tablolarına dokunmaz.

## İki kasa

`paper_accounts.source`: `iddaa` (elle yazılan oran varsa o, yoksa iddaa'nın standart oranı) ve `piyasa` (yabancı sitelerin ortalaması, `AVG`). Kuralları aynı, paraları ve denemeleri ayrıdır. Piyasa kasası yalnızca kıyas içindir. Göç 016 ile 28.12.2026'da ayrıldı.

Oynama kararı tek yerdedir: `Decision`. Ana sayfa, analiz, maç sayfası ve sanal kasalar aynı kararı kullanır: seçeneğin değeri hem modele hem model ile piyasanın ortasına göre artıda, veri yeterli olmalı. `needed` bunun için gereken en düşük orandır.

## Kurallar

- Olasılık p: model ile marjsız piyasa olasılığının ortalaması.
- Tam Kelly: `(p x (oran - 1) - q) / ((oran - 1) x (p + q))`; q kaybetme olasılığı, iade hesaptan çıkar.
- Tutar: tam Kelly'nin dörtte biri. Tek bahis kasanın en çok %2'si, 24 saatte toplam en çok %10'u.
- Çıkan tutar hep bir üst onluğa yuvarlanır (191 yerine 200, 333 yerine 340); kuruşlu bahis oynanmaz. Sınırlar bu yüzden 10 liradan az aşılabilir, kasadaki para aşılmaz. En küçük bahis 10 lira olduğu için çok küçük kasada pay büyür. Kazanç oranla çarpıldığından kasa bakiyesi yine kuruşlu olabilir.
- 24 saat içinde başlayan, oranı 9 saatten yeni maçlar. Maç başına tek bahis: iki değerden düşük olanı en yüksek seçenek. Verisi az olan (güveni düşük) maç oynanmaz.
- Kasanın kaynağında oran yoksa maç oynanmaz.
- Olasılıktaki piyasa payı ve son orana üstünlük Pinnacle ya da piyasa ortalamasından gelir. Karşılaştırılacak güncel yabancı oran yoksa oynanmaz ([Oranlar](ORAN_VE_KASA.md)). Bahis bir kez oynanır, sonradan değişmez.
- Ertelenen maç iadedir; düzelen skor yeniden hesaplanır.
- Her otomatik turda ve sayfa açılınca çalışır.

Kurallar deneme sürerken değiştirilmemeli; sonuca bakıp ayar değiştirmek sonucu olduğundan iyi gösterir.

29.12.2026'da kurallar değişti (yabancı oran şartı, marjı ayıklama yöntemi ve onluğa yuvarlanan tutar). Eski ve yeni kuralla oynanan bahisler karışmasın diye, bu sürüm yayına girince iki kasa da baştan başlatılmalı; eski denemelerin kayıtları silinmez.

## Karar

Erken durdurma: son oranı bilinen en az 100 bahiste son orana üstünlüğün %95 aralığı tamamen sıfırın altındaysa ekran yöntemi bırakmayı söyler. Kasa kendiliğinden durmaz. Kazanç şansla çok oynadığı için bu ölçü sonucu getiriden çok daha erken gösterir.

300 sonuçlanmış bahisten önce yorum yapılmaz. Sonrasında olumlu denmesi için ikisi birden gerekir: bahis başına getirinin ve son orana üstünlüğün %95 aralığı sıfırın üstünde olmalı; son oran en az 150 bahiste bilinmeli.

## Geçmiş deneme (27.12.2026)

Beş futbol liginde gerçek sonuç ve ortalama oranlarla, sınırlar olmadan ve maç başına iki markete kadar oynanan benzer denemede 100 birimlik kasa:

| | 2025/26 | 2026/27, 26.12'ye kadar |
|---|---|---|
| Tam Kelly, model | 0 | 0 |
| Çeyrek Kelly, model | 0,9 | 11,9 |
| Çeyrek Kelly, model ve piyasa yarı yarıya | 33,7 | 62,3 |

2025/26 model ayarlarının seçiminde de kullanılmıştı. Bu sonuca göre sanal kasanın da küçülmesi beklenir.
