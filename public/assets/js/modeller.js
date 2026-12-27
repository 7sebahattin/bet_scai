(function () {
  'use strict';
  // Arama küçük adımlarla ilerler; her istek birkaç saniye sürer.
  var panel = document.querySelector('[data-search]');
  if (!panel) { return; }
  var text = panel.querySelector('[data-search-text]');
  var bar = panel.querySelector('progress');
  var wait = function (seconds) { return new Promise(function (resolve) { setTimeout(resolve, seconds * 1000); }); };
  // Durdurma isteği giderken sayfa yenilenmesin.
  var stopped = false;
  document.addEventListener('submit', function () { stopped = true; });
  (async function () {
    var failed = 0;
    while (failed < 4) {
      try {
        var response = await fetch('/modeller/adim', { method: 'POST', body: new URLSearchParams({ _token: panel.dataset.search }), headers: { Accept: 'application/json' } });
        if (!response.ok || response.redirected) { throw new Error('yanıt yok'); }
        var result = await response.json();
        if (stopped) { return; }
        failed = 0;
        if (result.done) { location.reload(); return; }
        if (result.busy) { await wait(5); continue; }
        bar.value = result.progress;
        text.textContent = 'Ayarlar deneniyor: %' + Math.round(result.progress * 100);
      } catch (error) {
        if (stopped) { return; }
        failed++;
        await wait(5 * failed);
      }
    }
    text.textContent = 'Bağlantı kesildi. Sayfayı yenileyince arama kaldığı yerden sürer.';
  }());
}());
