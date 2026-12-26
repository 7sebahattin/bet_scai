<?php
/**
 * BET.SCAI.TR - gizli ayar dosyası ÖRNEĞİ
 *
 * 1) Bu dosyanın adını "bet-ayar.php" yapın.
 * 2) Hostingde web klasörünün DIŞINA (ana dizine, public_html'in yanına) yükleyin.
 * 3) BURAYI_DOLDURUN yazan yerleri hosting panelinde doldurun.
 *
 * Doldurulmuş dosyayı GitHub'a yüklemeyin, kimseyle paylaşmayın.
 * Değerleri tek tırnak içine yazın. Şifrede ' veya \ varsa önüne \ koyun.
 */
return [
    // Kontrol sayfasını açmak için kendi belirleyeceğiniz anahtar.
    // En az 16 karakter olmalı. Veritabanı şifrenizle aynı olmasın.
    'erisim_anahtari' => 'BURAYI_DOLDURUN',

    'veritabani' => [
        // Hosting panelindeki "MySQL sunucusu / MySQL host" değeri.
        'sunucu'    => 'BURAYI_DOLDURUN',
        'port'      => 3306,
        'ad'        => 'derspros_bets',
        'kullanici' => 'derspros_sebahattin',
        'sifre'     => 'BURAYI_DOLDURUN',
    ],
];
