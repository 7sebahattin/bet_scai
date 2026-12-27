# Skor tahmini

Her tahminle birlikte bir skor da kaydedilir (`ScoreService`, tablo `score_predictions`). Eski kayıt değişmez, değişen tahmin yeni kayıt olur; başlamadan önceki son kayıt değerlendirilir.

## Futbol

Dixon-Coles modeli her skorun olasılığını doğrudan hesaplar. Rastgele maç oynatan bir simülasyon aynı sayılara yaklaşır, yalnızca daha yavaş ve oynaktır.

1. Skor olasılıkları, birleşik tahminin 1 / X / 2 ve 2.5 Alt / Üst olasılıklarına uydurulur. Böylece Elo'nun payı skora da yansır.
2. En olası maç sonucunun içindeki en olası skor seçilir. Bütün skorların en olasısı çoğu maçta 1-1'dir ve favoriyle çelişir.

En olası 40 skor olasılıklarıyla saklanır.

## Basketbol

Skor, iki takımın beklenen sayısıdır. Tam tutması yok denecek kadar nadirdir; bu yüzden iki takımın da tahminin 5 sayı yakınında kalması ve ortalama hata ölçülür.

## Geçmiş maçlarda sınav (27.12.2026)

Her maç yalnızca o günden önceki sonuçlarla tahmin edildi.

| Futbol, beş lig | 2024/25 ve 2025/26 (3503 maç) | 2026/27 (751 maç) |
|---|---|---|
| Seçilen skor tam tuttu | %10,9 | %9,6 |
| Modelin beklentisi (iki dönemde de) | %10,9 | %10,7 |
| Hep en sık skoru söylemek | %11,9 | %9,7 |
| Seçilen skorun maç sonucu tuttu | %51,8 | %53,5 |
| Gerçekleşen skorun Log Loss değeri, model | 2,908 | 3,058 |
| Aynısı, geçmişteki skor sıklıkları | 3,036 | 3,198 |

Tek skorun tam tutma oranında model, hep aynı skoru söylemekten iyi değildir; skorlara verdiği olasılıklar ise belirgin biçimde daha iyidir. Bu yüzden ekrandaki karar isabet sayısına değil olasılıklara dayanır. 2024/25 ve 2025/26 model sabitlerinin seçiminde de kullanılmıştı; seçim yöntemi de bu iki dönemde karşılaştırıldı.

| NBA | 2025/26 (1322 maç) | 2026/27 (466 maç) |
|---|---|---|
| Takım başına ortalama hata, model | 9,5 sayı | 9,4 sayı |
| Hep lig ortalaması | 10,4 sayı | 9,8 sayı |
| İki takım da 5 sayı yakınında | %13,0 | %11,4 |

## Bahis için kullanımı

Skor bahsinin oranı ücretsiz kaynağımızda yoktur ve sistem skor bahsi önermez. Karar için önce canlı sonuçlar birikmeli, sonra gerçek skor oranlarıyla karşılaştırılmalıdır.
