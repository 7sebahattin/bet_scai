<?php
declare(strict_types=1);

namespace App\Core;

final class Navigation
{
    /** Yol => [ad, ikon] */
    public const MENU = [
        '/' => ['Dashboard', 'dashboard'],
        '/gunluk-analiz' => ['Günlük Analiz', 'analiz'],
        '/futbol' => ['Futbol', 'futbol'],
        '/basketbol' => ['Basketbol', 'basketbol'],
        '/tahminler' => ['Tahmin Geçmişi', 'tahminler'],
        '/bahisler' => ['Gerçek Bahislerim', 'bahisler'],
        '/kasa' => ['Kasa Yönetimi', 'kasa'],
        '/sanal-kasa' => ['Sanal Kasa', 'sanal'],
        '/laboratuvar' => ['Oran Laboratuvarı', 'veritabani'],
        '/performans' => ['Performans Analizi', 'performans'],
        '/modeller' => ['Model Yönetimi', 'modeller'],
        '/veri-kaynaklari' => ['Veri Kaynakları', 'kaynaklar'],
        '/ayarlar' => ['Ayarlar', 'ayarlar'],
    ];
}
