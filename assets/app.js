/* LogiTour – appli de tirage (sans dépendance). */
(function () {
  'use strict';
  var CFG = window.CM_CFG || {};
  // Langue de l'appli (fr, de, it) : celle de la partie, choisie par l'enseignant. Textes traduits dans CM_I18N (data/i18n.json).
  var LANG = /^(de|it)$/.test(CFG.lang || '') ? CFG.lang : 'fr';
  var I18N = window.CM_I18N || {};
  function t(s) { var d = LANG !== 'fr' && I18N[s]; return (d && d[LANG]) || s; }
  function tn(n, one, many) { return t(n > 1 ? many : one); }
  // Recharge l'appli dans une autre langue (la session de jeu est gardée).
  function setLang(l, code) {
    var u = new URL(location.href); u.searchParams.set('lang', l);
    if (code) u.searchParams.set('code', code);
    location.replace(u.toString());
  }
  var root = document.getElementById('cm-app');
  var KEY = 'cm_session_v2';
  var LEVEL_BG = { 1: '#d6eadb', 2: '#a7d6b4', 3: '#2fae5f', 4: '#f5c400' };
  var ICONS = {
    reception: '<path d="M12 3v10M8 9l4 4 4-4M4 15v5h16v-5"/>',
    stockage: '<path d="M4 3v18M20 3v18M4 10h16M4 17h16M7 6h4v4H7zM13 13h4v4h-4z"/>',
    expedition: '<path d="M2 6h12v10H2zM14 9h4l4 4v3h-8z"/><circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
    securite: '<path d="M12 3l7 3v5c0 5-3 8-7 10-4-2-7-5-7-10V6z"/><path d="M9 12l2 2 4-4"/>',
    maths: '<path d="M7 4v6M4 7h6M14 7h6M5 15l4 4M9 15l-4 4M14 17h6M17 14.5v.01M17 19.5v.01"/>',
    warn: '<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/>',
    up: '<path d="M12 20V6M6 12l6-6 6 6"/>',
    down: '<path d="M12 4v14M6 12l6 6 6-6"/>',
    bolt: '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
    full: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
    help: '<circle cx="12" cy="12" r="9.5"/><path d="M9.3 9.2a2.8 2.8 0 0 1 5.4 1c0 1.9-2.7 2.4-2.7 4"/><path d="M12 17.6v.01"/>',
    book: '<path d="M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2z"/><path d="M22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z"/>',
    back: '<path d="M15 5l-7 7 7 7"/>',
    close: '<path d="M6 6l12 12M18 6L6 18"/>'
  };
  var S = load() || {};
  var timer = null;
  var wake = null;

  function svg(name, color, w) {
    return '<svg aria-hidden="true" viewBox="0 0 24 24" width="' + (w || 30) + '" height="' + (w || 30) + '" fill="none" stroke="' + (color || '#fff') + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (ICONS[name] || '') + '</svg>';
  }
  function esc(t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function save() { try { sessionStorage.setItem(KEY, JSON.stringify(S)); } catch (e) {} }
  function load() { try { return JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch (e) { return null; } }
  // Partie à modules choisis : chaque couleur couvre les modules choisis par l'enseignant.
  // M101, M102, M103, M109 → « M101–M103, M109 »
  function codesShort(c) {
    c = c.slice().sort(); var out = [], run = [];
    function flush() { if (run.length) out.push(run.length > 2 ? run[0] + '–' + run[run.length - 1] : run.join(', ')); run = []; }
    c.forEach(function (x) {
      var p = run.length ? run[run.length - 1].match(/^(\D*)(\d+)$/) : null, q = x.match(/^(\D*)(\d+)$/);
      if (p && q && p[1] === q[1] && +q[2] === +p[2] + 1) run.push(x); else { flush(); run.push(x); }
    });
    flush(); return out.join(', ');
  }
  function colorNote() {
    var z = (S.zones || []).filter(function (x) { return x.modules; });
    if (!z.length) return '';
    return t('<div class="cm-note"><b>Dans cette partie</b>, ton enseignant a choisi les modules révisés. Chaque couleur en couvre une partie : ') + z.map(function (x) { return '<b>' + esc(x.label) + '</b> ' + (x.modules.length ? esc(codesShort(x.modules)) : t('autres modules')); }).join(' · ') + t('. Les modules sont aussi écrits sous les boutons de couleur et sur le plateau.</div>');
  }
  function zone(k) { return (S.zones || []).filter(function (z) { return z.key === k; })[0] || { label: k, color: '#313a45' }; }

  function api(path, body) {
    body = body || {};
    if (S.token && !body.token) body.token = S.token;
    return fetch(CFG.rest + path, {
      method: t('POST'), headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), credentials: 'omit', cache: 'no-store'
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (d) {
        if (!r.ok) { var e = new Error(d.message || t('Erreur réseau')); e.code = d.code; e.status = r.status; e.data = d.data; throw e; }
        return d;
      });
    });
  }
  function toast(msg) {
    var t = document.createElement('div'); t.className = 'cm-toast'; t.textContent = msg; document.body.appendChild(t);
    setTimeout(function () { t.remove(); }, 2600);
  }
  function fail(e) {
    if (e && (e.status === 401 || e.status === 410)) { S = {}; save(); go('home', { error: e.message }); return; }
    toast(e && e.message ? e.message : t('Connexion impossible, réessaie.'));
  }
  function fullscreen() {
    var d = document.documentElement;
    try { if (!document.fullscreenElement && d.requestFullscreen) d.requestFullscreen({ navigationUI: 'hide' }).catch(function () {}); } catch (e) {}
    keepAwake();
  }
  function keepAwake() {
    try { if ('wakeLock' in navigator && !wake) navigator.wakeLock.request('screen').then(function (w) { wake = w; w.addEventListener('release', function () { wake = null; }); }).catch(function () {}); } catch (e) {}
  }
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible' && S.token) keepAwake(); });

  function head() {
    var p = S.partie || {};
    return '<header class="cm-head"><img src="' + esc(CFG.logo) + '" alt=""><div class="t"><b>' + esc(p.nom || t('Partie ') + (p.code || '')) + '</b><span>' + esc((p.annee_label || '') + ' · ' + (p.orientations || '')) + '</span></div>' +
      t('<span class="tag">Plateau ') + esc(p.table || 1) + '</span>' + helpBtn('#fff') +
      '<button type="button" class="cm-icon-btn" data-a="rules" aria-label="Règles du jeu">' + svg('book', '#fff', 24) + '</button></header>';
  }
  function helpBtn(color) {
    var fresh = !(S.seen || {})[S.screen];
    return '<button type="button" class="cm-icon-btn cm-help-btn' + (fresh ? t(' fresh') : '') + '" data-a="help" aria-label="Aide pour cette étape" aria-haspopup="dialog">' + svg('help', color, 26) + '</button>';
  }

  /* ---------- Aide contextuelle : une bulle par étape ---------- */
  function R() { var r = S.reglages || { minuteur: 30, concertation: 15, fenetre: 45 }; r.duree = r.duree || (S.partie || {}).duree || 45; return r; }
  function left() {
    var p = S.partie || {};
    if (p.restant === null || p.restant === undefined) return null;
    return Math.max(0, p.restant - Math.floor((Date.now() - (S.clockAt || Date.now())) / 1000));
  }
  function clockHtml() {
    var l = left(), d = R().duree;
    if (l === null) return '<div class="cm-clock"><b>' + esc(d) + t(' min</b><span>de jeu. Le chrono démarre au premier tirage.</span></div>');
    if (l > 0) return '<div class="cm-clock' + (l <= 300 ? t(' warn') : '') + '"><b id="cm-left">' + Math.ceil(l / 60) + t(' min</b><span>de jeu restant') + (l <= 300 ? t(' : dernier tour bientôt !') : '') + '</span></div>';
    return t('<div class="cm-clock over" role="status"><b>Temps écoulé</b><span>Le duo le plus avancé gagne. Égalité : une question éclair départage.</span></div>');
  }
  setInterval(function () {
    if (S.screen !== 'colors' || root.querySelector('.cm-help-wrap')) return;
    var el = root.querySelector('.cm-clock'); if (!el) return;
    var fresh = document.createElement('div'); fresh.innerHTML = clockHtml();
    if (fresh.firstChild.outerHTML !== el.outerHTML) el.outerHTML = fresh.firstChild.outerHTML;
  }, 10000);
  var STEPS = [t('Couleur'), t('Charge'), t('Question'), t('Réponse'), t('Verdict')];
  function tips(name) {
    var r = R();
    var T = {
      home: { step: 0, t: t('Bienvenue dans LogiTour'), p: [
        t('Saisis le <b>code à 4 lettres</b> de ton plateau, donné par l’enseignant, ou scanne son QR code.'),
        t('<b>Un seul téléphone par plateau.</b> Le <b>duo lecteur</b>, assis à gauche du duo qui joue, le tient et tire les questions. Il passe de main en main à chaque tour.')],
        tip: t('Les autres téléphones restent rangés. Téléphone déchargé ? Un autre scanne le QR code : la partie reprend où elle en était.') },
      duos: { step: 0, t: t('Qui joue sur ce plateau ?'), p: [
        t('Écris les prénoms de chaque duo, dans l’ordre où vous êtes assis (sens des aiguilles d’une montre).'),
        t('L’appli suit ensuite la case de chaque duo, ses questions et ses réponses justes, et indique à qui c’est le tour.')],
        tip: t('Si vous changez de téléphone en cours de partie, les duos et leurs cases sont gardés.') },
      colors: { step: 1, t: t('Choisis la couleur de la case'), p: [
        t('L’appli indique <b>le duo dont c’est le tour</b> et entoure la couleur de sa case. Vérifie sur le plateau, puis touche la couleur.'),
        t('Case jaune hachurée ? Touche <b>Imprévu</b> et lis la carte.'),
        t('Pion au quai d’expédition ? C’est le <b>contrôle final</b> : l’enseignant choisit la couleur, la charge 3 est imposée.')].concat((S.zones || []).some(function (z) { return z.modules; }) ? [t('Sous chaque couleur : les modules qu’elle couvre dans cette partie, choisis par ton enseignant.')] : []),
        tip: t('Changement de téléphone en pleine question ? « Voir la question » la rouvre ici, sans sa réponse.') },
      charge: { step: 2, t: t('Le duo annonce sa charge'), p: [
        t('Le duo actif se concerte <b>') + esc(r.concertation) + t(' secondes</b> au plus, puis annonce sa charge de 1 à 4.'),
        t('Touche la charge annoncée : <b>la question s’affiche aussitôt</b>. Elle ne change plus ensuite.')],
        tip: t('Charge 1 : je connais. 2 : je comprends. 3 : j’applique. 4 : j’analyse et je décide.') },
      question: { step: 3, t: t('Lis la question à voix haute'), p: [
        t('Lis la question') + ((S.partie || {}).qcm ? t(' et les propositions') : '') + t(', <b>sans montrer l’écran</b>.'),
        t('Touche le minuteur : <b>') + esc(r.minuteur) + t(' secondes</b>, une seule réponse, donnée par le porte-parole du duo.'),
        t('Puis touche <b>Voir la réponse</b> : elle ne s’affiche que sur ce téléphone.')],
        tip: t('« Annuler ce tirage » sert seulement si la couleur ou la charge était fausse.') },
      answer: { step: 5, t: t('Donne le verdict'), p: [
        t('Compare la réponse du duo à la bonne réponse et lis l’explication à voix haute.'),
        t('<b>Juste</b> : l’appli avance le pion d’autant de cases que la charge. <b>Faux</b> : surcharge, le pion reste. Puis c’est au duo suivant.')],
        tip: t('Déplace aussi le pion sur le plateau. Réponse douteuse ? L’enseignant tranche.') },
      imprevu: { step: 0, t: t('Lis la carte Imprévu'), p: [
        t('Lis la carte à voix haute, puis touche le bouton du bas : l’appli applique l’effet au duo.'),
        t('Un pion ne recule jamais derrière le Départ, et un imprévu n’en déclenche jamais un second.')],
        tip: t('Ensuite, c’est le tour du duo suivant.') },
      empty: { step: 2, t: t('Pas de question à cette charge'), p: [
        t('Cette couleur n’a aucune question de cette charge dans la banque de la partie.'),
        t('Le duo actif choisit une autre charge parmi celles proposées.')],
        tip: t('Ton enseignant peut choisir d’autres modules ou une autre année.') }
    };
    return T[name];
  }
  function helpHtml(name) {
    var h = tips(name); if (!h) return '';
    var stepper = h.step ? '<ol class="cm-steps" aria-label="Étapes du tour">' + STEPS.map(function (s, i) {
      var n = i + 1, st = n < h.step ? 'done' : (n === h.step ? 'on' : '');
      return '<li class="' + st + '"' + (st === 'on' ? ' aria-current="step"' : '') + '><i>' + n + '</i><span>' + s + '</span></li>';
    }).join('') + '</ol>' : '';
    var eb = h.step ? t('Étape ') + h.step + t(' sur 5') : (name === 'home' ? t('Avant de jouer') : t('Pendant la partie'));
    return '<div class="cm-help-wrap" data-a="help-close"><div class="cm-bubble' + (name === 'home' ? t(' home') : '') + '" role="dialog" aria-modal="true" aria-labelledby="cm-help-t">' +
      '<button type="button" class="cm-bubble-x" data-a="help-close" aria-label="Fermer l’aide">' + svg('close', '#313a45', 22) + '</button>' +
      '<div class="cm-eyebrow">' + eb + '</div><h2 id="cm-help-t">' + h.t + '</h2>' + stepper +
      h.p.map(function (x) { return '<p>' + x + '</p>'; }).join('') +
      '<div class="cm-tip">' + h.tip + '</div>' +
      t('<div class="cm-bubble-actions"><button type="button" class="cm-mini dark" data-a="help-close">Compris</button><button type="button" class="cm-mini" data-a="rules">Toutes les règles</button></div>') +
      (name !== 'home' ? t('<button type="button" class="cm-link" data-a="full" style="align-self:center">Passer en plein écran</button>') : '') +
      '</div></div>';
  }
  function openHelp() {
    S.seen = S.seen || {}; S.seen[S.screen] = 1; save();
    var old = root.querySelector('.cm-help-wrap'); if (old) old.remove();
    var b = root.querySelector('.cm-help-btn'); if (b) { b.classList.remove('fresh'); b.setAttribute('aria-expanded', 'true'); }
    root.insertAdjacentHTML('beforeend', helpHtml(S.screen));
    var x = root.querySelector('.cm-bubble-x'); if (x) x.focus();
  }
  function closeHelp() {
    var w = root.querySelector('.cm-help-wrap'); if (w) w.remove();
    var b = root.querySelector('.cm-help-btn'); if (b) { b.setAttribute('aria-expanded', 'false'); b.focus(); }
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeHelp(); });

  /* ---------- Règles complètes ---------- */
  function rulesHtml() {
    var r = R();
    var lv = [[1, t('Je connais'), t('Nommer, définir'), t('« Qui établit le bon de livraison ? »')], [2, t('Je comprends'), t('Expliquer, comparer'), t('« Différence entre bon de livraison et facture ? »')],
      [3, t('J’applique'), t('Calcul, procédure'), t('« 12 colis annoncés, 11 comptés : que fais-tu ? »')], [4, t('J’analyse et je décide'), t('Plusieurs étapes, une décision'), t('« Trois écarts sur une livraison : lequel traiter d’abord, et pourquoi ? »')]];
    var zones = [['#0b6e70', t('Réception'), t('contrôle des entrées, documents, déchargement')], ['#3d5a80', t('Stockage'), t('emplacements, stocks, inventaire, commissionnement')], ['#b04a34', t('Expédition'), t('emballage, transport, documents d’envoi')], ['#067030', t('Sécurité'), t('santé au travail, engins, environnement')], ['#6d4c9f', t('Maths'), t('calculs professionnels, communs aux 3 années')]];
    function li(n, t, d) { return '<li><i>' + n + '</i><div><b>' + t + '</b><span>' + d + '</span></div></li>'; }
    var sec = [
      ['bref', t('Le jeu en bref'), t('<p>LogiTour se joue <b>en duo</b> : 2 à 4 duos s’affrontent autour d’un plateau qui représente un entrepôt. À chaque tour, le duo dit lui-même à quel point il se sent fort sur la couleur de sa case : c’est sa <b>charge</b>. L’appli lui pose une question de ce niveau.</p>') +
        '<ol class="cm-ol">' + li(1, t('Annonce ta charge'), t('De 1 à 4. Plus tu charges, plus la question est difficile.')) + li(2, t('Réponds en ') + esc(r.minuteur) + ' s', t('Le duo se concerte, un seul joueur répond.')) + li(3, t('Avance… ou surcharge'), t('Juste : tu avances d’autant de cases que ta charge. Faux : tu restes sur place.')) + '</ol>' +
        t('<div class="cm-goal"><b>But du jeu</b><span>Être le premier duo à atteindre le quai d’expédition, puis réussir le contrôle final.</span></div>') +
        t('<div class="cm-facts"><div><b>2 à 4</b>duos par plateau</div><div><b>4 à 8</b>joueurs par plateau</div><div><b>') + esc(r.duree) + t(' min</b>de jeu (réglable)</div><div><b>30</b>cases</div></div>')],
      ['place', t('Mise en place'), t('<ul class="cm-ul"><li><b>Le plateau A3</b> : 30 cases sur 3 allées, du quai de réception (Départ) au quai d’expédition (Arrivée).</li><li><b>Un pion par duo</b> : un aimant, un bouchon, une mini-palette.</li><li><b>Un seul téléphone par plateau</b>, ouvert sur LogiTour avec le QR code du plateau. Les autres téléphones restent rangés. Aucune carte à imprimer.</li><li>Plus de 8 joueurs ? On installe plusieurs plateaux : chacun a son code.</li></ul>') +
        t('<h3>Les couleurs des cases</h3><div class="cm-legend">') + zones.map(function (z) { return '<div><i style="background:' + z[0] + '"></i><b>' + z[1] + '</b><span>' + z[2] + '</span></div>'; }).join('') +
        t('<div><i class="hz"></i><b>Imprévu</b><span>une carte bonus, malus ou mini-défi</span></div></div>') + colorNote() +
        t('<h3>En 4 gestes</h3><ol class="cm-ol">') + li(1, t('Les duos'), t('Formez des duos, puis réunissez 2 à 4 duos autour de chaque plateau.')) + li(2, t('Les pions'), t('Posez-les sur le Départ, au quai de réception.')) + li(3, t('L’appli'), t('Un joueur scanne le QR code du plateau : l’appli rejoint la partie. Sans QR code, on tape le code de 4 lettres imprimé sur le plateau.')) + li(4, t('C’est parti'), t('L’appli demande les prénoms des duos et tire au sort celui qui commence. On joue ensuite dans le sens des aiguilles d’une montre.')) + '</ol>'],
      ['tour', t('Un tour en 5 temps'), t('<div class="cm-roles"><div><b>Le duo actif</b><span>annonce sa charge et répond.</span></div><div><b>Le duo lecteur</b><span>est assis à sa gauche, tient le téléphone et garde la réponse cachée. Le téléphone tourne avec le jeu.</span></div></div>') +
        '<ol class="cm-ol">' + li(1, t('Couleur'), t('Le lecteur touche la couleur de la case du duo actif.')) + li(2, t('Charge'), t('Le duo actif se concerte ') + esc(r.concertation) + t(' secondes, puis annonce sa charge de 1 à 4.')) + li(3, t('Question'), t('Le lecteur touche la charge : l’appli affiche aussitôt une question de ce niveau. Il la lit et lance le minuteur.')) +
        li(4, t('Réponse'), esc(r.minuteur) + t(' secondes, une seule réponse. Dans le duo, le porte-parole change à chaque tour.')) + li(5, t('Verdict'), t('Le lecteur affiche la réponse. Juste : le pion avance d’autant de cases que la charge. Faux : surcharge, le pion reste.')) + '</ol>' +
        t('<p class="cm-note">L’appli suit la case de chaque duo et indique à qui c’est le tour. Aucune question ne revient pendant la partie, et le temps de jeu restant s’affiche sur l’écran des couleurs.</p>') +
        t('<h3>Un seul téléphone</h3><p>On joue avec <b>un seul téléphone par plateau</b> : c’est lui qui tire les questions. Il passe au duo lecteur suivant à chaque tour, et la réponse reste cachée. Les autres téléphones restent rangés.</p><p>Téléphone déchargé ou verrouillé ? Un autre téléphone scanne le QR code du plateau : la partie reprend où elle en était, avec les duos et leurs cases.</p>')],
      ['charge', t('L’échelle de charge'), t('<p>Chaque question de la banque a un seul niveau. Plus la charge est haute, plus la question est difficile… et plus le pion avance si la réponse est juste. Faux : il reste sur place, quelle que soit la charge.</p><div class="cm-scale">') +
        lv.map(function (l) { return '<div><i style="background:' + LEVEL_BG[l[0]] + '">' + l[0] + '</i><div><b>' + l[1] + '</b><span>' + l[2] + '</span><q>' + l[3].replace(/[«»]/g, '').trim() + '</q></div></div>'; }).join('') +
        t('</div><div class="cm-goal"><b>Le bon réflexe</b><span>Charge ce que tu sais vraiment. Bien s’évaluer fait autant gagner que bien répondre.</span></div>')],
      ['imprevus', t('Imprévus'), t('<p>Ton pion s’arrête sur une case jaune hachurée ? Le lecteur touche <b>Imprévu</b> et lit la carte tirée.</p><ul class="cm-ul"><li><b>Bonus</b> : par exemple « Livraison express : avance de 2 cases ».</li><li><b>Malus</b> : par exemple « Chariot en panne : recule de 2 cases ».</li><li><b>Mini-défi</b> : une petite épreuve, réussie elle fait avancer.</li></ul>') +
        t('<p class="cm-note">Un pion ne recule jamais derrière le Départ, et un imprévu n’en déclenche jamais un second.</p>')],
      ['fin', t('Fin de partie'), '<ol class="cm-ol">' + li(1, t('Au quai'), t('Atteins ou dépasse la case 30 : ton pion va au quai d’expédition. Pas besoin de tomber pile.')) + li(2, t('Contrôle final'), t('Au tour suivant : une question de charge 3, dans la couleur choisie par l’enseignant.')) + li(3, t('Victoire'), t('Juste : ton duo gagne. Faux : tu restes au quai et tu retentes au tour suivant.')) + '</ol>' +
        t('<p class="cm-note">Le temps de jeu est écoulé avant ? Le duo le plus avancé gagne. Égalité : une question éclair départage.</p>')],
      ['variantes', t('Variantes'), t('<ul class="cm-ul"><li><b>Rebond</b> : après une réponse fausse, le duo suivant peut tenter la même question pour 1 case.</li><li><b>Partie courte</b> : l’enseignant coche « Partie courte » : tous les pions partent de la case 6. Idéal pour une partie de 30 minutes.</li><li><b>Tour d’essai</b> : un premier tour sans avancer les pions, pour découvrir l’appli.</li></ul>') +
        t('<div class="cm-goal"><b>En cas de doute</b><span>L’enseignant a toujours le dernier mot.</span></div>')]
    ];
    return '<header class="cm-head"><button type="button" class="cm-icon-btn" data-a="rules-back" aria-label="Retour">' + svg('back', '#fff', 24) + t('</button><div class="t"><b>Règles du jeu</b><span>LogiTour · le jeu de révision des logisticien·ne·s CFC</span></div></header>') +
      '<nav class="cm-toc" aria-label="Sommaire">' + sec.map(function (s) { return '<a href="#r-' + s[0] + '" data-a="toc" data-k="' + s[0] + '">' + s[1] + '</a>'; }).join('') + '</nav>' +
      '<main class="cm-body cm-rules">' + sec.map(function (s, i) { return '<section id="r-' + s[0] + '"><h2><i>' + (i + 1) + '</i>' + s[1] + '</h2>' + s[2] + '</section>'; }).join('') +
      (CFG.fiche ? '<a class="cm-rules-link" href="' + esc(CFG.fiche) + '" target="_blank" rel="noopener">' + svg('book', '#067030', 22) + t('<span>Fiche des règles en une page (A4)</span></a>') : '') +
      '<div class="cm-push"><button type="button" class="cm-cta dark" data-a="rules-back">' + (S.token ? t('Retour au jeu') : t('Retour')) + '</button></div></main>';
  }

  /* ---------- Duos, tour et plateau ---------- */
  var CASE_ZONE = { R: 'reception', S: 'stockage', E: 'expedition', X: 'securite', M: 'maths', I: 'imprevu' };
  function duos() { return ((S.jeu || {}).duos) || []; }
  function turnDuo() { var j = S.jeu || {}; return duos().filter(function (d) { return d.id === j.tour; })[0] || null; }
  function duoById(id) { return duos().filter(function (d) { return d.id === id; })[0] || null; }
  function caseZone(pos) {
    var b = (S.reglages || {}).plateau || '';
    if (!pos || pos < 1 || pos > b.length) return '';
    var k = CASE_ZONE[b.charAt(pos - 1)] || '';
    if (k && k !== 'imprevu' && !(S.zones || []).some(function (z) { return z.key === k; })) return '';
    return k;
  }
  function zoneLabel(k) { return k === 'imprevu' ? t('Imprévu') : zone(k).label; }
  function bar(pos) { var a = (S.reglages || {}).arrivee || 30; return '<div class="cm-bar" aria-hidden="true"><i style="width:' + Math.round(100 * Math.min(pos, a) / a) + '%"></i></div>'; }
  function turnCard() {
    var d = turnDuo(); if (!d) return '';
    var k = caseZone(d.position), a = (S.reglages || {}).arrivee || 30;
    var where = d.statut === 'quai' ? t('Au quai d’expédition') : (d.position ? t('Case ') + d.position + ' · ' + esc(zoneLabel(k)) : t('Au Départ · couleur au choix'));
    return '<div class="cm-turn' + (d.statut === 'quai' ? t(' final') : '') + '"><div class="cm-turn-top"><span class="cm-eyebrow">' + (d.statut === 'quai' ? t('Contrôle final pour') : t('Au tour de')) + '</span>' +
      (duos().length > 1 ? t('<button type="button" class="cm-link sm" data-a="pickturn">Changer</button>') : '') + '</div>' +
      '<b class="cm-turn-name">' + esc(d.nom) + '</b><span class="cm-turn-where">' + where + (d.statut !== 'quai' ? ' <em>/ ' + a + '</em>' : '') + '</span>' + bar(d.position) +
      (d.statut === 'quai' ? t('<p class="cm-turn-note">L’enseignant choisit la couleur. Charge 3 imposée : juste, le duo gagne.</p>') : '') + '</div>';
  }
  function scoreList() {
    var j = S.jeu || {}, list = duos().slice().sort(function (a, b) { return a.ordre - b.ordre; });
    return '<div class="cm-duos" aria-label="Duos du plateau">' + list.map(function (d) {
      var st = d.statut === 'gagne' ? t('<span class="cm-badge win">gagnant</span>') : (d.statut === 'quai' ? t('<span class="cm-badge">au quai</span>') : '');
      return '<div class="cm-duo' + (d.id === j.tour ? t(' on') : '') + '"><div class="cm-duo-top"><b>' + esc(d.nom) + '</b>' + st + t('<span class="cm-duo-pos">case ') + d.position + '</span></div>' + bar(d.position) +
        '<span class="cm-duo-stats">' + d.justes + tn(d.justes, ' juste', ' justes') + t(' sur ') + d.questions + tn(d.questions, ' question', ' questions') + '</span></div>';
    }).join('') + '</div>';
  }
  function pendingCard() {
    var p = S.pending; if (!p) return '';
    var z = zone(p.zone), d = duoById(p.duo);
    return t('<div class="cm-pending"><div><span class="cm-eyebrow" style="color:#fff">Question en cours sur ce plateau</span><b>') + esc(z.label) + t(' · charge ') + esc(p.niveau) + (d ? ' · ' + esc(d.nom) : '') + '</b></div>' +
      t('<button type="button" class="cm-mini" data-a="open-pending">Voir la question</button></div>');
  }
  function pickTurnHtml() {
    var j = S.jeu || {};
    return '<div class="cm-help-wrap" data-a="help-close"><div class="cm-bubble" role="dialog" aria-modal="true" aria-labelledby="cm-pick-t"><button type="button" class="cm-bubble-x" data-a="help-close" aria-label="Fermer">' + svg('close', '#313a45', 22) + '</button>' +
      t('<h2 id="cm-pick-t">À quel duo est-ce le tour ?</h2><div class="cm-levels">') + duos().map(function (d) {
        return '<button type="button" class="cm-level" aria-pressed="' + (d.id === j.tour) + '" data-a="setturn" data-id="' + d.id + '"><div class="num" style="background:#eef0eb">' + d.ordre + '</div><div><b>' + esc(d.nom) + t('</b><span>case ') + d.position + '</span></div></button>';
      }).join('') + '</div></div></div>';
  }

  var screens = {
    home: function (o) {
      return '<div class="cm-home-tools">' + helpBtn('#313a45') + '</div><main class="cm-body"><div class="cm-home"><img src="' + esc(CFG.logo) + t('" alt="Logo LogiTour"><div class="cm-brand">Logi<span>Tour</span></div><p class="cm-muted" style="font-size:16px">Annonce ta charge. Livre la bonne réponse.</p></div>') +
        (o && o.error ? '<div class="cm-err" role="alert">' + esc(o.error) + '</div>' : '') +
        t('<form data-a="join" style="display:flex;flex-direction:column;gap:10px"><label class="cm-label" for="cm-code">Code du plateau</label>') +
        '<input id="cm-code" class="cm-code" maxlength="4" autocomplete="off" autocapitalize="characters" spellcheck="false" inputmode="text" value="' + esc(CFG.code || '') + '" required>' +
        t('<p class="cm-muted" style="text-align:center">L’enseignant donne le code au début de la partie.</p><button class="cm-cta" type="submit">Rejoindre la partie</button></form>') +
        '<button type="button" class="cm-rules-link" data-a="rules">' + svg('book', '#067030', 22) + t('<span>Lire les règles du jeu</span></button>') +
        '<nav class="cm-langs" aria-label="Langue · Sprache · Lingua">' + [['fr', 'Français'], ['de', 'Deutsch'], ['it', 'Italiano']].map(function (l) {
          return '<button type="button" data-a="lang" data-l="' + l[0] + '" lang="' + l[0] + '"' + (l[0] === LANG ? ' aria-current="true"' : '') + '>' + l[1] + '</button>';
        }).join('') + '</nav></main>';
    },
    duos: function (o) {
      var cur = duos(), rows = '';
      for (var i = 0; i < 4; i++) {
        rows += t('<label class="cm-duo-in"><span>Duo ') + (i + 1) + (i < 2 ? '' : t(' <em>facultatif</em>')) + '</span><input type="text" name="duo" maxlength="80" autocomplete="off" placeholder="' + esc(t('ex. Léa et Marc')) + '" value="' + esc(cur[i] ? cur[i].nom : '') + '"' + (i < 2 ? t(' required') : '') + '></label>';
      }
      return head() + t('<main class="cm-body"><div><div class="cm-eyebrow">Avant le premier tour</div><h1 class="cm-h">Qui joue sur ce plateau ?</h1></div>') +
        t('<p class="cm-muted" style="font-size:15px">Écrivez les prénoms de chaque duo, dans l’ordre où vous êtes assis. L’appli suivra la case et les réponses de chaque duo.</p>') +
        (o && o.error ? '<div class="cm-err" role="alert">' + esc(o.error) + '</div>' : '') +
        '<form data-a="duos" class="cm-duo-form">' + rows +
        (cur.length ? '' : t('<label class="cm-check-row"><input type="checkbox" name="hasard" checked> Tirer au sort le duo qui commence</label>')) +
        '<button class="cm-cta" type="submit">' + (cur.length ? t('Enregistrer les duos') : t('Commencer la partie')) + '</button></form>' +
        '<div class="cm-push">' + (cur.length ? t('<button type="button" class="cm-link" data-a="back">Retour au jeu</button>') : t('<button type="button" class="cm-link" data-a="noduos">Jouer sans suivre les duos</button>')) + '</div></main>';
    },
    colors: function () {
      var d = turnDuo(), sug = d && d.statut !== 'quai' ? caseZone(d.position) : '';
      var z = (S.zones || []).map(function (z) {
        return '<button type="button" class="cm-zone' + (sug === z.key ? t(' sug') : '') + '" style="background:' + esc(z.color) + '" data-a="zone" data-k="' + esc(z.key) + '">' + svg(z.key) + '<span>' + esc(z.label) + '</span>' + (z.modules ? '<em class="cm-zmods">' + (z.modules.length ? esc(codesShort(z.modules)) : t('autres modules')) + '</em>' : '') + (sug === z.key ? t('<small>sa case</small>') : '') + '</button>';
      }).join('');
      z += '<button type="button" class="cm-imp' + (sug === 'imprevu' ? t(' sug') : '') + '" data-a="imprevu"' + (d && d.statut === 'quai' ? t(' disabled') : '') + '><span>' + svg('warn', '#313a45') + t('Imprévu') + (sug === 'imprevu' ? t('<small>sa case</small>') : '') + '</span></button>';
      var st = S.stats || { recents: 0, justes: 0, faux: 0 }, j = S.jeu || {};
      return head() + '<main class="cm-body">' +
        (j.gagnant ? t('<div class="cm-win" role="status"><b>Victoire du duo « ') + esc(j.gagnant) + t(' » !</b><span>Les autres duos peuvent continuer pour le classement.</span></div>') : '') +
        pendingCard() +
        (d ? turnCard() : t('<div><div class="cm-eyebrow">Au tour du duo suivant</div><h1 class="cm-h">Quelle est la couleur de la case ?</h1></div>')) +
        '<div class="cm-grid">' + z + '</div>' +
        '<div class="cm-push">' + clockHtml() +
        (duos().length ? scoreList() : '<div class="cm-score"><div><b>' + st.justes + t('</b>réponses justes</div><div><b>') + st.faux + '</b>surcharges</div></div>') +
        '<div class="cm-info"><div class="n">' + st.recents + t('</div><p class="cm-muted">questions déjà tirées. Elles ne reviendront pas pendant la partie.</p></div>') +
        '<div class="cm-links"><button type="button" class="cm-link" data-a="editduos">' + (duos().length ? t('Modifier les duos') : t('Suivre les duos')) + t('</button><button type="button" class="cm-link" data-a="quit">Quitter la partie</button></div></div></main>');
    },
    charge: function () {
      var z = zone(S.zone), d = turnDuo();
      var lv = (S.niveaux || []).map(function (l) {
        return '<button type="button" class="cm-level" data-a="level" data-n="' + l.n + '"><div class="num" style="background:' + LEVEL_BG[l.n] + '">' + l.n + '</div><div><b>' + esc(l.label) + '</b><span>' + esc(l.hint) + '</span></div></button>';
      }).join('');
      return head() + '<main class="cm-body"><div class="cm-banner" style="background:' + esc(z.color) + '">' + svg(S.zone) + '<div><small>' + (d ? esc(d.nom) : t('Couleur choisie')) + '</small><b>' + esc(z.label) + t('</b></div><button type="button" data-a="back">Changer</button></div>') +
        t('<h1 class="cm-h">Quelle est ta charge ?</h1><p class="cm-muted">Le duo se concerte ') + esc(R().concertation) + t(' secondes au plus. Touche la charge annoncée : la question s’affiche aussitôt.</p><div class="cm-levels">') + lv + '</div></main>';
    },
    question: function () {
      var d = S.draw || {}, q = d.question || {}, z = zone(d.zone), who = duoById(d.duo);
      var ch = (q.choix || []).map(function (c) { return '<div class="cm-choice"><i>' + esc(c.lettre) + '</i><span>' + esc(c.texte) + '</span></div>'; }).join('');
      var total = R().minuteur || 30;
      return head() + '<main class="cm-body">' + (who ? '<div class="cm-eyebrow">' + (d.final ? t('Contrôle final · ') : t('Question pour ')) + esc(who.nom) + '</div>' : (d.final ? t('<div class="cm-eyebrow">Contrôle final</div>') : '')) +
        '<div class="cm-chips"><span class="cm-chip" style="background:' + esc(z.color) + '">' + esc(z.label) + '</span><span class="cm-chip" style="background:' + LEVEL_BG[d.niveau] + t(';color:#313a45">Charge ') + esc(d.niveau) + '</span>' +
        (d.deja_vue ? t('<span class="cm-seen">Déjà vue</span>') : '') + '<span class="cm-src">' + esc(d.source || '') + '</span></div>' +
        (d.zone_question ? t('<p class="cm-other">Modules choisis : pas de question de cette couleur, en voici une de ') + esc(zone(d.zone_question).label || d.zone_question) + '.</p>' : '') +
        '<p class="cm-q">' + esc(q.texte) + '</p>' + (q.contenu ? '<div class="cm-content">' + q.contenu + '</div>' : '') +
        (q.image ? '<img class="cm-qimg" src="' + esc(q.image) + '" alt="Illustration de la question">' : '') +
        (ch ? '<div class="cm-choices">' + ch + '</div>' : t('<p class="cm-muted">Réponse libre : le porte-parole répond à voix haute.</p>')) +
        timerHtml(total) +
        t('<div class="cm-push"><button type="button" class="cm-cta dark" data-a="answer">Voir la réponse</button><button type="button" class="cm-link" data-a="cancel">Annuler ce tirage</button></div></main>');
    },
    answer: function () {
      var d = S.draw || {}, a = S.answer || {}, z = zone(d.zone), who = duoById(d.duo);
      var has = (a.reponse || []).length, rep = has ? a.reponse.map(esc).join('<br>') : '';
      var juste = d.final ? t('Juste · victoire du duo !') : t('Juste · le duo avance de ') + esc(d.niveau) + tn(d.niveau, ' case', ' cases');
      return head() + '<main class="cm-body"><div class="cm-chips"><span class="cm-chip" style="background:' + esc(z.color) + '">' + esc(z.label) + '</span><span class="cm-chip" style="background:' + LEVEL_BG[d.niveau] + t(';color:#313a45">Charge ') + esc(d.niveau) + '</span></div>' +
        '<p class="cm-muted" style="font-size:15px">' + esc((d.question || {}).texte) + '</p>' +
        (has ? t('<div class="cm-good" role="note"><small>Bonne réponse</small><b>') + rep + '</b></div>' : t('<div class="cm-nogood" role="note"><b>Pas de réponse enregistrée pour cette question</b><span>L’enseignant tranche à partir de l’explication ci-dessous ou du cours.</span></div>')) +
        (a.explication ? t('<div class="cm-card"><b>Explication</b><p>') + esc(a.explication) + '</p></div>' : '') +
        '<div class="cm-push"><p style="margin:0;font-size:14px;font-weight:600;text-align:center">' + (who ? t('Le duo « ') + esc(who.nom) + t(' » a-t-il répondu juste ?') : t('Le duo a-t-il répondu juste ?')) + '</p>' +
        '<button type="button" class="cm-cta green" data-a="verdict" data-v="juste">' + juste + '</button>' +
        t('<button type="button" class="cm-cta outline" data-a="verdict" data-v="faux">Faux · surcharge</button></div></main>');
    },
    imprevu: function () {
      var c = S.card || {};
      var map = { bonus: [t('Bonus'), '#067030', '#ddf0e3', 'up'], malus: [t('Malus'), '#b04a34', '#f7e1dc', 'down'], defi: [t('Mini-défi'), '#3d5a80', '#e1e8f1', 'bolt'] };
      var m = map[c.type] || map.defi, e = Math.abs(+c.effet || 0), cases = e + tn(e, ' case', ' cases');
      var btn = c.type === 'defi'
        ? t('<button type="button" class="cm-cta green" data-a="imp-done" data-r="1">Défi réussi · avance de ') + cases + t('</button><button type="button" class="cm-cta outline" data-a="imp-done" data-r="0">Défi raté</button>')
        : '<button type="button" class="cm-cta" data-a="imp-done" data-r="1">' + (+c.effet < 0 ? t('Reculer de ') : t('Avancer de ')) + cases + '</button>';
      return head() + '<main class="cm-body"><div><div class="cm-eyebrow">' + (c.duo ? t('Pour ') + esc(c.duo) : t('Case jaune hachurée')) + t('</div><h1 class="cm-h">Imprévu !</h1></div><div class="cm-hz"><div><div class="ic" style="background:') + m[1] + '">' + svg(m[3]) + '</div>' +
        '<span class="ty" style="background:' + m[2] + t(';color:') + m[1] + '">' + m[0] + '</span><h2>' + esc(c.titre) + '</h2><p>' + esc(c.texte) + '</p></div></div>' +
        t('<p class="cm-muted" style="text-align:center">Un pion ne recule jamais derrière le Départ.</p><div class="cm-push">') + btn + '</div></main>';
    },
    rules: function () { return rulesHtml(); },
    empty: function (o) {
      var z = zone(S.zone);
      var v = (o.voisins || []).map(function (n) { return '<button type="button" class="cm-level" data-a="level" data-n="' + n + '"><div class="num" style="background:' + LEVEL_BG[n] + '">' + n + t('</div><div><b>Charge ') + n + t('</b><span>disponible en ') + esc(z.label) + '</span></div></button>'; }).join('');
      return head() + t('<main class="cm-body"><h1 class="cm-h">Pas de question ici</h1><div class="cm-err">Il n’y a aucune question de charge ') + esc(S.niveau) + t(' en ') + esc(z.label) + t(' pour cette partie.</div>') +
        (v ? t('<p class="cm-muted">Choisis une autre charge :</p><div class="cm-levels">') + v + '</div>' : '') + t('<div class="cm-push"><button type="button" class="cm-cta dark" data-a="back">Retour aux couleurs</button></div></main>');
    }
  };

  var RC = 2 * Math.PI * 27;
  function timerHtml(total) {
    return '<button type="button" class="cm-timer" id="cm-timer" data-a="timer" aria-live="polite"><div class="cm-timer-row">' +
      '<svg aria-hidden="true" viewBox="0 0 64 64"><circle cx="32" cy="32" r="27" fill="none" stroke="#d9ddd6" stroke-width="7"/><circle class="arc" cx="32" cy="32" r="27" fill="none" stroke="#f5c400" stroke-width="7" stroke-linecap="round" stroke-dasharray="' + RC.toFixed(1) + '" stroke-dashoffset="0" transform="rotate(-90 32 32)"/><text id="cm-tnum" x="32" y="38" text-anchor="middle" font-size="18" font-weight="700" fill="currentColor">' + total + '</text></svg>' +
      t('<div class="cm-timer-txt"><b id="cm-tl">Lancer le minuteur</b><span id="cm-ts">') + total + t(' secondes, une seule réponse</span></div>') +
      '<span class="cm-play" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22"><path d="M8 5l11 7-11 7z" fill="currentColor"/></svg></span></div>' +
      '<div class="cm-track" aria-hidden="true"><i id="cm-cursor"></i></div></button>';
  }
  function startTimer() {
    var total = (S.reglages || {}).minuteur || 30, left = total, el = document.getElementById('cm-timer');
    if (!el || timer || el.classList.contains('over')) return;
    var arc = el.querySelector('.arc'), cur = document.getElementById('cm-cursor');
    el.classList.add('run', 'go');
    setTimeout(function () { el.classList.remove('go'); }, 700);
    // L'arc et le curseur défilent en continu jusqu'à zéro.
    void el.offsetWidth;
    arc.style.transition = t('stroke-dashoffset ') + total + t('s linear');
    arc.style.strokeDashoffset = RC.toFixed(1);
    cur.style.transition = t('width ') + total + t('s linear');
    cur.style.width = '100%';
    document.getElementById('cm-tl').textContent = t('C’est parti !');
    document.getElementById('cm-ts').textContent = t('Le duo a ') + total + t(' secondes pour répondre');
    try { navigator.vibrate && navigator.vibrate(60); } catch (e) {}
    beep(660, 120);
    var tick = function () {
      el = document.getElementById('cm-timer');
      if (!el) { clearInterval(timer); timer = null; return; }
      left--;
      document.getElementById('cm-tnum').textContent = Math.max(0, left);
      if (left === total - 2) document.getElementById('cm-tl').textContent = t('Temps restant');
      if (left <= 5 && left > 0) { el.classList.add('hurry'); beep(990, 60); }
      if (left <= 0) {
        clearInterval(timer); timer = null;
        el.classList.remove('run', 'hurry'); el.classList.add('over');
        document.getElementById('cm-tl').textContent = t('Temps écoulé !');
        document.getElementById('cm-ts').textContent = t('Plus de réponse : touche « Voir la réponse »');
        try { navigator.vibrate && navigator.vibrate([300, 120, 300]); } catch (e) {}
        beep(880, 450);
      }
    };
    timer = setInterval(tick, 1000);
  }
  var actx = null;
  function beep(freq, ms) {
    try {
      var A = window.AudioContext || window.webkitAudioContext; if (!A) return;
      actx = actx || new A(); if (actx.state === 'suspended') actx.resume();
      var o = actx.createOscillator(), g = actx.createGain(); o.frequency.value = freq || 880; o.connect(g); g.connect(actx.destination); g.gain.value = 0.15;
      o.start(); o.stop(actx.currentTime + (ms || 300) / 1000);
    } catch (e) {}
  }

  function go(name, o) {
    if (timer) { clearInterval(timer); timer = null; }
    if (name !== 'rules') S.opts = o || {};
    S.screen = name; save();
    root.innerHTML = screens[name](o || {});
    window.scrollTo(0, 0);
    var f = root.querySelector('h1, .cm-q, input');
    if (f && f.tagName === 'INPUT' && !CFG.code && name === 'home') f.focus();
  }
  function sig() { return JSON.stringify([S.jeu, S.pending ? S.pending.tirage : 0, S.stats, (S.partie || {}).restant === null]); }
  function refresh() {
    return api('/state').then(function (d) {
      S.partie = d.partie; S.clockAt = Date.now(); S.stats = { recents: d.recents, justes: d.justes, faux: d.faux };
      S.pending = d.en_cours || null; S.jeu = d.jeu || { duos: [], tour: 0, gagnant: '' };
      save(); return d;
    });
  }
  function home() { return duos().length || S.noDuos ? 'colors' : 'duos'; }
  function backHome(msg) { if (msg) toast(msg); S.draw = null; S.answer = null; S.card = null; S.niveau = 0; refresh().then(function () { go(home()); }).catch(function () { go(home()); }); }
  function draw(btn) {
    if (btn) btn.disabled = true;
    root.querySelectorAll('.cm-level').forEach(function (x) { x.disabled = true; });
    api('/draw', { zone: S.zone, niveau: S.niveau }).then(function (d) { S.draw = d; S.answer = null; S.pending = d; go('question'); })
      .catch(function (err) { if (err.code === 'cm_vide') { go('empty', { voisins: (err.data || {}).voisins }); } else { root.querySelectorAll('.cm-level').forEach(function (x) { x.disabled = false; }); fail(err); } });
  }

  // Les téléphones d'un même plateau se tiennent à jour toutes les 5 secondes.
  setInterval(function () {
    if (!S.token || document.visibilityState !== 'visible' || root.querySelector('.cm-help-wrap')) return;
    if (['colors', 'question', 'answer', 'charge', 'duos'].indexOf(S.screen) < 0) return;
    var before = sig();
    refresh().then(function (d) {
      if ((S.screen === 'question' || S.screen === 'answer') && S.draw && (!d.en_cours || d.en_cours.tirage !== S.draw.tirage)) {
        backHome(t('Ce tour a été réglé sur un autre téléphone.'));
      } else if (S.screen === 'colors' && sig() !== before) {
        var y = window.scrollY; go(home()); window.scrollTo(0, y);
      } else if (S.screen === 'duos' && duos().length && !root.querySelector('.cm-duo-form input:focus')) {
        go('colors');
      }
    }).catch(function () {});
  }, 5000);

  root.addEventListener('submit', function (e) {
    var f = e.target.closest('[data-a="join"]');
    if (f) {
      e.preventDefault(); fullscreen();
      var code = (document.getElementById('cm-code').value || '').trim().toUpperCase();
      api('/join', { code: code, token: '', lang: LANG }).then(function (d) {
        S = { token: d.token, partie: d.partie, zones: d.zones, niveaux: d.niveaux, reglages: d.reglages, seen: (S.seen || {}) };
        if ((d.partie.langue || 'fr') !== LANG) { save(); setLang(d.partie.langue || 'fr'); return; }
        return refresh().then(function () { go(home()); });
      }).catch(function (e) { go('home', { error: e.message }); });
      return;
    }
    f = e.target.closest('[data-a="duos"]');
    if (f) {
      e.preventDefault();
      var names = Array.prototype.map.call(f.querySelectorAll('input[name="duo"]'), function (i) { return i.value.trim(); }).filter(Boolean);
      var h = f.querySelector('input[name="hasard"]');
      api('/duos', { duos: names, hasard: h ? h.checked : false }).then(function (j) { S.jeu = j; S.noDuos = false; backHome(); })
        .catch(function (err) { go('duos', { error: err.message }); });
    }
  });

  root.addEventListener('click', function (e) {
    var b = e.target.closest('[data-a]'); if (!b || b.tagName === 'FORM') return;
    var a = b.getAttribute('data-a');
    if (a === 'help') { openHelp(); return; }
    if (a === 'help-close') { if (b.classList.contains('cm-help-wrap') && e.target !== b) return; closeHelp(); return; }
    if (a === 'rules') { if (S.screen !== 'rules') S.prev = S.screen; go('rules'); return; }
    if (a === 'rules-back') { go(S.prev && screens[S.prev] ? S.prev : (S.token ? home() : 'home'), S.opts); return; }
    if (a === 'toc') { e.preventDefault(); var tg = document.getElementById('r-' + b.getAttribute('data-k')); if (tg) tg.scrollIntoView({ behavior: 'smooth', block: 'start' }); return; }
    if (a === 'full') { closeHelp(); fullscreen(); return; }
    if (a === 'pickturn') { root.insertAdjacentHTML('beforeend', pickTurnHtml()); return; }
    if (a === 'setturn') { closeHelp(); api('/tour', { duo: +b.getAttribute('data-id') }).then(function (j) { S.jeu = j; go('colors'); }).catch(fail); return; }
    if (a === 'editduos') { go('duos'); return; }
    if (a === 'noduos') { S.noDuos = true; go('colors'); return; }
    if (a === 'open-pending') { if (S.pending) { S.draw = S.pending; S.answer = null; S.zone = S.draw.zone; S.niveau = S.draw.niveau; go('question'); } return; }
    if (a === 'zone') {
      S.zone = b.getAttribute('data-k'); S.niveau = 0;
      var d = turnDuo();
      if (d && d.statut === 'quai') { S.niveau = 3; draw(b); return; }
      go('charge'); return;
    }
    if (a === 'back') { backHome(); return; }
    if (a === 'level') { S.niveau = +b.getAttribute('data-n'); b.setAttribute('aria-pressed', 'true'); draw(b); return; }
    if (a === 'timer') { startTimer(); return; }
    if (a === 'answer') {
      b.disabled = true;
      api('/answer', { tirage: S.draw.tirage }).then(function (d) { S.answer = d; go('answer'); }).catch(function (err) { b.disabled = false; fail(err); });
      return;
    }
    if (a === 'verdict') {
      var v = b.getAttribute('data-v'), who = duoById((S.draw || {}).duo);
      root.querySelectorAll('[data-a="verdict"]').forEach(function (x) { x.disabled = true; });
      api('/verdict', { tirage: S.draw.tirage, verdict: v }).then(function (r) {
        var name = who ? t('le duo « ') + who.nom + ' »' : t('le duo'), msg;
        if (r.gagne) msg = t('Bravo ! Victoire du duo') + (who ? ' « ' + who.nom + ' »' : '') + ' !';
        else if (v === 'juste') msg = who ? t('Bravo, ') + name + t(' passe en case ') + r.position + (r.quai ? t(' : au quai, contrôle final au prochain tour !') : '.') : t('Bravo ! Avance de ') + r.avance + tn(r.avance, ' case', ' cases') + '.';
        else msg = t('Surcharge : ') + (who ? name + t(' reste en case ') + who.position : t('le pion reste sur place')) + '.';
        backHome(msg);
      }).catch(function (err) { if (err.status === 409) { backHome(err.message); } else { root.querySelectorAll('[data-a="verdict"]').forEach(function (x) { x.disabled = false; }); fail(err); } });
      return;
    }
    if (a === 'cancel') {
      api('/cancel', { tirage: S.draw.tirage }).then(function () { backHome(); }).catch(fail);
      return;
    }
    if (a === 'imprevu') { b.disabled = true; api('/imprevu').then(function (c) { S.card = c; go('imprevu'); }).catch(function (err) { b.disabled = false; fail(err); }); return; }
    if (a === 'imp-done') {
      var ok = b.getAttribute('data-r') === '1';
      root.querySelectorAll('[data-a="imp-done"]').forEach(function (x) { x.disabled = true; });
      api('/imprevu-fait', { tirage: (S.card || {}).tirage, reussi: ok }).then(function (r) {
        backHome(r.position !== undefined && S.card && S.card.duo ? S.card.duo + t(' : case ') + r.position + '.' : '');
      }).catch(function (err) { if (err.status === 409) backHome(err.message); else fail(err); });
      return;
    }
    if (a === 'lang') { setLang(b.getAttribute('data-l')); return; }
    if (a === 'quit') { if (window.confirm(t('Quitter la partie sur ce téléphone ?'))) { S = {}; save(); go('home'); } }
  });

  // Démarrage. Un QR code de plateau porte son code : si ce n'est pas la partie en cours sur ce téléphone, on la rejoint.
  var qrCode = String(CFG.code || '').toUpperCase();
  if (qrCode && S.token && S.partie && S.partie.code !== qrCode) { S = { seen: S.seen }; save(); }
  if (qrCode && !S.token) {
    go('home');
    var jf = root.querySelector('form[data-a="join"]');
    if (jf && jf.requestSubmit) jf.requestSubmit();
  } else if (S.token) {
    if (S.partie && (S.partie.langue || 'fr') !== LANG) { setLang(S.partie.langue || 'fr'); return; }
    refresh().then(function (st) {
      var keep = (S.screen === 'question' || S.screen === 'answer') && S.draw && st.en_cours && st.en_cours.tirage === S.draw.tirage;
      go(keep ? S.screen : (S.screen === 'imprevu' && S.card ? 'imprevu' : home()));
    }).catch(function (e) { S = {}; save(); go('home', { error: e.message }); });
  } else {
    go('home');
  }
})();
