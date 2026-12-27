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

  // Veri güncelleme: dosyalar sunucuyu yormamak için tek tek istenir.
  var start = document.querySelector('[data-sync-start]');
  if (start) {
    var text = document.querySelector('[data-sync-text]');
    var bar = document.querySelector('[data-sync-bar]');
    var wait = function (ms) { return new Promise(function (resolve) { setTimeout(resolve, ms); }); };
    start.addEventListener('click', async function () {
      var items = Array.from(document.querySelectorAll('[data-file][data-due]'));
      var failed = 0;
      var inRow = {};
      var blocked = {}; // Yanıt vermeyen kaynak atlanır, diğerleri sürer.
      start.disabled = true;
      bar.hidden = false;
      for (var i = 0; i < items.length; i++) {
        var item = items[i];
        var result;
        var source = item.dataset.source;
        bar.value = i + 1;
        if (blocked[source]) { failed++; continue; }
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
        inRow[source] = result.ok ? 0 : (inRow[source] || 0) + 1;
        blocked[source] = result.stop || inRow[source] === 2;
        if (i + 1 < items.length) { await wait(700); }
      }
      text.textContent = failed ? 'Güncelleme bitti, ' + failed + ' dosya alınamadı. Nedeni listede yazıyor. Bu dosyaları aşağıdan elle yükleyebilirsiniz.' : 'Güncelleme bitti. Maçlar Futbol bölümünde.';
      start.hidden = true;
    });
  }

  // Elle yükleme: seçilen dosyalar tek tek gönderilir.
  var upload = document.querySelector('[data-upload]');
  if (upload) {
    var picker = upload.querySelector('[type=file]');
    picker.multiple = true;
    upload.addEventListener('submit', async function (event) {
      event.preventDefault();
      var list = document.querySelector('[data-upload-list]');
      var button = upload.querySelector('button');
      var files = Array.from(picker.files);
      button.disabled = true;
      list.hidden = false;
      list.textContent = '';
      for (var i = 0; i < files.length; i++) {
        var data = new FormData(upload);
        data.delete('csv');
        data.append('csv', files[i]);
        var answer;
        try {
          answer = await (await fetch('/veri-kaynaklari', { method: 'POST', body: data, headers: { Accept: 'application/json' } })).json();
        } catch (error) {
          answer = { ok: false, message: 'Sunucudan yanıt alınamadı. Sayfayı yenileyip tekrar deneyin.' };
        }
        var row = document.createElement('li');
        var box = document.createElement('div');
        var name = document.createElement('strong');
        var note = document.createElement('span');
        name.textContent = files[i].name;
        note.textContent = answer.message;
        note.className = answer.ok ? 'muted' : 'loss';
        box.append(name, note);
        row.append(box);
        list.append(row);
      }
      picker.value = '';
      button.disabled = false;
    });
  }
}());
