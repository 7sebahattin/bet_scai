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
        '/performans' => ['Performans Analizi', 'performans'],
        '/modeller' => ['Model Yönetimi', 'modeller'],
        '/veri-kaynaklari' => ['Veri Kaynakları', 'kaynaklar'],
        '/ayarlar' => ['Ayarlar', 'ayarlar'],
    ];

    /** Henüz geliştirilmemiş bölümler: yol => [faz, burada ne olacak] */
    public const PLANNED = [
        '/basketbol' => [4, 'NBA fikstürü, sonuçları ve takım istatistikleri.'],
        '/bahisler' => [5, 'Gerçekten oynadığınız bahislerin kaydı.'],
        '/kasa' => [5, 'Başlangıç kasası, sabit birim tutarı ve kasa hareketleri.'],
        '/performans' => [6, 'Başarı oranı, ROI, Brier Score, Log Loss ve kalibrasyon.'],
        '/modeller' => [6, 'Model sürümleri, test sonuçları ve sürüm onayı.'],
    ];
}
