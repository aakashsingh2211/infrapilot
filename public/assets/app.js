/* InfraPilot UI behaviour — vanilla JS, no dependencies, CSP-safe (no inline code). */
(function () {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  function svgEl(tag, attrs, style) {
    var el = document.createElementNS(NS, tag);
    Object.keys(attrs || {}).forEach(function (k) { el.setAttribute(k, attrs[k]); });
    Object.keys(style || {}).forEach(function (k) { el.style[k] = style[k]; });
    return el;
  }

  // Theme toggle
  $$('[data-theme-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
      document.documentElement.setAttribute('data-theme', cur);
      try { localStorage.setItem('ip-theme', cur); } catch (e) {}
    });
  });

  // Mobile sidebar
  $$('[data-toggle-sidebar]').forEach(function (b) {
    b.addEventListener('click', function (ev) { ev.stopPropagation(); $('#sidebar').classList.toggle('open'); });
  });
  document.addEventListener('click', function (ev) {
    var sb = $('#sidebar');
    if (sb && sb.classList.contains('open') && !sb.contains(ev.target)) { sb.classList.remove('open'); }
  });

  // Flash dismiss
  $$('[data-dismiss]').forEach(function (b) { b.addEventListener('click', function () { b.parentNode.remove(); }); });

  // Percent bars & fleet bar widths (inline styles are blocked by CSP, so set via CSSOM)
  $$('[data-pct]').forEach(function (el) {
    var v = Math.max(0, Math.min(100, parseFloat(el.getAttribute('data-pct')) || 0));
    requestAnimationFrame(function () { el.style.width = v + '%'; });
  });
  $$('[data-w]').forEach(function (el) { el.style.width = (parseFloat(el.getAttribute('data-w')) || 0) + '%'; });

  // Confirmation dialogs for destructive forms
  var modal = $('#confirm-modal'), pending = null;
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (f.dataset.confirmed === '1' || !modal) { return; }
      ev.preventDefault();
      pending = f;
      $('#confirm-text').textContent = f.getAttribute('data-confirm');
      modal.hidden = false;
      $('[data-confirm-ok]', modal).focus();
    });
  });
  if (modal) {
    $('[data-confirm-cancel]', modal).addEventListener('click', function () { modal.hidden = true; pending = null; });
    $('[data-confirm-ok]', modal).addEventListener('click', function () {
      modal.hidden = true;
      if (pending) { pending.dataset.confirmed = '1'; pending.submit(); }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { modal.hidden = true; pending = null; } });
  }

  // Copy to clipboard
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var target = $(b.getAttribute('data-copy'));
      if (!target) { return; }
      var text = target.textContent;
      var done = function () { var o = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = o; }, 1400); };
      if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done); }
      else { var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove(); done(); }
    });
  });

  // Toggle hidden panels
  $$('[data-open]').forEach(function (b) {
    b.addEventListener('click', function () { var t = $(b.getAttribute('data-open')); if (t) { t.hidden = !t.hidden; } });
  });

  // Print button
  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  // Auto-submit filters
  $$('[data-autosubmit]').forEach(function (el) { el.addEventListener('change', function () { el.form.submit(); }); });

  // Check type form switching
  var typeSel = $('[data-check-type]');
  if (typeSel) {
    var sync = function () {
      $$('[data-for]').forEach(function (fs) {
        var show = fs.getAttribute('data-for').split(' ').indexOf(typeSel.value) !== -1;
        fs.hidden = !show;
        $$('input,select', fs).forEach(function (i) { i.disabled = !show; });
      });
      var tgt = $('[data-check-target]');
      if (tgt) { tgt.placeholder = { http: 'https://intranet.example.com/health', dns: 'www.example.com' }[typeSel.value] || 'Defaults to device IP / hostname'; }
    };
    typeSel.addEventListener('change', sync); sync();
  }

  // ----- Charts -----------------------------------------------------------
  function parseTime(s) { return new Date(s.replace(' ', 'T') + 'Z').getTime(); }
  function fmtTime(ms, span) {
    var d = new Date(ms);
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    return span > 2 * 86400000 ? (d.getMonth() + 1) + '/' + d.getDate() : p(d.getHours()) + ':' + p(d.getMinutes());
  }

  function lineChart(svg) {
    var cfg; try { cfg = JSON.parse(svg.getAttribute('data-chart')); } catch (e) { return; }
    var series = (cfg.series || []).filter(function (s) { return s.points && s.points.length; });
    var box = svg.getBoundingClientRect();
    var W = Math.max(300, box.width), H = Math.max(120, box.height);
    svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
    while (svg.firstChild) { svg.removeChild(svg.firstChild); }
    if (!series.length) {
      var t = svgEl('text', { x: W / 2, y: H / 2, 'text-anchor': 'middle' }); t.textContent = cfg.empty || 'No data yet'; svg.appendChild(t); return;
    }
    var L = 40, R = 10, T = 10, B = 22;
    var xs = [], ys = [];
    series.forEach(function (s) { s.points.forEach(function (p) { xs.push(parseTime(p[0])); if (p[1] !== null) { ys.push(+p[1]); } }); });
    var x0 = Math.min.apply(null, xs), x1 = Math.max.apply(null, xs); if (x1 === x0) { x1 = x0 + 60000; }
    var yMin = cfg.yMin !== undefined ? cfg.yMin : 0;
    var yMax = cfg.yMax !== undefined ? cfg.yMax : Math.max.apply(null, ys.concat([1])) * 1.15;
    if (yMax <= yMin) { yMax = yMin + 1; }
    var sx = function (v) { return L + (v - x0) / (x1 - x0) * (W - L - R); };
    var sy = function (v) { return T + (1 - (v - yMin) / (yMax - yMin)) * (H - T - B); };
    for (var i = 0; i <= 4; i++) {
      var yv = yMin + (yMax - yMin) * i / 4, y = sy(yv);
      svg.appendChild(svgEl('line', { x1: L, x2: W - R, y1: y, y2: y, 'class': 'gridline' }));
      var lab = svgEl('text', { x: L - 6, y: y + 3, 'text-anchor': 'end' }); lab.textContent = Math.round(yv) + (cfg.unit || ''); svg.appendChild(lab);
    }
    for (var j = 0; j <= 4; j++) {
      var xv = x0 + (x1 - x0) * j / 4, xl = svgEl('text', { x: sx(xv), y: H - 6, 'text-anchor': j === 0 ? 'start' : (j === 4 ? 'end' : 'middle') });
      xl.textContent = fmtTime(xv, x1 - x0); svg.appendChild(xl);
    }
    series.forEach(function (s) {
      var d = '', area = '', started = false, lastX = 0;
      s.points.forEach(function (p) {
        if (p[1] === null) { started = false; return; }
        var X = sx(parseTime(p[0])), Y = sy(+p[1]);
        d += (started ? 'L' : 'M') + X.toFixed(1) + ' ' + Y.toFixed(1);
        if (!started && s.fill) { area += 'M' + X.toFixed(1) + ' ' + sy(yMin) + 'L' + X.toFixed(1) + ' ' + Y.toFixed(1); }
        else if (s.fill) { area += 'L' + X.toFixed(1) + ' ' + Y.toFixed(1); }
        lastX = X; started = true;
      });
      if (s.fill && area) {
        area += 'L' + lastX.toFixed(1) + ' ' + sy(yMin) + 'Z';
        svg.appendChild(svgEl('path', { d: area }, { fill: s.color, opacity: '0.12' }));
      }
      svg.appendChild(svgEl('path', { d: d, fill: 'none', 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }, { stroke: s.color }));
      s.points.forEach(function (p) {
        if (p[2] === 'down') { svg.appendChild(svgEl('circle', { cx: sx(parseTime(p[0])), cy: sy(yMin) - 3, r: 3 }, { fill: 'var(--down)' })); }
      });
    });
    // Hover tooltip
    var guide = svgEl('line', { y1: T, y2: H - B, 'class': 'tip' }, { stroke: 'var(--line-2)' }); guide.style.display = 'none'; svg.appendChild(guide);
    var tip = svgEl('text', { y: T + 12, 'class': 'tip' }, { fill: 'var(--text)', fontWeight: '600' }); svg.appendChild(tip);
    svg.addEventListener('mousemove', function (ev) {
      var r = svg.getBoundingClientRect(), mx = (ev.clientX - r.left) * (W / r.width);
      var tx = x0 + (mx - L) / (W - L - R) * (x1 - x0), best = null, bd = Infinity;
      series[0].points.forEach(function (p) { var dd = Math.abs(parseTime(p[0]) - tx); if (dd < bd) { bd = dd; best = p; } });
      if (!best) { return; }
      var X = sx(parseTime(best[0]));
      guide.setAttribute('x1', X); guide.setAttribute('x2', X); guide.style.display = '';
      var parts = series.map(function (s) {
        var m = null; s.points.forEach(function (p) { if (p[0] === best[0]) { m = p; } });
        return s.name + ': ' + (m && m[1] !== null ? (+m[1]).toFixed(1) + (cfg.unit || '') : '—');
      });
      tip.textContent = fmtTime(parseTime(best[0]), 0) + '  ' + parts.join('  ');
      tip.setAttribute('x', Math.min(Math.max(X, L + 4), W - R - 4));
      tip.setAttribute('text-anchor', X > W / 2 ? 'end' : 'start');
    });
    svg.addEventListener('mouseleave', function () { guide.style.display = 'none'; tip.textContent = ''; });
  }

  function donut(svg) {
    var cfg; try { cfg = JSON.parse(svg.getAttribute('data-donut')); } catch (e) { return; }
    var total = cfg.parts.reduce(function (a, p) { return a + p.v; }, 0);
    svg.setAttribute('viewBox', '0 0 120 120');
    var r = 48, c = 2 * Math.PI * r, off = 0;
    svg.appendChild(svgEl('circle', { cx: 60, cy: 60, r: r, fill: 'none', 'stroke-width': 14 }, { stroke: 'var(--line)' }));
    if (total > 0) {
      cfg.parts.forEach(function (p) {
        if (!p.v) { return; }
        var len = p.v / total * c;
        svg.appendChild(svgEl('circle', { cx: 60, cy: 60, r: r, fill: 'none', 'stroke-width': 14, 'stroke-dasharray': len + ' ' + (c - len), 'stroke-dashoffset': -off, transform: 'rotate(-90 60 60)' }, { stroke: p.c }));
        off += len;
      });
    }
    var t = svgEl('text', { x: 60, y: 60, 'text-anchor': 'middle', 'font-size': 24 }); t.textContent = cfg.center; svg.appendChild(t);
    var s = svgEl('text', { x: 60, y: 78, 'text-anchor': 'middle', 'font-size': 10 }, { fill: 'var(--muted)', fontWeight: '500' }); s.textContent = cfg.label || ''; svg.appendChild(s);
  }

  function spark(svg) {
    var pts; try { pts = JSON.parse(svg.getAttribute('data-spark')); } catch (e) { return; }
    svg.setAttribute('viewBox', '0 0 120 28'); svg.setAttribute('preserveAspectRatio', 'none');
    var vals = pts.filter(function (v) { return v !== null; });
    if (vals.length < 2) { return; }
    var max = Math.max.apply(null, vals) || 1, d = '';
    pts.forEach(function (v, i) { if (v === null) { return; } d += (d ? 'L' : 'M') + (i / (pts.length - 1) * 118 + 1).toFixed(1) + ' ' + (26 - v / max * 23).toFixed(1); });
    svg.appendChild(svgEl('path', { d: d, fill: 'none', 'stroke-width': 1.6 }, { stroke: 'var(--accent-2)' }));
  }

  var drawAll = function () { $$('svg[data-chart]').forEach(lineChart); };
  drawAll();
  $$('svg[data-donut]').forEach(donut);
  $$('svg[data-spark]').forEach(spark);
  var rt; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(drawAll, 150); });

  // Dashboard auto-refresh (every 60 s while the tab is visible)
  var auto = $('[data-autorefresh]');
  if (auto) {
    setInterval(function () { if (!document.hidden && !$('.modal:not([hidden])')) { location.reload(); } }, (parseInt(auto.getAttribute('data-autorefresh'), 10) || 60) * 1000);
  }
})();
