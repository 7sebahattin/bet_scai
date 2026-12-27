(function () {
  'use strict';
  document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
    button.addEventListener('click', function () {
      var root = document.documentElement;
      var theme = root.dataset.bsTheme === 'dark' ? 'light' : 'dark';
      root.dataset.bsTheme = theme;
      document.cookie = 'tema=' + theme + ';path=/;max-age=31536000;samesite=lax' + (location.protocol === 'https:' ? ';secure' : '');
    });
  });
  // Çift tıklamayla formun iki kez gönderilmesini önler.
  document.addEventListener('submit', function (event) {
    if (event.target.dataset.sent) { event.preventDefault(); return; }
    event.target.dataset.sent = '1';
  });
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form').forEach(function (form) { delete form.dataset.sent; });
  });

  document.querySelectorAll('[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () { select.form.submit(); });
  });

  // Veri güncelleme: dosyalar sunucuyu yormamak için tek tek istenir.
  var start = document.querySelector('[data-sync-start]');
  if (start) {
    var text = document.querySelector('[data-sync-text]');
    var bar = document.querySelector('[data-sync-bar]');
    var wait = function (ms) { return new Promise(function (resolve) { setTimeout(resolve, ms); }); };
    start.addEventListener('click', async function () {
      var items = Array.from(document.querySelectorAll('[data-file][data-due]'));
      var failed = 0;
      var inRow = 0;
      var stopped = false;
      start.disabled = true;
      bar.hidden = false;
      for (var i = 0; i < items.length && !stopped; i++) {
        var item = items[i];
        var result;
        text.textContent = (i + 1) + ' / ' + items.length + ': ' + item.querySelector('strong').textContent;
        try {
          var response = await fetch('/veri-kaynaklari', { method: 'POST', body: new FormData(item.querySelector('form')), headers: { Accept: 'application/json' } });
          result = await response.json();
        } catch (error) {
          result = { ok: false, message: 'Sunucudan yanıt alınamadı. Sayfayı yenileyip tekrar deneyin.', stop: false };
        }
        var line = item.querySelector('[data-file-text]');
        line.textContent = result.message;
        line.className = result.ok ? 'muted' : 'loss';
        if (result.ok) {
          item.removeAttribute('data-due');
          item.querySelector('form').hidden = true;
        }
        failed += result.ok ? 0 : 1;
        inRow = result.ok ? 0 : inRow + 1;
        stopped = result.stop || inRow === 3;
        bar.value = i + 1;
        if (!stopped && i + 1 < items.length) { await wait(700); }
      }
      text.textContent = stopped ? 'Güncelleme durdu: ' + result.message
        : failed ? 'Güncelleme bitti, ' + failed + ' dosya alınamadı. Nedeni listede yazıyor.' : 'Güncelleme bitti. Maçlar Futbol bölümünde.';
      start.hidden = true;
    });
  }
}());
