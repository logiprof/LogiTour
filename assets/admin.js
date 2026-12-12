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
      annee: Array.prototype.map.call(form.querySelectorAll('[name="annee[]"]:checked'), function (x) { return x.value; }),
      or: Array.prototype.map.call(form.querySelectorAll('[name="orientations[]"]:checked'), function (i) { return i.value; }),
      maths: form.querySelector('[name="maths"]').checked,
      choix: (form.querySelector('[name="mods_mode"]:checked') || {}).value === 'choix'
    };
  }
  function inBank(m, o) { return (o.annee.indexOf(m.annee) > -1 && o.or.indexOf(m.orientation) > -1) || (o.maths && m.annee === 'all'); }
  // « 1re année », « 1re et 2e années », « 1re, 2e et 3e années »
  function yearsLabel(y) {
    if (y.length < 2) return D.years[y[0] || '1'];
    var s = { '1': '1re', '2': '2e', '3': '3e' }, l = y.map(function (v) { return s[v]; }), last = l.pop();
    return l.join(', ') + ' et ' + last + ' années';
  }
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
  // Répartition des modules choisis sur les 4 couleurs métier : même calcul que cm_auto_colors() en PHP.
  var PRO = ['reception', 'stockage', 'expedition', 'securite'], manual = {};
  function autoColors(mods) {
    var assign = {}, n = {}, alt = {}, codes = [];
    mods.forEach(function (m) { if (PRO.indexOf(m.zone) < 0) return; assign[m.code] = m.zone; n[m.code] = m.n; alt[m.code] = m.zone2 || ''; codes.push(m.code); });
    codes.sort();
    var sum = 0; codes.forEach(function (c) { sum += n[c]; });
    var target = sum / 4, enough = 0.6 * target;
    function count(z) { return codes.filter(function (c) { return assign[c] === z; }).length; }
    function total(z) { var t = 0; codes.forEach(function (c) { if (assign[c] === z) t += n[c]; }); return t; }
    PRO.forEach(function (e) {
      if (count(e)) return;
      var first = true;
      while (true) {
        var donors = codes.filter(function (c) { return assign[c] !== e && count(assign[c]) >= 2; });
        var pref = donors.filter(function (c) { return alt[c] === e; });
        var pool = pref.length ? pref : (first ? donors : []);
        if (!pool.length) break;
        var gap = target - total(e), best = null;
        pool.forEach(function (c) { if (best === null || Math.abs(n[c] - gap) < Math.abs(n[best] - gap)) best = c; });
        assign[best] = e; first = false;
        if (total(e) >= enough) break;
      }
    });
    return assign;
  }
  var zoneOf = {}; D.zones.forEach(function (z) { zoneOf[z.key] = z; });
  function colorMap(o, sel) {
    if (!sel) return null;
    var cnt = {}; D.rows.forEach(function (r) { cnt[r.module] = (cnt[r.module] || 0) + (+r.n); });
    var mods = D.modules.filter(function (m) { return sel[m.code] && inBank(m, o) && PRO.indexOf(m.zone) > -1; }).map(function (m) { return { code: m.code, titre: m.titre, zone: m.zone, zone2: m.zone2, n: cnt[m.code] || 0 }; });
    if (!mods.length) return null;
    var auto = autoColors(mods), map = {};
    mods.forEach(function (m) { map[m.code] = manual[m.code] || auto[m.code]; });
    return { map: map, mods: mods };
  }
  function drawColors(cm) {
    var box = document.getElementById('cm-colors');
    if (!box) return;
    box.hidden = !cm;
    if (!cm) return;
    var tot = {}; PRO.forEach(function (z) { tot[z] = 0; });
    var h = '<div class="cm-colors-head"><b>Couleurs des cases</b><button type="button" class="button-link" data-auto-colors>Répartir automatiquement</button></div><p class="cm-muted" style="margin:0 0 8px">Chaque couleur couvre les modules ci-dessous pour cette partie. Changez-en la couleur au besoin : la légende des plateaux et l’appli suivront.</p><table class="widefat cm-table cm-colors"><tbody>';
    cm.mods.forEach(function (m) {
      var cur = cm.map[m.code]; tot[cur] += m.n;
      h += '<tr><td><strong>' + esc(m.code) + '</strong> ' + esc(m.titre) + '</td><td>' + fmt(m.n) + '</td><td><select name="couleurs[' + esc(m.code) + ']" aria-label="Couleur de ' + esc(m.code) + '">' + PRO.map(function (z) { return '<option value="' + z + '"' + (z === cur ? ' selected' : '') + '>' + esc(zoneOf[z].label) + '</option>'; }).join('') + '</select></td></tr>';
    });
    h += '</tbody></table><div class="cm-color-sum">' + PRO.map(function (z) { return '<span class="' + (tot[z] ? '' : 'empty') + '"><i style="background:' + zoneOf[z].color + '"></i>' + esc(zoneOf[z].label) + ' : ' + (tot[z] ? fmt(tot[z]) + ' questions' : 'vide, pioche dans les autres couleurs') + '</span>'; }).join('') + '</div>';
    box.innerHTML = h;
  }
  function draw() {
    var o = opts();
    drawMods(o);
    var sel = selected(o);
    var cm = colorMap(o, sel);
    drawColors(cm);
    var m = {}; D.zones.forEach(function (z) { m[z.key] = [0, 0, 0, 0, 0]; });
    var modOf = {}; D.modules.forEach(function (x) { modOf[x.code] = x; });
    D.rows.forEach(function (r) {
      var mod = modOf[r.module]; if (!mod || !inBank(mod, o)) return;
      if (sel && !sel[r.module]) return;
      var zz = cm && cm.map[r.module] ? cm.map[r.module] : r.zone;
      if (m[zz]) m[zz][+r.niveau] += +r.n;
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
    if (low) { w.hidden = false; w.textContent = low + ' case' + (low > 1 ? 's ont' : ' a') + ' moins de 6 questions : ' + (sel ? 'une couleur vide pioche dans les autres couleurs, à la même charge.' : 'l’appli y reprendra les questions tirées il y a le plus longtemps, ou proposera une autre charge si la case est vide.'); } else { w.hidden = true; }
    if (!touched) {
      // Titre proposé dans la langue choisie pour la partie.
      var L = (D.tl || {})[(form.querySelector('[name="langue"]:checked') || {}).value || 'fr'];
      var yl = L ? L['y' + (o.annee.length ? o.annee.slice().sort().join('') : '1')] : yearsLabel(o.annee);
      var t = (L ? L.prog : 'Programme de ') + yl + ' · ' + (o.or.length ? o.or : ['tc']).map(function (x) { return L ? L.ors[x] : D.ors[x]; }).join(' + ') + (o.maths ? (L ? L.maths : ' + maths') : '');
      if (sel) { var k = Object.keys(sel); if (k.length && k.length <= 4) t = yl + ' · ' + k.join(', '); }
      titre.value = t;
    }
  }
  form.addEventListener('change', function (e) {
    var t = e.target, k = t.name && t.name.match(/^couleurs\[(.+)\]$/);
    // Au moins une année reste cochée.
    if (t.name === 'annee[]' && !form.querySelector('[name="annee[]"]:checked')) t.checked = true;
    if (k) manual[k[1]] = t.value;
    draw();
  });
  form.addEventListener('click', function (e) {
    if (e.target.closest('[data-auto-colors]')) { manual = {}; draw(); return; }
    var b = e.target.closest('[data-mods]'); if (!b) return;
    form.querySelectorAll('[name="modules[]"]').forEach(function (i) { i.checked = b.getAttribute('data-mods') === 'all'; });
    draw();
  });
  draw();
})();
