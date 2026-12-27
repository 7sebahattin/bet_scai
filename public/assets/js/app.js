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

  document.querySelectorAll('[data-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
      var field = document.getElementById(button.dataset.copy);
      field.select();
      navigator.clipboard.writeText(field.value).then(function () { button.textContent = 'Kopyalandı'; });
    });
  });

  // Veriler site açıkken kendiliğinden iner. Sunucu her istekte sıradaki dosyayı işler, kalan sayısını döner.
  // Aynı anda tek sekme çalışır; indirilecek bir şey yoksa 10 dakika sonra yeniden bakılır.
  var note = document.querySelector('[data-background-sync]');
  if (note) {
    var panel = document.querySelector('[data-sync]');
    var tab = String(Math.random());
    var sleep = function (seconds) { return new Promise(function (resolve) { setTimeout(resolve, seconds * 1000); }); };
    var read = function (key) { try { return JSON.parse(localStorage.getItem(key)) || {}; } catch (error) { return {}; } };
    var write = function (key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch (error) { /* gizli pencere */ } };
    var show = function (text, done, left) {
      note.hidden = text === '';
      note.textContent = text;
      if (panel && text !== '') {
        panel.querySelector('[data-sync-text]').textContent = text;
        var bar = panel.querySelector('[data-sync-bar]');
        bar.hidden = false;
        bar.max = Math.max(1, done + left);
        bar.value = done;
      }
    };
    var download = async function () {
      var done = 0;
      while (true) {
        write('indiren', { tab: tab, time: Date.now() });
        var response = await fetch('/otomatik', { method: 'POST', body: new URLSearchParams({ _token: note.dataset.backgroundSync }), headers: { Accept: 'application/json' } });
        if (!response.ok || response.redirected) { throw new Error('yanıt yok'); }
        var result = await response.json();
        if (result.done) { break; }
        if (result.wait > 0) {
          for (var seconds = result.wait; seconds > 0; seconds--) {
            show('Kaynağın sınırı için bekleniyor: ' + seconds + ' sn, ' + result.left + ' dosya kaldı', done, result.left);
            if (seconds % 10 === 0) { write('indiren', { tab: tab, time: Date.now() }); }
            await sleep(1);
          }
          continue;
        }
        done++;
        show('Veriler iniyor: ' + result.title + ', ' + result.left + ' dosya kaldı', done, result.left);
      }
      return done;
    };
    (async function () {
      await sleep(panel ? 0 : 2);
      while (true) {
        var active = read('indiren');
        var busy = active.tab !== tab && Date.now() - (active.time || 0) < 45000;
        if (!busy && (panel || Date.now() - (read('denetim').time || 0) > 600000)) {
          try {
            var count = await download();
            write('denetim', { time: Date.now() });
            write('indiren', {});
            show('', 0, 0);
            if (panel && count > 0) { location.reload(); return; }
            panel = null;
          } catch (error) {
            show('', 0, 0);
            write('denetim', { time: Date.now() });
            panel = null;
          }
        }
        await sleep(30);
      }
    }());
  }
}());
