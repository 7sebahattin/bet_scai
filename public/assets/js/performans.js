(function () {
  'use strict';
  var canvases = document.querySelectorAll('[data-calibration]');
  if (canvases.length === 0) { return; }
  var charts = [];
  var percent = function (value) { return '%' + value.toLocaleString('tr-TR', { maximumFractionDigits: 0 }); };
  var draw = function () {
    var style = getComputedStyle(document.documentElement);
    var color = function (name) { return style.getPropertyValue(name).trim(); };
    charts.forEach(function (chart) { chart.destroy(); });
    charts = Array.from(canvases).map(function (canvas) {
      var points = JSON.parse(canvas.dataset.calibration);
      var most = Math.max.apply(null, points.map(function (p) { return p[2]; }));
      var axis = function (title) {
        return { min: 0, max: 100, grid: { color: color('--bs-border-color') }, border: { display: false }, title: { display: true, text: title, color: color('--muted') }, ticks: { color: color('--muted'), stepSize: 25, callback: percent } };
      };
      return new Chart(canvas, {
        type: 'scatter',
        data: { datasets: [
          { data: points.map(function (p) { return { x: p[0], y: p[1], count: p[2] }; }), backgroundColor: color('--bar-home'), borderColor: color('--panel'), borderWidth: 2, clip: false,
            pointRadius: points.map(function (p) { return 5 + 7 * Math.sqrt(p[2] / most); }), pointHoverRadius: points.map(function (p) { return 7 + 7 * Math.sqrt(p[2] / most); }) },
          { type: 'line', data: [{ x: 0, y: 0 }, { x: 100, y: 100 }], borderColor: color('--muted'), borderWidth: 1.5, borderDash: [6, 5], pointRadius: 0, pointHitRadius: 0 }
        ] },
        options: {
          maintainAspectRatio: false, animation: false, font: { family: 'Archivo, system-ui, sans-serif' },
          plugins: { legend: { display: false }, tooltip: { displayColors: false, filter: function (item) { return item.datasetIndex === 0; }, callbacks: { label: function (item) { return 'Model ' + percent(item.raw.x) + ' dedi, ' + percent(item.raw.y) + ' gerçekleşti (' + item.raw.count + ' tahmin)'; } } } },
          scales: { x: axis('Modelin dediği'), y: axis('Gerçekleşen') }
        }
      });
    });
  };
  draw();
  new MutationObserver(draw).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
}());
