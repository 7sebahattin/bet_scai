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
    if (event.defaultPrevented) { return; }
    if (event.target.dataset.sent) { event.preventDefault(); return; }
    event.target.dataset.sent = '1';
  });
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form').forEach(function (form) { delete form.dataset.sent; });
  });

  document.querySelectorAll('[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () { select.form.submit(); });
  });

  // Veri güncelleme: sunucu her istekte sıradaki dosyayı işler, kalan sayısını döner.
  var sync = document.querySelector('[data-sync]');
  if (sync) {
    sync.addEventListener('submit', async function (event) {
      event.preventDefault();
      var text = document.querySelector('[data-sync-text]');
      var bar = document.querySelector('[data-sync-bar]');
      var errors = document.querySelector('[data-sync-errors]');
      var done = 0;
      var failed = 0;
      var addError = function (message) {
        var row = document.createElement('li');
        row.className = 'loss';
        row.textContent = message;
        errors.append(row);
        errors.hidden = false;
        failed++;
      };
      sync.hidden = true;
      bar.hidden = false;
      text.textContent = 'Başlıyor. Bitene kadar bu sayfayı açık tutun.';
      while (true) {
        var result;
        try {
          var response = await fetch('/veri-kaynaklari', { method: 'POST', body: new FormData(sync), headers: { Accept: 'application/json' } });
          result = await response.json();
        } catch (error) {
          addError('Sunucudan yanıt alınamadı. Sayfayı yenileyip kaldığı yerden sürdürebilirsiniz.');
          break;
        }
        if (result.done) {
          if (!result.ok) { addError(result.message); }
          break;
        }
        if (result.wait > 0) {
          for (var seconds = result.wait; seconds > 0; seconds--) {
            text.textContent = 'Kaynağın dakikalık istek sınırı doldu. ' + seconds + ' saniye sonra kendiliğinden sürecek. (' + done + ' / ' + (done + result.left) + ')';
            await new Promise(function (resolve) { setTimeout(resolve, 1000); });
          }
          continue;
        }
        done++;
        bar.max = done + result.left;
        bar.value = done;
        text.textContent = result.title + ' (' + done + ' / ' + (done + result.left) + ')';
        if (!result.ok) { addError(result.title + ': ' + result.message); }
      }
      if (failed === 0) { location.reload(); return; }
      text.textContent = 'Güncelleme bitti, bazı veriler alınamadı:';
    });
  }
}());
