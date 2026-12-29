# Futbol tahmin modeli 1.0

Kod: `app/Prediction/` (modeller), `app/Services/FootballAnalysis.php` (kayıt), `app/Analytics/FootballBacktest.php` (geçmiş sınavı).

## Nasıl hesaplar?

1. **Gol modeli.** Her takımın hücum ve savunma gücü, ligin geçmiş maçlarından bulunur. Eski maçın ağırlığı 420 günde yarıya iner. Az maçı olan takım lig ortalamasına, lige yeni çıkan takım çıkanların ortalamasına çekilir.
2. **Poisson.** Gol beklentilerinden skor olasılıkları. Yalnızca karşılaştırma için gösterilir (ağırlığı 0), çünkü Dixon-Coles onun düzeltilmiş halidir.
3. **Dixon-Coles.** 0-0, 1-0, 0-1 ve 1-1 skorlarını düzeltir. Güçler düz Poisson ile, düzeltme katsayısı ardından ayrıca bulunur.
4. **Elo.** Güç puanı farkını 1/X/2 olasılığına çevirir. Toplam gol tahmini vermez.
5. **Birleşik.** 1/X/2 = Dixon-Coles ve Elo'nun ortalaması. 2.5 Alt/Üst = Dixon-Coles; gol beklentisi lig ortalamasına yaklaştırılır.

Adil oran = 1 / olasılık. Sakatlık, kadro, xG, kupa maçları ve dinlenme süresi modele girmez. Form, dinlenme ve aralarındaki maçlar bilgi olarak saklanır ve gösterilir.

## Sınav

Sabitler 2024/25 ve 2025/26 maçlarıyla seçildi, sonra donduruldu. 2026/27 yalnızca sınav için kullanıldı. Her maç, yalnızca o günden önceki sonuçlarla tahmin edildi. Değerler Log Loss, düşük olan iyidir (744 ortak maç, 15.08 - 26.12.2026):

| | MS 1/X/2 | 2.5 Alt/Üst |
|---|---|---|
| Geçmiş ortalamayı söylemek | 1,0645 | 0,6832 |
| Poisson | 0,9782 | 0,6704 |
| Dixon-Coles | 0,9781 | 0,6704 |
| Elo | 0,9729 | - |
| **Birleşik** | **0,9735** | **0,6704** |
| Bahis piyasasının kapanış oranları | 0,9616 | 0,6488 |

- Model geçmiş ortalamadan belirgin iyi, piyasadan zayıf. Tek başına kazanç beklenmemeli.
- Bu sınavda Elo tek başına birleşikten çok az iyi çıktı. Ağırlık, sınav sonucuna bakılarak değiştirilmedi.
- Uygulamadaki test kaydı 26.12.2026'nın tamamını içerir (751 maç).

## Kayıt kuralları

- Analiz edilen günün bütün maçları beş seçenekle kaydedilir. Filtreler yalnızca listeyi daraltır.
- Başlamış maça tahmin yazılmaz. Tahmin değişirse yeni kayıt eklenir, eskisi silinmez; ekranlarda ve başarı hesabında başlamadan önceki son tahmin kullanılır.
- Ligde 100'den az sonuç veya takımda 3'ten az maç varsa tahmin üretilmez.
- Güven: takımın 10'dan az maçı varsa ya da eksik sonucu varsa düşük, değilse orta. "Yüksek", canlı tahminler yeterince birikip doğrulanana kadar verilmez.
- Sabitler `model_parameters` tablosundadır. Sürüm 1.0 değiştirilmez; yeni sabitler yeni sürüm olur ve onay ister ([Performans ve öğrenme](PERFORMANS_VE_OGRENME.md)).

## Karşılıklı gol (28.12.2026)

Olasılık, 1 / X / 2 ve 2.5 Alt / Üst tahminine uydurulmuş skor olasılıklarından toplanır (`ScoreMatrix::bothScore`). Her maç yalnızca önceki günlerin sonuçlarıyla tahmin edildi:

| Beş lig | Maç | Model Log Loss | Hep lig ortalaması | Modelin ortalaması | Gerçekleşen |
|---|---|---|---|---|---|
| 2024/25 ve 2025/26 | 3504 | 0,6909 | 0,6882 | %58,1 | %54,6 |
| 2026/27 | 744 | 0,6855 | 0,6861 | %57,8 | %56,6 |

İlk dönemde model lig ortalamasından kötü (fark 0,0027 ± 0,0022), ikincide fark belirsiz (0,0005 ± 0,0049). "KG Var" fazla olası görünüyor. Bu yüzden karara katılmaz; canlı başarısı Performans sayfasında izlenir.

## Pi puanı denemesi (29.12.2026)

Gol farkına dayanan, ev ve deplasman gücünü ayrı tutan Pi puanı denendi. Ayarları 2022/23 ve 2023/24'ün 3578 maçında seçildi, sonra 2024/25'ten 20.09.2026'ya kadar 3743 maçta sınandı (beş lig, 1 / X / 2 Log Loss, düşük olan iyi):

| | Sınav | Bugünkü birleşikten farkı |
|---|---|---|
| Bugünkü birleşik (Dixon-Coles ve Elo) | 0,98655 | - |
| Yalnız Pi | 0,98880 | +0,0022 ± 0,0032 |
| Dixon-Coles, Elo ve Pi eşit | 0,98622 | -0,0003 ± 0,0010 |

Seçimde en iyi çıkan eşit karışımın sınavdaki kazancı şanstan ayırt edilemiyor, bu yüzden modele eklenmedi. Bugünkü sabitler 2024/25 ve 2025/26 ile seçildiği için karşılaştırma bugünkü modelin biraz lehinedir.
