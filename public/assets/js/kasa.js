(function () {
  'use strict';
  var canvas = document.getElementById('kasa-grafigi');
  if (!canvas) { return; }
  var points = JSON.parse(canvas.dataset.points);
  var chart = null;
  var lira = function (value) { return value.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺'; };
  var draw = function () {
    var style = getComputedStyle(document.documentElement);
    var color = function (name) { return style.getPropertyValue(name).trim(); };
    if (chart) { chart.destroy(); }
    chart = new Chart(canvas, {
      type: 'line',
      data: { labels: points.map(function (p) { return p[0]; }), datasets: [{
        data: points.map(function (p) { return p[1]; }), stepped: true, borderWidth: 2, borderColor: color('--bar-home'),
        pointRadius: 0, pointHoverRadius: 5, pointBackgroundColor: color('--bar-home'), pointHoverBorderColor: color('--panel'), pointHoverBorderWidth: 2
      }] },
      options: {
        maintainAspectRatio: false, animation: false, interaction: { mode: 'index', intersect: false },
        font: { family: 'Archivo, system-ui, sans-serif' },
        plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: { label: function (item) { return points[item.dataIndex][2] + ', kasa ' + lira(item.parsed.y); } } } },
        scales: {
          x: { grid: { display: false }, border: { color: color('--bs-border-color') }, ticks: { color: color('--muted'), maxRotation: 0, autoSkipPadding: 24, callback: function (value) { return this.getLabelForValue(value).slice(0, 5); } } },
          y: { grid: { color: color('--bs-border-color') }, border: { display: false }, ticks: { color: color('--muted'), maxTicksLimit: 6, callback: function (value) { return value.toLocaleString('tr-TR') + ' ₺'; } } }
        }
      }
    });
  };
  draw();
  new MutationObserver(draw).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
}());
