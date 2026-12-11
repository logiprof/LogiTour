/* LogiTour – espace formateur. */
(function () {
  'use strict';
  function qrSvg(text, cell) {
    var q = qrcode(0, 'M'); q.addData(text); q.make();
    return q.createSvgTag({ cellSize: cell || 4, margin: 2, scalable: true });
  }
  document.querySelectorAll('[data-qr]').forEach(function (el) {
    try { el.innerHTML = qrSvg(el.getAttribute('data-qr'), 4); } catch (e) { el.textContent = 'QR indisponible'; }
  });
  var dl = document.querySelector('[data-cm-download]');
  if (dl) dl.addEventListener('click', function () {
    var el = document.querySelector('.cm-qr-big'); if (!el) return;
    var blob = new Blob([el.innerHTML], { type: 'image/svg+xml' });
    var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = el.getAttribute('data-download') || 'qr.svg'; a.click();
  });

  // Aperçu en direct : modules de la banque, questions disponibles et titre des plateaux.
  var dataEl = document.getElementById('cm-mx-data'), form = document.getElementById('cm-create');
  if (!dataEl || !form) return;
  var D = JSON.parse(dataEl.textContent);
  var esc = function (t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  function fmt(n) { return n.toLocaleString('fr-CH'); }
  var titre = document.getElementById('cm-titre'), touched = false;
  titre.addEventListener('input', function () { touched = titre.value.trim() !== ''; });
  function opts() {
    return {
      annee: (form.querySelector('[name="annee"]:checked') || {}).value || '1',
      or: Array.prototype.map.call(form.querySelectorAll('[name="orientations[]"]:checked'), function (i) { return i.value; }),
      maths: form.querySelector('[name="maths"]').checked,
      choix: (form.querySelector('[name="mods_mode"]:checked') || {}).value === 'choix'
    };
  }
  function inBank(m, o) { return (m.annee === o.annee && o.or.indexOf(m.orientation) > -1) || (o.maths && m.annee === 'all'); }
  var checked = {};
  function drawMods(o) {
    var box = document.getElementById('cm-mods'), list = document.getElementById('cm-mods-list');
    box.hidden = !o.choix;
    if (!o.choix) return;
    list.querySelectorAll('input').forEach(function (i) { checked[i.value] = i.checked; });
    var count = {};
    D.rows.forEach(function (r) { count[r.module] = (count[r.module] || 0) + (+r.n); });
    var mods = D.modules.filter(function (m) { return inBank(m, o); });
    list.innerHTML = mods.map(function (m) {
      var on = checked[m.code] !== undefined ? checked[m.code] : true;
      return '<label class="cm-mod"><input type="checkbox" name="modules[]" value="' + esc(m.code) + '"' + (on ? ' checked' : '') + '><b>' + esc(m.code) + '</b><span>' + esc(m.titre) + '</span><em>' + fmt(count[m.code] || 0) + '</em></label>';
    }).join('') || '<p class="cm-muted">Aucun module dans cette banque.</p>';
  }
  function selected(o) {
    if (!o.choix) return null;
    var s = {}; form.querySelectorAll('[name="modules[]"]:checked').forEach(function (i) { s[i.value] = 1; }); return s;
  }
  function draw() {
    var o = opts();
    drawMods(o);
    var sel = selected(o);
    var m = {}; D.zones.forEach(function (z) { m[z.key] = [0, 0, 0, 0, 0]; });
    var modOf = {}; D.modules.forEach(function (x) { modOf[x.code] = x; });
    D.rows.forEach(function (r) {
      var mod = modOf[r.module]; if (!mod || !inBank(mod, o)) return;
      if (sel && !sel[r.module]) return;
      if (m[r.zone]) m[r.zone][+r.niveau] += +r.n;
    });
    var total = 0, low = 0, h = '<table class="cm-matrix"><thead><tr><th>Couleur</th><th>Charge 1</th><th>Charge 2</th><th>Charge 3</th><th>Charge 4</th><th>Total</th></tr></thead><tbody>';
    D.zones.forEach(function (z) {
      if (z.key === 'maths' && !o.maths) return;
      var row = m[z.key], sum = 0;
      h += '<tr><td><span class="cm-sw" style="background:' + z.color + '"></span>' + esc(z.label) + '</td>';
      for (var n = 1; n <= 4; n++) { var v = row[n]; sum += v; if (v < 6) low++; h += '<td class="' + (v < 6 ? 'low' : '') + '">' + fmt(v) + '</td>'; }
      total += sum; h += '<td class="tot">' + fmt(sum) + '</td></tr>';
    });
    h += '</tbody></table>';
    document.getElementById('cm-mx').innerHTML = h;
    document.getElementById('cm-mx-total').textContent = '· ' + fmt(total) + ' questions jouables';
    var w = document.getElementById('cm-mx-warn');
    if (low) { w.hidden = false; w.textContent = low + ' case' + (low > 1 ? 's ont' : ' a') + ' moins de 6 questions : ' + (sel ? 'une couleur vide pioche dans les autres modules choisis, à la même charge.' : 'l’appli y reprendra les questions tirées il y a le plus longtemps, ou proposera une autre charge si la case est vide.'); } else { w.hidden = true; }
    if (!touched) {
      var t = 'Programme de ' + D.years[o.annee] + ' · ' + (o.or.length ? o.or : ['tc']).map(function (x) { return D.ors[x]; }).join(' + ') + (o.maths ? ' + maths' : '');
      if (sel) { var k = Object.keys(sel); if (k.length && k.length <= 4) t = D.years[o.annee] + ' · ' + k.join(', '); }
      titre.value = t;
    }
  }
  form.addEventListener('change', draw);
  form.addEventListener('click', function (e) {
    var b = e.target.closest('[data-mods]'); if (!b) return;
    form.querySelectorAll('[name="modules[]"]').forEach(function (i) { i.checked = b.getAttribute('data-mods') === 'all'; });
    draw();
  });
  draw();
})();
