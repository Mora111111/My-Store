<div class="card finance-toolbar">
  <?php require APP_DIR . '/Views/admin/branch_filter.php'; ?>
  <div id="finance-ranges">
    <?php foreach (['today', '7d', '30d'] as $range): ?>
      <button type="button" class="fin-range<?= $activeRange === $range ? ' active' : '' ?>" data-fin-range="<?= $range ?>" aria-pressed="<?= $activeRange === $range ? 'true' : 'false' ?>"><?= lang('finance_' . $range) ?></button>
    <?php endforeach; ?>
  </div>
  <?php
  $exportUrl = '/admin/export/finance?' . http_build_query(['range' => $activeRange, 'branch_id' => $branchFilter]);
  require APP_DIR . '/Views/admin/export_link.php';
  ?>
</div>

<div class="stats-container" style="margin-bottom:25px;">
  <div class="stat-card">
    <div class="stat-info"><h3><?= lang('kpi_gross') ?></h3><p><span id="kpi-gross"><?= Money::formatNumber(($kpis['gross'] ?? 0)) ?></span> <small style="font-size:14px; color:var(--admin-text-muted);"><?= htmlspecialchars(lang('currency_egp'), ENT_QUOTES, 'UTF-8') ?></small></p><small class="finance-kpi-hint"><?= lang('kpi_gross_hint') ?></small></div>
    <div class="stat-icon"><i class="fa-solid fa-sack-dollar"></i></div>
  </div>
  <div class="stat-card">
    <div class="stat-info"><h3><?= lang('kpi_net') ?></h3><p><span id="kpi-net"><?= Money::formatNumber(($kpis['net'] ?? 0)) ?></span> <small style="font-size:14px; color:var(--admin-text-muted);"><?= htmlspecialchars(lang('currency_egp'), ENT_QUOTES, 'UTF-8') ?></small></p><small class="finance-kpi-hint"><?= lang('kpi_net_hint') ?></small></div>
    <div class="stat-icon"><i class="fa-solid fa-wallet"></i></div>
  </div>
  <div class="stat-card">
    <div class="stat-info"><h3><?= lang('kpi_orders') ?></h3><p id="kpi-orders"><?= (int)($kpis['orders'] ?? 0) ?></p></div>
    <div class="stat-icon"><i class="fa-solid fa-bag-shopping"></i></div>
  </div>
  <div class="stat-card">
    <div class="stat-info"><h3><?= lang('kpi_aov') ?></h3><p><span id="kpi-aov"><?= Money::formatNumber(($kpis['aov'] ?? 0)) ?></span> <small style="font-size:14px; color:var(--admin-text-muted);"><?= htmlspecialchars(lang('currency_egp'), ENT_QUOTES, 'UTF-8') ?></small></p></div>
    <div class="stat-icon"><i class="fa-solid fa-receipt"></i></div>
  </div>
</div>

<div class="fin-grid">
  <div class="card" style="margin-bottom:0;">
    <h2><i class="fa-solid fa-chart-line"></i> <?= lang('chart_trend') ?></h2>
    <div id="fin-line"></div>
  </div>
  <div class="card" style="margin-bottom:0;">
    <h2><i class="fa-solid fa-chart-pie"></i> <?= lang('chart_status') ?></h2>
    <div id="fin-donut" data-total-label="<?= $adminEscape(lang('finance_donut_total')) ?>"></div>
    <div class="fin-legend" id="fin-legend"></div>
  </div>
</div>

<div class="card" id="fin-empty" style="display:none; margin-top:25px; margin-bottom:0; text-align:center; color:var(--admin-text-muted); font-weight:600;">
  <i class="fa-solid fa-inbox" style="font-size:32px; margin-bottom:10px; display:block; opacity:0.5;"></i>
  <?= lang('finance_empty') ?>
</div>

<script>
(function () {
  var palette = ['var(--admin-primary-ink)', 'var(--admin-success)', 'var(--admin-warning)', 'var(--admin-danger)', 'var(--admin-primary)', 'var(--admin-text-muted)'];
  var daily = <?= json_encode($daily ?? [], JSON_UNESCAPED_UNICODE) ?>;
  var donut = <?= json_encode($donut ?? [], JSON_UNESCAPED_UNICODE) ?>;
  var emptyBox = document.getElementById('fin-empty');

  function esc(s) {
    return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
      return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
    });
  }

  function renderLine(rows) {
    var box = document.getElementById('fin-line');
    if (!rows.length) { box.innerHTML = ''; return; }
    var vals = rows.map(function (r) { return parseFloat(r.net) || 0; });
    var max = Math.max.apply(null, vals.concat([1]));
    const width = 600;
    const height = 240;
    const top = 24;
    const bottom = height - 32;
    const right = width - 26;
    const ticks = Array.from({length: 4}, (_, index) => window.formatMoneyNumber(max * (1 - index / 3), 0));
    const measure = document.createElement('canvas').getContext('2d');
    measure.font = '12px monospace';
    const left = Math.ceil(Math.max(...ticks.map(tick => measure.measureText(tick).width))) + 20;
    const step = rows.length > 1 ? (right - left) / (rows.length - 1) : 0;
    const points = vals.map((value, index) => [left + step * index, bottom - value / max * (bottom - top)]);
    const grid = ticks.map(function (tick, index) {
      const y = top + (bottom - top) * index / 3;
      return '<line x1="' + left + '" y1="' + y + '" x2="' + right + '" y2="' + y + '" stroke="var(--admin-border)" />' +
        '<text class="fin-y-tick" x="' + (left - 8) + '" y="' + (y + 4) + '" font-size="12" font-family="monospace" text-anchor="end" fill="var(--admin-text-muted)">' + tick + '</text>';
    }).join('');
    const labels = rows.map(function (row, index) {
      return '<text x="' + points[index][0] + '" y="' + (height - 10) + '" font-size="10" fill="var(--admin-text-muted)" text-anchor="middle">' + esc(String(row.day || '').slice(5)) + '</text>';
    }).join('');
    const trend = points.length === 1
      ? '<circle cx="' + points[0][0] + '" cy="' + points[0][1] + '" r="4" fill="var(--admin-primary-ink)" />'
      : '<polyline points="' + points.join(' ') + '" fill="none" stroke="var(--admin-primary-ink)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />';
    box.innerHTML = '<svg class="fin-chart" direction="ltr" viewBox="0 0 ' + width + ' ' + height + '" role="img">' + grid + trend + labels + '</svg>';
  }

  function renderDonut(rows) {
    var box = document.getElementById('fin-donut');
    var legend = document.getElementById('fin-legend');
    var legend = document.getElementById('fin-legend');
    if (!rows.length) { box.innerHTML = ''; legend.innerHTML = ''; return; }
    var total = 0;
    rows.forEach(function (r) { total += parseInt(r.orders_count, 10) || 0; });
    if (!total) { box.innerHTML = ''; legend.innerHTML = ''; return; }
    var R = 54, C = 2 * Math.PI * R, acc = 0, segs = '', leg = '';
    rows.forEach(function (r, i) {
      var cnt = parseInt(r.orders_count, 10) || 0;
      var frac = cnt / total;
      var color = palette[i % palette.length];
      var dash = (frac * C).toFixed(1);
      var off = (-acc * C).toFixed(1);
      segs += '<circle cx="90" cy="90" r="' + R + '" fill="none" stroke="' + color + '" stroke-width="26" stroke-dasharray="' + dash + ' ' + C.toFixed(1) + '" stroke-dashoffset="' + off + '" transform="rotate(-90 90 90)" />';
      acc += frac;
      leg += '<span class="fin-legend-item"><span class="fin-legend-dot" style="background:' + color + ';"></span>' + esc(r.status) + ' (' + cnt + ')</span>';
    });
    box.innerHTML = '<svg class="fin-chart" viewBox="0 0 180 180" role="img" style="max-width:260px; margin:0 auto;">' + segs +
      '<text x="90" y="86" text-anchor="middle" font-size="26" font-weight="800" fill="var(--admin-text)">' + total + '</text>' +
      '<text x="90" y="106" text-anchor="middle" font-size="11" fill="var(--admin-text-muted)">' + esc(box.dataset.totalLabel) + '</text></svg>';
    legend.innerHTML = leg;
  }

  function paint(payload) {
    var k = payload.kpis || {};
    document.getElementById('kpi-gross').textContent = window.formatMoneyNumber(k.gross ?? 0);
    document.getElementById('kpi-net').textContent = window.formatMoneyNumber(k.net ?? 0);
    document.getElementById('kpi-orders').textContent = parseInt(k.orders, 10) || 0;
    document.getElementById('kpi-aov').textContent = window.formatMoneyNumber(k.aov ?? 0);
    renderLine(payload.daily || []);
    renderDonut(payload.donut || []);
    var has = (payload.daily && payload.daily.length) || (payload.donut && payload.donut.length);
    emptyBox.style.display = has ? 'none' : 'block';
  }

  paint({kpis: <?= json_encode($kpis ?? [], JSON_UNESCAPED_UNICODE) ?>, daily: daily, donut: donut});

  document.querySelectorAll('[data-fin-range]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('[data-fin-range]').forEach(function (button) {
        button.classList.toggle('active', button === btn);
        button.setAttribute('aria-pressed', String(button === btn));
      });
      const range = btn.getAttribute('data-fin-range');
      const filter = document.getElementById('admin-branch-filter');
      const params = new URLSearchParams({range, branch_id: filter?.value || ''});
      const exportLink = document.querySelector('[data-export-link]');
      if (exportLink) exportLink.href = '/admin/export/finance?' + params;
      if (filter) filter.form.elements.range.value = range;
      fetch('/admin/finance/data?' + params, {
        headers: {'X-Requested-With': 'XMLHttpRequest'}
      }).then(function (res) { return res.json(); }).then(paint);
    });
  });
})();
</script>
