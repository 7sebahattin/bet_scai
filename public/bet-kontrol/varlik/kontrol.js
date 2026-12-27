(function () {
  'use strict';
  var kok = document.documentElement;
  function sakla(deger) { try { localStorage.setItem('bet-tema', deger); } catch (hata) { /* gizli pencere */ } }
  var kayitli = null;
  try { kayitli = localStorage.getItem('bet-tema'); } catch (hata) { /* gizli pencere */ }
  if (kayitli === 'acik' || kayitli === 'koyu') { kok.dataset.tema = kayitli; }
  document.getElementById('tema').addEventListener('click', function () {
    kok.dataset.tema = kok.dataset.tema === 'koyu' ? 'acik' : 'koyu';
    sakla(kok.dataset.tema);
  });

  var rapor = document.getElementById('rapor');
  var kopyala = document.getElementById('kopyala');
  if (kopyala) {
    kopyala.addEventListener('click', function () {
      function bitti() {
        kopyala.textContent = 'Rapor kopyalandı';
        setTimeout(function () { kopyala.textContent = 'Raporu kopyala'; }, 2500);
      }
      function elle() { rapor.focus(); rapor.select(); if (document.execCommand('copy')) { bitti(); } }
      if (navigator.clipboard) { navigator.clipboard.writeText(rapor.value).then(bitti, elle); } else { elle(); }
    });
  }

  if (!document.getElementById('htaccess')) { return; }
  function yaz(on, ad, durum, metin) {
    var rozet = document.getElementById(on + '-rozet');
    rozet.className = 'rozet ' + durum;
    rozet.textContent = { gecti: 'Geçti', uyari: 'Uyarı', hata: 'Hata' }[durum];
    document.getElementById(on + '-deger').textContent = metin;
    var sayac = document.querySelector('.skor .' + durum + ' dd');
    sayac.textContent = Number(sayac.textContent) + 1;
    return durum.toUpperCase() + ' - ' + ad + ': ' + metin + '\n';
  }
  function dene(url) {
    return fetch(url, { cache: 'no-store' }).then(function (y) {
      return y.text().then(function (m) { return { kod: y.status, metin: m }; });
    });
  }
  Promise.all([
    dene('test-engelli/gizli.txt').then(function (y) {
      if (y.metin.indexOf('ENGEL-CALISMIYOR') !== -1) { return yaz('engel', 'Klasör gizleme', 'hata', '.htaccess yok sayılıyor, gizli dosya açılıyor'); }
      if (y.kod === 403) { return yaz('engel', 'Klasör gizleme', 'gecti', 'Gizli klasöre erişim engelleniyor'); }
      return yaz('engel', 'Klasör gizleme', 'uyari', 'Beklenmeyen yanıt (HTTP ' + y.kod + '). test-engelli klasörü yüklenmemiş olabilir');
    }).catch(function () { return yaz('engel', 'Klasör gizleme', 'uyari', 'Sınanamadı'); }),
    dene('test-yonlendirme/dene').then(function (y) {
      return y.metin.indexOf('YONLENDIRME-CALISIYOR') !== -1
        ? yaz('yon', 'Adres yönlendirme', 'gecti', 'Çalışıyor')
        : yaz('yon', 'Adres yönlendirme', 'uyari', 'Çalışmıyor (HTTP ' + y.kod + '). Uygulama index.php?sayfa=... adresleriyle çalışabilir');
    }).catch(function () { return yaz('yon', 'Adres yönlendirme', 'uyari', 'Sınanamadı'); })
  ]).then(function (satirlar) { rapor.value += '\n[.htaccess]\n' + satirlar.join(''); });
}());
