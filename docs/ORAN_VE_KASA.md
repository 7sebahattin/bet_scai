# Oranlar, değer ve kasa

## Oranlar

- **Elle giriş** (maç sayfası): bahis sitenizin oranı. Değer listesinde öncelik bundadır.
- **The Odds API** (isteğe bağlı, ücretsiz plan ayda 500 kredi): Pinnacle ve piyasa ortalaması saklanır, tek tek şirketler saklanmaz. Borsalar ve en az üç şirketin vermediği çizgiler ortalamaya girmez.
- Maçına 24 saatten az kalan lig sorulur, 8 saatte bir yenilenir. Futbol 2, NBA 3 kredi harcar. Kalan kredi ayın kalan günlerine bölünür; günlük pay dolunca o gün istek gitmez. Ücretli plana geçiş yoktur.
- Anahtar `bet-anahtarlar.php` dosyasında durur, kaynağa `x-api-key` başlığıyla gider.
- Maçlar iki takımın adı ve saati birlikte tutarsa eşleşir; eşleşmeyenler Veri Kaynakları'ndaki işlem mesajında yazar.
- Eski oranlar silinmez. Maç başladıktan sonra oran kaydedilmez.

## Hesaplar (`app/Odds/Value.php`)

- Marj = aynı şirketin aynı marketteki 1/oran toplamı - 1. Marketin bütün oranları yoksa hesaplanmaz.
- Piyasa olasılığı = (1/oran) / toplam. Önce Pinnacle, yoksa piyasa ortalaması, yoksa girilen oranın kendisi; çizgi aynı olmalı.
- Değer (EV) = olasılık x oran + iade olasılığı - 1.
- Temkinli değer, model ile piyasa olasılığının ortalamasını kullanır. Futbol sınavında piyasa modelden isabetliydi.
- Tahmin kaydına, tahminden sonra bilinen ilk oran yazılır ve değişmez.

## Bahis ve kasa (`app/Services/BetService.php`)

- Bakiye, kasa hareketlerinin toplamıdır. Hareket silinmez; düzeltme yeni hareket olur.
- Bahis kaydedilince tutar düşer, maç sonucu inince kendiliğinden sonuçlanır. Futbolda 90 dakika, NBA'de uzatma dahil skor geçerlidir.
- Yalnızca tekli bahis kaydedilir; kombine kupon yoktur.
- Tutar için sabit birim önerilir. Birim aşılınca ve birim kasanın %2'sini geçince uyarı çıkar.
- ROI, 30 bahisten sonra %95 aralığıyla gösterilir.
