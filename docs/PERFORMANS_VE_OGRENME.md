# Performans ve öğrenme

## Tahminlerin ölçülmesi (`ResultService`, `PerformanceService`)

- Başlamasına bir günden az kalan maçlar 3 saatte bir kendiliğinden analiz edilir. Böylece başarı yalnızca seçilen değil, bütün maçlarla ölçülür. Zamanlayıcı kurulu değilse bu, site açıkken olur.
- Maç bitince başlamadan önceki son tahmin sonuçlandırılır. Skor sonradan düzelirse yeniden hesaplanır.
- **Log Loss** = gerçekleşen seçeneğe verilen olasılığın eksi logaritması. **Brier** = bütün seçeneklerde (olasılık - sonuç)² toplamı. İkisinde de düşük iyidir.
- Kıyaslar: geçmiş sonuç oranlarını hep aynı söylemek ve maç öncesi kaydedilen son piyasa oranı (önce Pinnacle, yoksa ortalama).
- 100 maçtan önce yorum yapılmaz. Sonrasında fark, aynı maçlardaki eşli karşılaştırmanın %95 aralığı sıfırı içermiyorsa "iyi" veya "kötü" denir.
- NBA handikap ve toplamda yalnızca piyasanın çizgisi puanlanır; modelin kendi çizgileri hep %50 civarı olduğu için bir şey ölçmez.
- "Değerli görünenler" kâğıt üzerindedir: maç ve market başına en değerli seçeneğe, tahmine yazılmış oranla 1 birim.
- **CLV** yalnızca gerçek bahislerde: alınan oran x son marjsız piyasa olasılığı - 1. Son oran en çok 8 saat eski olabilir.

Gerçek bahislerle tahminler hiçbir hesapta birleştirilmez.

## Yeni sürüm arama (`LearningService`)

1. Seçim: 730 günlük dönem. Her ayar tek tek iki yönde denenir, ortalama hatayı en az 0,0002 azaltan kalır.
2. Sınav: son 120 gün. Seçim bu maçları görmez. Eski ve yeni sürüm aynı maçlarda, her maç yalnızca önceki sonuçlarla tahmin edilerek karşılaştırılır.
3. Sınavda daha kötü çıkan sürüm elenir. Daha iyi çıkan onay bekler; farkın şansla çıkma olasılığı yazılır.
4. Etkin sürümü yalnızca kullanıcı değiştirir ve istediğinde eskisine döner. Eski tahminler değişmez.

- Son aramadan sonra 100 yeni sonuç gelmeden yeniden aranmaz. Yine de sınav dönemleri kısmen örtüşür: sık arama, şansla iyi görünen sürüm bulma olasılığını artırır.
- İş birkaç saniyelik adımlara bölünür (`model_searches`), kaldığı yerden sürer. Adımları açık sayfa veya zamanlayıcı yürütür.

Geliştirme sırasında gerçek sonuçlarla deneme (27.12.2026, uygulamaya kaydedilmedi): futbolda bulunan ayarlar sınavda daha kötü çıktı ve elendi; NBA'de çok küçük, kesin olmayan bir iyileşme bulundu (şansla çıkma olasılığı %81).
