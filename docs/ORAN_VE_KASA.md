# Oranlar, değer ve kasa

## Oranlar

- **Elle giriş** (maç sayfası): bahis sitenizin oranı. Değer listesinde öncelik bundadır.
- **iddaa** (`app/Odds/IddaaBulletin.php`): iddaa.com bülten sayfasının okuduğu açık veri. Türkiye saatiyle 12.20, 15.20, 16.50, 18.20, 21.21 ve 22.22'de, ayrıca maça 30 dakika kala (son okuma maçtan en çok 45 dakika önceyse gerek kalmaz). Zamanlayıcı 15 dakikada bir çalıştığı için okuma en çok 15 dakika gecikir. Önümüzdeki 24 saatte maç yoksa istek gitmez. Hiç okunmadıysa saat beklenmez. Belgeli ve resmi bir API değildir, haber verilmeden değişebilir ya da kapanabilir.
  - Bir okuma en çok üç istektir. Giriş, çerez veya tarayıcı taklidi yoktur. Hata olursa bir saat, istek reddedilirse (401, 403, 429) 24 saat beklenir.
  - Karşılıklı gol (market 2_89) buradan, elle ya da OddsPapi'den (Pinnacle, bkz. [Oran Laboratuvarı](ORAN_LABORATUVARI.md)) gelir. The Odds API'de her maç ayrı istek ve kredi ister, bu yüzden oradan alınmaz. `Decision::WATCHED` içindedir: gösterilir, önerilmez, sanal kasa oynamaz.
  - Standart oran (`wodd`) saklanır, Kral Oran (`odd`) saklanmaz. 1.00 olan ve kapalı oyunlar atlanır.
  - Adlar Türkçe olduğu için, aynı ligde ve en çok 3 saat farkla başlayan tek maçta bir takımın adının tutması yeter. Bu maçlar işlem mesajında yazar.
  - 27.12.2026 bülteninde marj ortalaması standart oranda yaklaşık %25, Kral Oran'da %22 idi.
  - Değer listesi, tahmine yazılan oran ve sanal kasa: elle girilen oran, yoksa iddaa. Piyasa ortalaması yalnızca kıyastır. (28.12.2026'dan önceki tahminlerde piyasa ortalaması yazılı olabilir.)
  - "iddaa piyasanın üstünde" listesi: aynı seçenek ve çizgide iddaa oranı piyasa ortalamasından yüksekse; iki oran da en çok 24 saatlik. Piyasaya göre değer = iddaa oranı x marjsız piyasa olasılığı - 1; modeli kullanmaz. Artıda olan varsa liste sayfanın başına geçer ve ana sayfada haber verilir. Sanal kasa bu listeye göre oynamaz.
  - Kapatmak için: `UPDATE data_sources SET is_active = 0 WHERE code = 'iddaa'`.
- **The Odds API** (isteğe bağlı, ücretsiz plan ayda 500 kredi): Pinnacle, 1xBet (`onexbet`) ve piyasa ortalaması saklanır, öteki şirketler tek tek saklanmaz. 1xBet yalnızca kıyastır, ek kredi harcamaz; ortalamanın da içindedir. Borsalar ve en az üç şirketin vermediği çizgiler ortalamaya girmez.
- Maçına 24 saatten az kalan lig sorulur, 8 saatte bir yenilenir. Futbol 2, NBA 3 kredi harcar. Kalan kredi ayın kalan günlerine bölünür; günlük pay dolunca o gün istek gitmez. Ücretli plana geçiş yoktur. Bu kota yüzünden yabancı oranlar sürekli izlenip iddaa okuması onlara bağlanamaz: yalnız NBA'nin saatlik takibi ayda yaklaşık 2.160 kredi ister.
- **Tempobet** (`app/Odds/TempobetReader.php`, göç 017): Veri Kaynakları ekranında kullanıcının adresini verdiği ya da yapıştırdığı lig sayfasından. Kendiliğinden okunmaz. Adres `data_sources.base_url` alanındadır; her basış tek istektir, ret ya da robot koruması görülürse 24 saat durulur, başka adres aranmaz. Genel Kurallar'ın Türkçe metninde (28.12.2026) otomatik okumayı yasaklayan madde yoktu; site Türkçe metin yerine İngilizcesini geçerli sayar, o okunmadı. Futbol, yalnızca maç sonucu. Oran kıyas içindir; `Decision` kullanmaz. Bir saatten eski sayfa ve ondalık olmayan oran reddedilir.
  - Yeni bir kaynak `OddsProvider` arayüzüne uyan bir okuyucu, bir göç ve ekranda bir işlemle eklenir.
- Anahtar `bet-anahtarlar.php` dosyasında durur, kaynağa `x-api-key` başlığıyla gider.
- Maçlar iki takımın adı ve saati birlikte tutarsa eşleşir; eşleşmeyenler Veri Kaynakları'ndaki işlem mesajında yazar.
- Eski oranlar silinmez. Maç başladıktan sonra oran kaydedilmez.

## Hesaplar (`app/Odds/Value.php`)

- Marj = aynı şirketin aynı marketteki 1/oran toplamı - 1. Marketin bütün oranları yoksa hesaplanmaz.
- Piyasa olasılığı = (1/oran)^k; k, marketteki olasılıkların toplamını 1 yapan sayıdır (üs yöntemi). Şirketler düşük ihtimalli seçeneğe daha çok marj koyduğu için, marjı eşit oranda bölmek o seçenekleri olduğundan değerli gösterirdi. 29.12.2026'dan önce sonuçlanan tahminlerin piyasa ölçüleri eski, orantılı yöntemledir ve yeniden hesaplanmaz.
- Piyasa olasılığı önce Pinnacle'dan, yoksa piyasa ortalamasından gelir; çizgi aynı olmalı ve yabancı oran, karşılaştırılan orandan en çok 12 saat eski olmalı. İkisi de yoksa piyasa olasılığı yoktur ve bahis önerilmez ("Kıyas yok"): bir şirketin oranı kendisini doğrulayamaz. Yani öneri için The Odds API anahtarı gerekir.
- Değer (EV) = olasılık x oran + iade olasılığı - 1.
- Temkinli değer, model ile piyasa olasılığının ortalamasını kullanır. Futbol sınavında piyasa modelden isabetliydi.
- Tahmin kaydına, tahminden sonra bilinen ilk iddaa ya da elle yazılan oran yazılır ve değişmez.

## Bahis ve kasa (`app/Services/BetService.php`)

- Bakiye, kasa hareketlerinin toplamıdır. Hareket silinmez; düzeltme yeni hareket olur.
- Bahis kaydedilince tutar düşer, maç sonucu inince kendiliğinden sonuçlanır. Futbolda 90 dakika, NBA'de uzatma dahil skor geçerlidir.
- Yalnızca tekli bahis kaydedilir; kombine kupon yoktur.
- Tutar için sabit birim önerilir. Birim aşılınca ve birim kasanın %2'sini geçince uyarı çıkar.
- ROI, 30 bahisten sonra %95 aralığıyla gösterilir.
