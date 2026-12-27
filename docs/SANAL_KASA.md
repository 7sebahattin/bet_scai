# Sanal Kelly kasası

Değer görülen bahisleri kendiliğinden "oynar" ve sonuçlandırır (`PaperService`). Gerçek para kullanmaz, bahis sitesine bağlanmaz, gerçek kasa ve bahis tablolarına dokunmaz.

## Kurallar

- Olasılık p: model ile marjsız piyasa olasılığının ortalaması.
- Tam Kelly: `(p x (oran - 1) - q) / ((oran - 1) x (p + q))`; q kaybetme olasılığı, iade hesaptan çıkar.
- Tutar: tam Kelly'nin dörtte biri. Tek bahis kasanın en çok %2'si, 24 saatte toplam en çok %10'u.
- 24 saat içinde başlayan, oranı 9 saatten yeni maçlar. Maç başına tek bahis: temkinli değeri en yüksek seçenek. Verisi az olan (güveni düşük) maç oynanmaz.
- Elle yazılan oran varsa o, yoksa iddaa'nın standart oranı kullanılır; ikisi de yoksa maç oynanmaz. 28.12.2026'ya kadar piyasa ortalamasıyla oynuyordu; o bahisler ayrı deneme olarak kalmalı.
- Olasılıktaki piyasa payı ve son orana üstünlük Pinnacle ya da piyasa ortalamasından gelir. Onlar yoksa piyasa olasılığı iddaa oranının kendisinden hesaplanır, son orana üstünlük ise hesaplanamaz; bu durumda olumlu karar çıkmaz. Bahis bir kez oynanır, sonradan değişmez.
- Ertelenen maç iadedir; düzelen skor yeniden hesaplanır.
- Her otomatik turda ve sayfa açılınca çalışır.

Kurallar deneme sürerken değiştirilmemeli; sonuca bakıp ayar değiştirmek sonucu olduğundan iyi gösterir.

## Karar

300 sonuçlanmış bahisten önce yorum yapılmaz. Sonrasında olumlu denmesi için ikisi birden gerekir: bahis başına getirinin ve son orana üstünlüğün %95 aralığı sıfırın üstünde olmalı; son oran en az 150 bahiste bilinmeli.

## Geçmiş deneme (27.12.2026)

Beş futbol liginde gerçek sonuç ve ortalama oranlarla, sınırlar olmadan ve maç başına iki markete kadar oynanan benzer denemede 100 birimlik kasa:

| | 2025/26 | 2026/27, 26.12'ye kadar |
|---|---|---|
| Tam Kelly, model | 0 | 0 |
| Çeyrek Kelly, model | 0,9 | 11,9 |
| Çeyrek Kelly, model ve piyasa yarı yarıya | 33,7 | 62,3 |

2025/26 model ayarlarının seçiminde de kullanılmıştı. Bu sonuca göre sanal kasanın da küçülmesi beklenir.
