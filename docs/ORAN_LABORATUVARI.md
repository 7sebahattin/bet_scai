# Oran Laboratuvarı

Biten maçların geçmiş oranlarıyla yöntem sınavı. Yalnızca gösterir: bahis önermez, sanal kasaları ve bahis kararını etkilemez.

## Kaynak: OddsPapi

- Ücretsiz plan ayda 250 istek verir. `/v4/account` ve `/v4/historical-odds` bu haktan düşmez, ama hak bitince geçmiş oranlar da kapanır. Bu yüzden son 5 istek harcanmaz.
- Anahtar yalnızca adresin içinde (`?apiKey=`) kabul edilir. Adres günlüğe, veritabanına ve hata iletisine yazılmaz; istek kaydına anahtarsız yol gider. Testi `tests/laboratuvar_testi.php` içinde.
- Veri kişisel kullanım içindir, yeniden dağıtılamaz.
- Belgelere göre yazıldı (29.12.2026). Gerçek anahtarla ilk deneme sunucuda yapılır.

| İş | Ne sıklıkta | Haktan düşer mi |
|---|---|---|
| Hesap (kalan hak, izin verilen şirketler) | Günde bir | Hayır |
| Market listesi (2.5 çizgisinin numarası) | Bir kez | 1 istek |
| Lig maç listesi, altı lig | Haftada bir | Lig başına 1 |
| Pinnacle futbol oranları (maç sonucu, 2.5, KG) | 24 saat içinde maçı olan lig, 12 saatte bir | Lig başına 1 |
| Biten maçın geçmiş oranı | Bir kez; arada en az 5 saniye | Hayır |

Günlük pay, kalan hakkın ayın günlerine bölünmesiyle bulunur, en az 10'dur (ilk kurulumun listeleri sığsın diye). Hata veren dosya 6 saat beklenir.

Pinnacle oranları `odds_snapshots` tablosuna `pinnacle` şirketiyle yazılır; The Odds API'den gelenle aynı yere düştüğü için onun yedeğidir. KG `Decision::WATCHED` içinde kalır: gösterilir, önerilmez.

## Arşiv

- Maç listesindeki her maç kendi maçımıza bağlanır (`odds_archive`). Önce tam ad ve kısa ad, sonra aynı saatte tek takım denenir.
- Zamanlayıcı her turda biten maçların geçmişini indirir. Önce bütün maçlarda Pinnacle, 1xBet ve bet365; sonra Tipico, Betano ve Unibet. Hesabın izin vermediği şirket sorulmaz.
- Üç an saklanır (`odds_history`): açılış, maçtan 24 saat önce ve kapanış. Bir andaki oran, marketin bütün seçenekleri o an açıksa alınır. Maça 30 dakikadan fazla kala kapanan marketin kapanış oranı yoktur.
- Kaynağın geçmişi 13 Ocak 2026'da başlar. Futbolda maç sonucu, 2.5 ve KG; NBA'de yalnızca kazanan alınır.
- `ArchiveModel`, her maça o günden önceki sonuçlarla geriye dönük tahmin yazar. Etkin model sürümü değişince yeniden hesaplanır.

## Sınavın kuralları

Ayarlar 1 Ağustos 2026 öncesindeki maçlarla seçilir, karar yalnızca sonraki maçlara göre verilir. En az 100 maç ya da bahis yoksa karar verilmez.

- **Model mi, Pinnacle mı?** İkisinin Log Loss farkı aynı maçlarda ölçülür (`Paired`). Karışımda modelin payı seçim döneminde bulunur, sınavda bir kez denenir.
- **Kurallar.** Maçtan 24 saat önce şirketlerin en yüksek oranı kullanılır, maç başına en çok bir bahis:
  - Pinnacle'dan yüksek oran: oran, Pinnacle'ın o anki paysız oranını geçmeli.
  - Modelimiz de onaylarsa: `Decision` kuralı, oran hem modele hem model ile Pinnacle'ın ortasına göre artıda olmalı.
  - En az avantaj sınırı (%0, 1, 2, 3, 5), seçim döneminde kapanışa göre avantajı en yüksek olandır.
- **Karar kapanışa göredir.** Kazanılan para birkaç yüz bahiste şansla dalgalanır. Alınan oranın Pinnacle kapanışına göre değeri çok daha erken konuşur. %95 aralığın alt ucu sıfırın üstündeyse kural geçer, üst ucu sıfırın altındaysa "işe yaramıyor" denir.
- **Vergi** tutarın %5,3'ü sayılır (Almanya'daki oran).

## Bilinen sınırlar

- Modelin 1.0 sabitleri 2024/25 ve 2025/26 maçlarıyla seçildi. Bu yüzden model seçim döneminde olduğundan iyi görünür ve karışımda payı fazla çıkabilir. Sınav dönemi (2026/27) 1.0 için temizdir; öğrenmeyle gelen yeni sürümler bu maçların bir kısmını görmüş olabilir.
- Geçmişteki oranla o tutarda bahis kabul edilip edilmeyeceği bilinmez. Şirketler sürekli kazanan hesapların sınırını düşürür.
- Dört market ve iki kural birlikte bakılınca birinin şansla geçme ihtimali artar. Geçen bir kural önce sanal kasada denenmelidir.
