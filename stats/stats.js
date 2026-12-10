// Gráficos do painel /stats (SVG puro + Leaflet). Dados em window.STATS.
(function () {
  'use strict';
  var S = window.STATS, NS = 'http://www.w3.org/2000/svg';
  var tip = document.getElementById('tip');
  var nf = new Intl.NumberFormat('pt-BR');
  var regionName = (function () { try { var d = new Intl.DisplayNames(['pt-BR'], { type: 'region' }); return function (c) { try { return d.of(c); } catch (e) { return c; } }; } catch (e) { return function (c) { return c; }; } })();
  var flag = function (c) { return /^[A-Z]{2}$/.test(c) ? String.fromCodePoint.apply(null, c.split('').map(function (x) { return 127397 + x.charCodeAt(0); })) + ' ' : ''; };
  function el(n, a, p) { var e = document.createElementNS(NS, n); for (var k in a) e.setAttribute(k, a[k]); if (p) p.appendChild(e); return e; }
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function showTip(html, ev) {
    tip.innerHTML = html; tip.style.display = 'block';
    var x = ev.clientX + 14, y = ev.clientY + 14, w = tip.offsetWidth, h = tip.offsetHeight;
    if (x + w > innerWidth - 8) x = ev.clientX - w - 14; if (y + h > innerHeight - 8) y = ev.clientY - h - 14;
    tip.style.left = x + 'px'; tip.style.top = y + 'px';
  }
  function hideTip() { tip.style.display = 'none'; }
  function css(v) { return getComputedStyle(document.body).getPropertyValue(v).trim(); }

  var MES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
  var SEM = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
  function label(k, longo) {
    var g = S.g, p = k.split(/[- ]/);
    if (g === 'ano') return k;
    if (g === 'mes') return MES[+p[1] - 1] + (longo || p[1] === '01' ? '/' + p[0] : '');
    if (g === 'hora') return (longo ? p[2] + '/' + p[1] + ' ' : '') + p[3] + 'h';
    var d = new Date(+p[0], +p[1] - 1, +p[2]);
    return (longo ? (g === 'semana' ? 'semana de ' : SEM[d.getDay()] + ', ') : '') + p[2] + '/' + p[1] + (longo ? '/' + p[0] : '');
  }
  function nice(m) { if (m <= 4) return 4; var e = Math.pow(10, Math.floor(Math.log10(m))), f = m / e; return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * e; }

  // ---------- Série temporal: barras = páginas vistas, linha = visitantes ----------
  function serie() {
    var box = document.getElementById('serie'), data = S.serie;
    var W = Math.max(320, box.clientWidth), H = 260, m = { l: 44, r: 10, t: 10, b: 28 };
    var iw = W - m.l - m.r, ih = H - m.t - m.b, n = data.length || 1;
    var max = nice(Math.max(1, Math.max.apply(null, data.map(function (d) { return Math.max(d[1], d[2]); }))));
    var svg = el('svg', { width: W, height: H, viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': 'Páginas vistas e visitantes ao longo do tempo' });
    var y = function (v) { return m.t + ih - v / max * ih; }, bw = iw / n, x = function (i) { return m.l + i * bw + bw / 2; };
    for (var i = 0; i <= 4; i++) {
      var v = max / 4 * i;
      el('line', { x1: m.l, x2: W - m.r, y1: y(v), y2: y(v), stroke: css('--grid'), 'stroke-width': 1 }, svg);
      el('text', { x: m.l - 6, y: y(v) + 4, 'text-anchor': 'end' }, svg).textContent = nf.format(v);
    }
    var gap = Math.min(2, bw * 0.2), barw = Math.max(1, Math.min(bw - gap, 36));
    data.forEach(function (d, i) {
      if (!d[1]) return;
      var h = Math.max(1, ih - (y(d[1]) - m.t)), x0 = x(i) - barw / 2, r = Math.min(4, barw / 2, h);
      el('path', { d: 'M' + x0 + ',' + (m.t + ih) + 'v' + (-(h - r)) + 'q0,' + (-r) + ' ' + r + ',' + (-r) + 'h' + (barw - 2 * r) + 'q' + r + ',0 ' + r + ',' + r + 'v' + (h - r) + 'z', fill: css('--series-1') }, svg);
    });
    var pts = data.map(function (d, i) { return x(i) + ',' + y(d[2]); }).join(' ');
    el('polyline', { points: pts, fill: 'none', stroke: css('--surface-1'), 'stroke-width': 5, 'stroke-linejoin': 'round' }, svg);
    el('polyline', { points: pts, fill: 'none', stroke: css('--series-2'), 'stroke-width': 2, 'stroke-linejoin': 'round' }, svg);
    if (n <= 62) data.forEach(function (d, i) { el('circle', { cx: x(i), cy: y(d[2]), r: 3, fill: css('--series-2'), stroke: css('--surface-1'), 'stroke-width': 1.5 }, svg); });
    var step = Math.ceil(n / Math.max(2, Math.floor(iw / 58)));
    data.forEach(function (d, i) { if (i % step === 0) el('text', { x: x(i), y: H - 8, 'text-anchor': 'middle' }, svg).textContent = label(d[0]); });
    el('line', { x1: m.l, x2: W - m.r, y1: m.t + ih, y2: m.t + ih, stroke: '#bbb' }, svg);
    var cross = el('line', { y1: m.t, y2: m.t + ih, stroke: '#999', 'stroke-dasharray': '3 3', visibility: 'hidden' }, svg);
    var hit = el('rect', { x: m.l, y: m.t, width: iw, height: ih, fill: 'transparent' }, svg);
    hit.addEventListener('mousemove', function (ev) {
      var r = svg.getBoundingClientRect(), i = Math.min(n - 1, Math.max(0, Math.floor((ev.clientX - r.left - m.l) / bw))), d = data[i];
      if (!d) return;
      cross.setAttribute('x1', x(i)); cross.setAttribute('x2', x(i)); cross.setAttribute('visibility', 'visible');
      showTip('<b>' + esc(label(d[0], true)) + '</b><br>Páginas vistas: ' + nf.format(d[1]) + '<br>Visitantes: ' + nf.format(d[2]) + '<br>Visitas: ' + nf.format(d[3]), ev);
    });
    hit.addEventListener('mouseleave', function () { cross.setAttribute('visibility', 'hidden'); hideTip(); });
    box.innerHTML = ''; box.appendChild(svg);
    var t = '<table><tr><th style="text-align:left">Período</th><th>Páginas vistas</th><th>Visitantes</th><th>Visitas</th></tr>';
    data.slice().reverse().forEach(function (d) { t += '<tr><td style="text-align:left">' + esc(label(d[0], true)) + '</td><td>' + nf.format(d[1]) + '</td><td>' + nf.format(d[2]) + '</td><td>' + nf.format(d[3]) + '</td></tr>'; });
    document.getElementById('serieTbl').innerHTML = t + '</table>';
  }

  // ---------- Mapa de calor dia × hora ----------
  function heat() {
    var box = document.getElementById('heat'), cell = 18, gap = 2, l = 34, t = 16;
    var grid = {}, max = 0; S.heat.forEach(function (r) { grid[r.d + '-' + r.hr] = r.n; max = Math.max(max, r.n); });
    var ramp = ['#f3f8fe', '#cce3fd', '#9dc8f7', '#6aabf1', '#338ced', '#2370cd', '#1757ac', '#0e3d7e'];
    var W = l + 24 * (cell + gap), H = t + 7 * (cell + gap) + 4;
    var svg = el('svg', { width: W, height: H, role: 'img', 'aria-label': 'Acessos por dia da semana e hora' });
    for (var hr = 0; hr < 24; hr += 3) el('text', { x: l + hr * (cell + gap) + cell / 2, y: 11, 'text-anchor': 'middle' }, svg).textContent = hr + 'h';
    [1, 2, 3, 4, 5, 6, 0].forEach(function (d, row) {
      el('text', { x: l - 6, y: t + row * (cell + gap) + 13, 'text-anchor': 'end' }, svg).textContent = SEM[d];
      for (var h = 0; h < 24; h++) {
        var v = grid[d + '-' + h] || 0, k = v ? Math.min(ramp.length - 1, 1 + Math.floor(v / max * (ramp.length - 1.001))) : 0;
        var r = el('rect', { x: l + h * (cell + gap), y: t + row * (cell + gap), width: cell, height: cell, rx: 3, fill: ramp[k] }, svg);
        (function (d, h, v) {
          r.addEventListener('mousemove', function (ev) { showTip('<b>' + SEM[d] + ', ' + h + 'h–' + (h + 1) + 'h</b><br>' + nf.format(v) + ' páginas vistas', ev); });
          r.addEventListener('mouseleave', hideTip);
        })(d, h, v);
      }
    });
    box.innerHTML = ''; box.appendChild(svg);
  }

  // ---------- Mapa ----------
  function mapa() {
    var div = document.getElementById('map');
    if (!window.L) { div.innerHTML = '<p class="empty">Mapa indisponível.</p>'; return; }
    var m = L.map(div, { scrollWheelZoom: false }).setView([-15.79, -47.88], 3);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: '© OpenStreetMap' }).addTo(m);
    if (!S.mapa.length) return;
    var max = Math.max.apply(null, S.mapa.map(function (p) { return p.v; })), b = [];
    S.mapa.forEach(function (p) {
      var r = 4 + 18 * Math.sqrt(p.v / max);
      L.circleMarker([p.lat, p.lon], { radius: r, color: '#fff', weight: 2, fillColor: css('--series-1'), fillOpacity: 0.75 })
        .bindTooltip('<b>' + esc(p.city || '?') + '</b>' + (p.region ? ', ' + esc(p.region) : '') + (p.country ? ' — ' + esc(regionName(p.country)) : '') + '<br>' + nf.format(p.v) + ' visitantes · ' + nf.format(p.pv) + ' páginas')
        .addTo(m);
      b.push([p.lat, p.lon]);
    });
    if (b.length > 1) m.fitBounds(b, { padding: [20, 20], maxZoom: 6 }); else m.setView(b[0], 6);
  }

  // ---------- Tabelas por dimensão ----------
  // [chave dos dados, título, campo de filtro, rótulo da coluna de números, subtítulo]
  var TABS = [
    ['path', 'Páginas mais vistas', 'path', 'Vistas', 'Tempo médio = quanto tempo a página ficou visível na tela.'],
    ['canal', 'Canais', 'canal', 'Visitas', 'Como as visitas chegaram ao site.'],
    ['entrada', 'Páginas de entrada', 'path', 'Visitas', 'A primeira página de cada visita.'],
    ['saida', 'Páginas de saída', 'path', 'Visitas', 'A última página antes de sair.'],
    ['ref_host', 'Sites de origem', 'ref_host', 'Visitas', 'Sites e aplicativos que trouxeram visitas.'],
    ['city', 'Cidades', 'city', 'Vistas'], ['region', 'Estados / regiões', 'region', 'Vistas'], ['country', 'Países', 'country', 'Vistas'],
    ['device', 'Aparelhos', 'device', 'Vistas'], ['browser', 'Navegadores', 'browser', 'Vistas'], ['os', 'Sistemas', 'os', 'Vistas'],
    ['screen', 'Largura da tela', null, 'Vistas'], ['lang', 'Idioma do navegador', 'lang', 'Vistas']
  ];
  function tempo(s) { if (s === null || s === undefined || s === '') return '–'; s = Math.round(+s); return s < 60 ? s + 's' : Math.floor(s / 60) + 'm ' + String(s % 60).padStart(2, '0') + 's'; }
  function show(k, v) {
    if (k === 'country' && v !== '(vazio)') return flag(v) + regionName(v);
    if (v === '(vazio)') return 'Não identificado';
    return v;
  }
  function filtro(campo, valor) { var u = new URL(window.QS, location.href); u.searchParams.set('f[' + campo + ']', valor); return u.search; }
  function pagina(r) {
    var t = r.title && r.title !== r.k ? '<span class="pt">' + esc(r.title) + '<small>' + esc(r.k) + '</small></span>' : esc(r.k);
    return t;
  }
  function tabs() {
    var wrap = document.getElementById('tabs');
    TABS.forEach(function (T) {
      var rows = S.tabs[T[0]]; if (!rows) return;
      var sec = document.createElement('section'); sec.className = 'card';
      var isPage = T[2] === 'path', hasDur = T[0] === 'path';
      var max = rows.reduce(function (a, r) { return Math.max(a, +r.pv); }, 0) || 1, total = rows.reduce(function (a, r) { return a + +r.pv; }, 0) || 1;
      var h = '<h2>' + esc(T[1]) + '</h2>' + (T[4] ? '<p class="sub">' + esc(T[4]) + '</p>' : '');
      if (!rows.length) { sec.innerHTML = h + '<p class="empty">Sem dados no período.</p>'; wrap.appendChild(sec); return; }
      h += '<table class="bk"><thead><tr><th></th><th>' + T[3] + '</th><th>%</th><th>Visitantes</th>' + (hasDur ? '<th>Tempo médio</th>' : '') + '</tr></thead><tbody>';
      rows.forEach(function (r, i) {
        var txt = isPage ? pagina(r) : esc(show(T[2] || T[0], r.k)), cell;
        if (T[2]) cell = '<a href="' + esc(filtro(T[2], r.k)) + '" title="Filtrar o relatório por ' + esc(r.title || r.k) + '">' + txt + '</a>';
        else cell = '<span class="t">' + txt + '</span>';
        if (isPage && r.k.charAt(0) === '/') cell += ' <a href="' + esc(r.k) + '" target="_blank" rel="noopener" title="Abrir a página" style="font-size:11px">↗</a>';
        h += '<tr' + (i >= 10 ? ' hidden' : '') + '><td title="' + esc(r.title ? r.title + ' — ' + r.k : r.k) + '"><span class="bar" style="width:' + (r.pv / max * 100).toFixed(1) + '%"></span>' + cell + '</td><td>' + nf.format(r.pv) + '</td><td>' + (r.pv / total * 100).toFixed(1).replace('.', ',') + '</td><td>' + nf.format(r.v) + '</td>' + (hasDur ? '<td>' + tempo(r.dur) + '</td>' : '') + '</tr>';
      });
      h += '</tbody></table>';
      if (rows.length > 10) h += '<button class="more" type="button">Mostrar todos (' + rows.length + ')</button>';
      sec.innerHTML = h;
      var b = sec.querySelector('.more');
      if (b) b.addEventListener('click', function () { sec.querySelectorAll('tr[hidden]').forEach(function (t) { t.hidden = false; }); b.remove(); });
      wrap.appendChild(sec);
    });
  }

  // ---------- Acessos recentes ----------
  function recentes() {
    var box = document.getElementById('recentes'), R = S.recentes;
    if (!R.length) { box.innerHTML = '<p class="empty">Sem acessos no período.</p>'; return; }
    var h = '<table class="rc"><thead><tr><th>Quando</th><th>Página</th><th>Local</th><th>Aparelho</th><th>Origem</th><th>Tempo</th></tr></thead><tbody>';
    R.forEach(function (r, i) {
      var p = r.t.split(/[- :]/), quando = (S.multiDia ? p[2] + '/' + p[1] + ' ' : '') + p[3] + ':' + p[4];
      var local = [r.city, r.region && r.region !== r.city ? r.region : null].filter(Boolean).join(', ') + (r.country && r.country !== 'BR' ? ' ' + flag(r.country).trim() : '');
      h += '<tr' + (i >= 20 ? ' hidden' : '') + (+r.entry ? ' class="nova" title="Início de uma visita"' : '') + '><td>' + quando + '</td><td title="' + esc(r.path) + '"><a href="' + esc(r.path) + '" target="_blank" rel="noopener">' + esc(r.title || r.path) + '</a></td><td>' + esc(local || '–') + '</td><td>' + esc(r.device + ' · ' + r.browser) + '</td><td>' + esc(r.ref_host || 'Direto') + '</td><td>' + tempo(r.dur) + '</td></tr>';
    });
    box.innerHTML = h + '</tbody></table>' + (R.length > 20 ? '<button class="more" type="button">Mostrar mais (' + R.length + ')</button>' : '');
    var b = box.querySelector('.more');
    if (b) b.addEventListener('click', function () { box.querySelectorAll('tr[hidden]').forEach(function (t) { t.hidden = false; }); b.remove(); });
  }

  // ---------- Não contar os próprios acessos (localStorage do domínio) ----------
  var eu = document.getElementById('eu'), NK = window.NOSTATS || 'stats_nostats';
  function euTxt() { var on = localStorage.getItem(NK) === '1'; eu.textContent = on ? '✓ Este navegador não é contado. Clique para voltar a contar.' : 'Não contar os acessos deste navegador'; }
  if (eu) { euTxt(); eu.addEventListener('click', function () { if (localStorage.getItem(NK) === '1') localStorage.removeItem(NK); else localStorage.setItem(NK, '1'); euTxt(); }); }

  serie(); heat(); tabs(); recentes(); mapa();
  var rt; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(serie, 150); });
})();
