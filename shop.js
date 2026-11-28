// Tienda: catálogo, carrito, pedido y seguimiento
(function () {
  'use strict';
  var CFG = window.CFG, CAT = window.CATALOG;
  function $(i) { return document.getElementById(i); }
  function el(t, c, x) { var n = document.createElement(t); if (c) n.className = c; if (x != null) n.textContent = x; return n; }
  function money(c) { return CFG.currency + ' ' + (c / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function norm(s) { return String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
  function store(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) {} return null; }
  var M = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
  function fmt(s) { var d = new Date(String(s).replace(' ', 'T')); if (isNaN(d)) return s; var h = d.getHours(), m = String(d.getMinutes()).padStart(2, '0'), ap = h >= 12 ? 'pm' : 'am'; h = h % 12 || 12; return d.getDate() + ' de ' + M[d.getMonth()] + ', ' + h + ':' + m + ' ' + ap; }

  var API = window.SHOP_API || {
    order: function (p) { p.token = CFG.token; return fetch('api.php?action=order', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(p) }).then(function (r) { return r.json(); }); },
    status: function (code) { return fetch('api.php?action=status&code=' + encodeURIComponent(code)).then(function (r) { return r.json(); }); },
    catalog: function () { return fetch('api.php?action=catalog').then(function (r) { return r.json(); }); }
  };

  var cart = {}, cat = '', query = '', nodes = {};
  try { cart = JSON.parse(store('cm_cart') || '{}') || {}; } catch (e) { cart = {}; }
  function prod(id) { for (var i = 0; i < CAT.length; i++) if (CAT[i].id === +id) return CAT[i]; return null; }
  function clean() { Object.keys(cart).forEach(function (id) { var p = prod(id); if (!p || p.stock <= 0) delete cart[id]; else if (cart[id] > p.stock) cart[id] = p.stock; }); }
  function save() { store('cm_cart', JSON.stringify(cart)); }
  function totals() {
    var sub = 0, n = 0; Object.keys(cart).forEach(function (id) { var p = prod(id); if (p) { sub += p.price_cents * cart[id]; n += cart[id]; } });
    var fee = (CFG.free_over_cents > 0 && sub >= CFG.free_over_cents) ? 0 : CFG.delivery_cents;
    return { sub: sub, n: n, fee: n ? fee : 0, total: sub + (n ? fee : 0) };
  }
  var toastT;
  function toast(m) { var t = $('s-toast'); t.textContent = m; t.classList.add('o'); clearTimeout(toastT); toastT = setTimeout(function () { t.classList.remove('o'); }, 1800); }

  /* ---------- catálogo ---------- */
  function ph(p, cls) { var d = el('div', cls); if (p.image) { var i = el('img'); i.src = p.image; i.alt = p.name; i.loading = 'lazy'; d.appendChild(i); } else d.appendChild(document.createTextNode(p.emoji || p.name.charAt(0).toUpperCase())); return d; }
  function card(p) {
    var out = p.stock <= 0, low = !out && p.stock <= 5, q = cart[p.id] || 0;
    var c = el('article', 's-card' + (out ? ' o' : ''));
    var f = ph(p, 's-ph'); if (out) f.appendChild(el('span', 's-out', 'Agotado')); else if (low) f.appendChild(el('span', 's-low', 'Quedan ' + p.stock));
    c.appendChild(f);
    var b = el('div', 's-body'); b.appendChild(el('h3', null, p.name)); if (p.category) b.appendChild(el('small', null, p.category)); b.appendChild(el('div', 's-price', money(p.price_cents)));
    if (out) { var x = el('button', 's-add', 'No disponible'); x.disabled = true; b.appendChild(x); }
    else if (!q) { var a = el('button', 's-add', 'Agregar'); a.onclick = function () { add(p.id, 1, true); }; b.appendChild(a); }
    else {
      var s = el('div', 's-q'), mi = el('button', null, '−'), pl = el('button', null, '+');
      mi.setAttribute('aria-label', 'Quitar uno'); pl.setAttribute('aria-label', 'Agregar uno'); pl.disabled = q >= p.stock;
      mi.onclick = function () { add(p.id, -1); }; pl.onclick = function () { add(p.id, 1); };
      s.appendChild(mi); s.appendChild(el('b', null, q)); s.appendChild(pl); b.appendChild(s);
    }
    c.appendChild(b); return c;
  }
  function refreshCard(id) { var p = prod(id), old = nodes[id]; if (!p || !old || !old.parentNode) return; var n = card(p); old.parentNode.replaceChild(n, old); nodes[id] = n; }
  function renderGrid() {
    var g = $('s-grid'); g.innerHTML = ''; nodes = {}; var qn = norm(query), shown = 0;
    CAT.forEach(function (p) {
      if (cat && p.category !== cat) return; if (qn && norm(p.name + ' ' + p.category).indexOf(qn) < 0) return;
      var n = card(p); nodes[p.id] = n; g.appendChild(n); shown++;
    });
    if (!shown) g.appendChild(el('p', 's-empty', CAT.length ? 'No encontramos productos con esa búsqueda.' : 'Pronto tendremos productos aquí.'));
  }
  function renderChips() {
    var box = $('s-chips'); box.innerHTML = ''; var cats = []; CAT.forEach(function (p) { if (p.category && cats.indexOf(p.category) < 0) cats.push(p.category); });
    ['Todo'].concat(cats).forEach(function (c) { var v = c === 'Todo' ? '' : c, b = el('button', 's-chip', c); b.type = 'button'; b.setAttribute('aria-pressed', String(cat === v)); b.onclick = function () { cat = v; renderChips(); renderGrid(); }; box.appendChild(b); });
  }
  $('s-q').addEventListener('input', function (e) { query = e.target.value; renderGrid(); });

  /* ---------- carrito ---------- */
  function badge() {
    var t = totals(); ['s-cnt', 's-cnt2'].forEach(function (i) { var c = $(i); if (c.textContent !== String(t.n)) { c.textContent = t.n; c.classList.remove('s-bump'); void c.offsetWidth; c.classList.add('s-bump'); } });
    $('s-tot').textContent = money(t.sub);
  }
  function add(id, n, announce) {
    var p = prod(id); if (!p) return; var q = (cart[id] || 0) + n;
    if (q > p.stock) { q = p.stock; toast('Solo quedan ' + p.stock + ' de ' + p.name); }
    if (q <= 0) delete cart[id]; else cart[id] = q;
    save(); refreshCard(id); badge(); if (announce) toast('Agregado: ' + p.name); if (open) renderLines();
  }
  var open = false, ui = {};
  function openDrawer() { open = true; $('s-ov').classList.add('o'); $('s-dr').classList.add('o'); $('s-dr').setAttribute('aria-hidden', 'false'); document.body.style.overflow = 'hidden'; if (!ui.form) buildCart(); renderLines(); $('s-close').focus(); }
  function closeDrawer() { open = false; $('s-ov').classList.remove('o'); $('s-dr').classList.remove('o'); $('s-dr').setAttribute('aria-hidden', 'true'); document.body.style.overflow = ''; }
  function field(label, node) { var l = el('label', null, label); l.appendChild(node); return l; }
  function inp(id, type, ph, val) { var i = el('input'); i.id = id; i.type = type; i.placeholder = ph || ''; i.value = val || ''; return i; }
  function buildCart() {
    var saved = {}; try { saved = JSON.parse(store('cm_cust') || '{}') || {}; } catch (e) {}
    var db = $('s-db'), df = $('s-df'); db.innerHTML = ''; df.innerHTML = '';
    ui.lines = el('div'); ui.sum = el('div', 's-sum'); db.appendChild(ui.lines); db.appendChild(ui.sum);
    var f = el('div', 's-f'); ui.form = f;
    f.appendChild(field('Tu nombre', inp('f-name', 'text', 'Nombre y apellido', saved.name)));
    f.appendChild(field('Teléfono', inp('f-phone', 'tel', '809-000-0000', saved.phone)));
    f.appendChild(field('Dirección de entrega', inp('f-addr', 'text', 'Calle, número, sector', saved.addr)));
    var nt = el('textarea'); nt.id = 'f-notes'; nt.placeholder = 'Ej: sin cebolla, tocar el timbre…'; f.appendChild(field('Notas (opcional)', nt));
    var sel = el('select'); sel.id = 'f-pay'; [['efectivo', 'Efectivo al recibir'], ['transferencia', 'Transferencia'], ['tarjeta', 'Tarjeta al recibir']].forEach(function (o) { var op = el('option', null, o[1]); op.value = o[0]; sel.appendChild(op); });
    f.appendChild(field('Forma de pago', sel));
    var hp = inp('f-web', 'text', '', ''); hp.tabIndex = -1; hp.autocomplete = 'off'; var hl = el('div', 's-hp'); hl.appendChild(hp); f.appendChild(hl);
    ui.err = el('div', 's-err'); ui.err.hidden = true; f.appendChild(ui.err);
    db.appendChild(f);
    ui.btn = el('button', 's-btn y'); ui.btn.type = 'button'; ui.btn.onclick = submit; df.appendChild(ui.btn);
  }
  function renderLines() {
    if (!ui.lines) return; clean(); var ids = Object.keys(cart); ui.lines.innerHTML = ''; ui.sum.innerHTML = '';
    var t = totals();
    if (!ids.length) {
      var e = el('div', 's-ok'); e.appendChild(el('h3', null, 'Tu carrito está vacío')); e.appendChild(el('p', null, 'Agrega productos y aparecerán aquí.'));
      var b = el('button', 's-btn b', 'Ver productos'); b.onclick = function () { closeDrawer(); location.hash = '#productos'; }; e.appendChild(b); ui.lines.appendChild(e);
      ui.form.hidden = true; ui.btn.hidden = true; return;
    }
    ui.form.hidden = false; ui.btn.hidden = false;
    ids.forEach(function (id) {
      var p = prod(id), q = cart[id], r = el('div', 's-li'); r.appendChild(ph(p, 'p'));
      var m = el('div'); m.appendChild(el('h4', null, p.name)); m.appendChild(el('small', null, money(p.price_cents) + ' c/u'));
      var c = el('div', 'm'), mi = el('button', null, '−'), pl = el('button', null, '+'); mi.setAttribute('aria-label', 'Quitar uno'); pl.setAttribute('aria-label', 'Agregar uno'); pl.disabled = q >= p.stock;
      mi.onclick = function () { add(p.id, -1); }; pl.onclick = function () { add(p.id, 1); };
      c.appendChild(mi); c.appendChild(el('b', null, q)); c.appendChild(pl); m.appendChild(c); r.appendChild(m); r.appendChild(el('div', 'r', money(p.price_cents * q))); ui.lines.appendChild(r);
    });
    function row(a, b, c) { var d = el('div', c || ''); d.appendChild(el('span', null, a)); d.appendChild(el('span', null, b)); ui.sum.appendChild(d); }
    row('Productos', money(t.sub)); row('Delivery', t.fee ? money(t.fee) : 'Gratis'); row('Total', money(t.total), 't');
    var below = CFG.min_cents > 0 && t.sub < CFG.min_cents;
    ui.btn.textContent = below ? 'Pedido mínimo ' + money(CFG.min_cents) : 'Enviar pedido · ' + money(t.total); ui.btn.disabled = below;
  }
  function showErr(m) { ui.err.textContent = m; ui.err.hidden = false; ui.err.scrollIntoView({ block: 'nearest' }); }
  function submit() {
    ui.err.hidden = true; var t = totals();
    var v = { customer: $('f-name').value.trim(), phone: $('f-phone').value.trim(), address: $('f-addr').value.trim(), notes: $('f-notes').value.trim(), payment: $('f-pay').value, website: $('f-web').value };
    if (v.customer.length < 2) return showErr('Escribe tu nombre.');
    if (v.phone.replace(/\D/g, '').length < 7) return showErr('Escribe un teléfono válido.');
    if (v.address.length < 5) return showErr('Escribe tu dirección completa.');
    v.items = Object.keys(cart).map(function (id) { return { id: +id, qty: cart[id] }; });
    var lines = Object.keys(cart).map(function (id) { var p = prod(id); return cart[id] + ' x ' + p.name; });
    ui.btn.disabled = true; ui.btn.textContent = 'Enviando…';
    API.order(v).then(function (r) {
      if (!r.ok) { ui.btn.disabled = false; renderLines(); showErr(r.error || 'No se pudo enviar.'); API.catalog().then(sync); return; }
      store('cm_cust', JSON.stringify({ name: v.customer, phone: v.phone, addr: v.address })); store('cm_last', r.code);
      cart = {}; save(); badge(); ui.form = null; API.catalog().then(sync); success(r, lines, t, v);
    }).catch(function () { ui.btn.disabled = false; renderLines(); showErr('Error de conexión. Intenta de nuevo.'); });
  }
  function sync(list) { if (!Array.isArray(list)) return; CAT.length = 0; list.forEach(function (x) { CAT.push(x); }); clean(); save(); badge(); renderChips(); renderGrid(); if (open) renderLines(); }
  function success(r, lines, t, v) {
    var db = $('s-db'), df = $('s-df'); db.innerHTML = ''; df.innerHTML = ''; ui.lines = null;
    var o = el('div', 's-ok'); o.appendChild(el('div', 'big')); o.appendChild(el('h3', null, '¡Pedido enviado!'));
    o.appendChild(el('div', 'code', r.code)); o.appendChild(el('p', null, 'Total: ' + money(r.total_cents)));
    o.appendChild(el('p', null, 'El colmado ya lo recibió. Lo facturan y sale el delivery. Guarda este código para ver el estado.'));
    var s = el('button', 's-btn b', 'Seguir mi pedido'); s.onclick = function () { closeDrawer(); $('s-tc').value = r.code; location.hash = '#seguimiento'; track(r.code); }; o.appendChild(s);
    if (CFG.wa) { var a = el('a', 's-btn y', 'Avisar por WhatsApp'); var msg = 'Hola, hice el pedido ' + r.code + ':\n' + lines.join('\n') + '\nTotal: ' + money(r.total_cents) + '\nDirección: ' + v.address; a.href = 'https://wa.me/' + CFG.wa + '?text=' + encodeURIComponent(msg); a.target = '_blank'; a.rel = 'noopener'; o.appendChild(a); }
    var k = el('button', 's-btn', 'Seguir comprando'); k.style.cssText = 'background:var(--soft);color:var(--ink)'; k.onclick = closeDrawer; o.appendChild(k);
    db.appendChild(o); $('s-tc').value = r.code;
  }
  $('s-open').onclick = openDrawer; $('s-fab').onclick = openDrawer; $('s-close').onclick = closeDrawer; $('s-ov').onclick = closeDrawer;
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && open) closeDrawer(); });

  /* ---------- seguimiento ---------- */
  var STEPS = [['nuevo', 'Recibido', 'Lo estamos preparando'], ['facturado', 'Facturado', 'Tu factura está lista'], ['en_camino', 'En camino', 'El delivery va hacia ti'], ['entregado', 'Entregado', '¡Que lo disfrutes!']];
  var cur = '', timer;
  function render(r) {
    var out = $('s-tout'); out.innerHTML = '';
    if (!r.found) { var n = el('div', 's-tc'); n.appendChild(el('p', 's-err', 'No encontramos ese código. Revisa que esté bien escrito.')); out.appendChild(n); return; }
    var c = el('div', 's-tc'), h = el('div', 'h'), l = el('div'); l.appendChild(el('small', null, 'Pedido')); l.appendChild(el('b', null, r.code)); h.appendChild(l);
    h.appendChild(el('span', 's-pill' + (r.status === 'cancelado' ? ' x' : ''), r.label)); c.appendChild(h);
    if (r.status === 'cancelado') c.appendChild(el('p', 's-note', 'Este pedido fue cancelado. Escríbenos si tienes dudas.'));
    else {
      var idx = STEPS.map(function (s) { return s[0]; }).indexOf(r.status), ul = el('ul', 's-st');
      STEPS.forEach(function (s, i) { var li = el('li', i < idx || idx === 3 ? 'd' : i === idx ? 'c' : ''); li.appendChild(el('i')); li.appendChild(el('b', null, s[1])); li.appendChild(el('small', null, s[0] === 'en_camino' && r.courier && i <= idx ? 'Va con ' + r.courier : s[2])); ul.appendChild(li); });
      c.appendChild(ul);
    }
    var ln = el('div', 's-lines'); r.items.forEach(function (x) { var d = el('div'); d.appendChild(el('span', null, x.qty + ' × ' + x.name)); d.appendChild(el('span', null, money(x.price_cents * x.qty))); ln.appendChild(d); });
    var t = el('div', 't'); t.appendChild(el('span', null, 'Total')); t.appendChild(el('span', null, money(r.total_cents))); ln.appendChild(t); c.appendChild(ln);
    c.appendChild(el('p', 's-note', 'Pedido hecho el ' + fmt(r.created_at) + '. Última actualización: ' + fmt(r.updated_at) + '.'));
    out.appendChild(c);
  }
  function track(code, silent) {
    code = String(code).trim().toUpperCase(); if (!code) return; cur = code; clearTimeout(timer);
    API.status(code).then(function (r) { render(r); if (r.found && r.status !== 'entregado' && r.status !== 'cancelado') timer = setTimeout(function () { if (cur === code) track(code, true); }, 20000); })
      .catch(function () { if (!silent) { var o = $('s-tout'); o.innerHTML = ''; var n = el('div', 's-tc'); n.appendChild(el('p', 's-err', 'Error de conexión.')); o.appendChild(n); } });
  }
  $('s-tf').addEventListener('submit', function (e) { e.preventDefault(); track($('s-tc').value); });
  var last = store('cm_last'); if (last) $('s-tc').value = last;

  clean(); renderChips(); renderGrid(); badge();
  window.__shop = { sync: sync, track: track };
})();
