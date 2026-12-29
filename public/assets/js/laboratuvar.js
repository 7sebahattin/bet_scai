(function () {
  'use strict';
  var canvas = document.getElementById('lab-grafigi');
  if (!canvas) { return; }
  var points = JSON.parse(canvas.dataset.points);
  var chart = null;
  var unit = function (value) { return value.toLocaleString('tr-TR', { maximumFractionDigits: 1 }) + ' birim'; };
  var draw = function () {
    var style = getComputedStyle(document.documentElement);
    var color = function (name) { return style.getPropertyValue(name).trim(); };
    var line = function (label, column, tone, dash) {
      return { label: label, data: points.map(function (p) { return p[column]; }), borderColor: color(tone), backgroundColor: color(tone), borderWidth: 2, borderDash: dash, pointRadius: 0, pointHoverRadius: 5, pointHoverBorderColor: color('--panel'), pointHoverBorderWidth: 2 };
    };
    if (chart) { chart.destroy(); }
    chart = new Chart(canvas, {
      type: 'line',
      data: { labels: points.map(function (p) { return p[0]; }), datasets: [line('Gerçekleşen', 1, '--line-1', []), line('Kapanışa göre beklenen', 2, '--line-2', [6, 5])] },
      options: {
        maintainAspectRatio: false, animation: false, interaction: { mode: 'index', intersect: false },
        font: { family: 'Archivo, system-ui, sans-serif' },
        plugins: {
          legend: { align: 'start', labels: { color: color('--bs-body-color'), usePointStyle: true, pointStyle: 'line', pointStyleWidth: 28 } },
          tooltip: { usePointStyle: true, callbacks: { label: function (item) { return item.dataset.label + ': ' + unit(item.parsed.y); }, labelPointStyle: function () { return { pointStyle: 'line', rotation: 0 }; } } }
        },
        scales: {
          x: { grid: { display: false }, border: { color: color('--bs-border-color') }, ticks: { color: color('--muted'), maxRotation: 0, autoSkipPadding: 24, callback: function (value) { return this.getLabelForValue(value).slice(0, 5); } } },
          y: { grid: { color: color('--bs-border-color') }, border: { display: false }, ticks: { color: color('--muted'), maxTicksLimit: 6, callback: function (value) { return value.toLocaleString('tr-TR'); } } }
        }
      }
    });
  };
  draw();
  new MutationObserver(draw).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
}());
