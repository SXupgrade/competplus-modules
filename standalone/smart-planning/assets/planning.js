/* Smart planning — the programme as it will be printed; a click on a line edits it in place. */
(function () {
  'use strict';
  var CFG = window.SMARTPLANNING || {};
  var app = document.getElementById('sp-app');
  var S = { data: null, day: '', extraDays: [], edit: null, busy: false, msg: '', err: '' };

  var PRESETS = {
    moment: { title: '', sub: '', text: '', dur: 30 },
    pause: { title: 'Pause', sub: '', text: '', dur: 15 },
    repas: { title: 'Pause repas', sub: '', text: '', dur: 60 },
    greffe: { title: 'Greffe', sub: 'Accueil des archers', text: '', dur: 45 },
    prix: { title: 'Remise des prix', sub: '', text: '', dur: 30 },
    texte: { title: '', sub: '', text: '', dur: 0 }
  };
  var KIND = { session: 'Départ', warm: 'Échauffement', finals: 'Finales', finwarm: 'Échauffement finales', free: 'Moment', train: 'Entraînement' };

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function addMin(hm, m) { var p = (hm || '00:00').split(':'); var t = ((+p[0] * 60 + +p[1] + (+m || 0)) % 1440 + 1440) % 1440; return pad(Math.floor(t / 60)) + ':' + pad(t % 60); }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function durLabel(m) { m = +m || 0; if (!m) return ''; if (m < 60) return m + ' min'; return Math.floor(m / 60) + ' h' + (m % 60 ? ' ' + pad(m % 60) : ''); }
  function dayLabel(d, short) {
    var x = new Date(d + 'T12:00:00');
    if (isNaN(x)) return d;
    return x.toLocaleDateString('fr-FR', short ? { weekday: 'short', day: 'numeric', month: 'numeric' } : { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  }
  function kindOf(c) { return c.kind === 'free' && c.targets ? 'train' : c.kind; }
  function b64(o) { return btoa(unescape(encodeURIComponent(JSON.stringify(o)))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }

  function api(action, payload) {
    var body = new URLSearchParams();
    body.set('action', action);
    body.set('token', CFG.token || '');
    if (payload) body.set('p', b64(payload));
    return fetch(CFG.api, action === 'state' ? { credentials: 'same-origin' } : { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (r) { return r.json().catch(function () { return { ok: false, message: 'Réponse illisible (' + r.status + ').' }; }); });
  }
  function load() {
    api('state').then(function (d) {
      if (!d.ok) { S.err = d.message || 'Erreur.'; render(); return; }
      take(d);
    }).catch(function () { S.err = 'Réseau indisponible.'; render(); });
  }
  function take(d) {
    S.data = d; S.err = '';
    if (!S.day || allDays().indexOf(S.day) < 0) {
      var withCards = (d.days || []).filter(function (x) { return d.cards.some(function (c) { return c.day === x; }); });
      S.day = withCards[0] || (d.days || [])[0] || S.extraDays[0] || '';
    }
    render();
  }
  function save(action, payload, okMsg) {
    if (S.busy) return;
    S.busy = true; S.err = ''; render();
    api(action, payload).then(function (d) {
      S.busy = false;
      if (!d.ok) { S.err = d.message || 'Erreur.'; render(); return; }
      S.edit = null; S.msg = okMsg || 'Enregistré dans Ianseo.';
      take(d);
      setTimeout(function () { S.msg = ''; render(); }, 2500);
    }).catch(function () { S.busy = false; S.err = 'Réseau indisponible : rien n’a été enregistré.'; render(); });
  }
  function allDays() {
    var a = ((S.data && S.data.days) || []).concat(S.extraDays);
    return a.filter(function (x, i) { return a.indexOf(x) === i; }).sort();
  }
  function cardsOf(day) { return ((S.data && S.data.cards) || []).filter(function (c) { return c.day === day; }); }

  /* ---------- render ---------- */
  function render() {
    if (!S.data) { app.innerHTML = S.err ? '<div class="sp-alert">' + esc(S.err) + '</div>' : '<p class="sp-muted">Chargement…</p>'; return; }
    var d = S.data;
    if (!d.tournament) { app.innerHTML = '<div class="sp-card"><b>Aucune compétition ouverte.</b><p>Ouvrez une compétition dans Ianseo, puis revenez ici.</p></div>'; return; }
    var h = '';
    h += '<div class="sp-bar"><h1>Smart planning</h1><span class="sp-muted">Le programme tel qu’il sera imprimé — cliquez sur une ligne pour la modifier</span></div>';
    h += '<div class="sp-bar">';
    allDays().forEach(function (x) {
      var n = cardsOf(x).length;
      h += '<button type="button" class="sp-tab' + (x === S.day ? ' on' : '') + '" data-act="day" data-v="' + x + '">' + esc(dayLabel(x, true)) + (n ? '<small>' + n + '</small>' : '') + '</button>';
    });
    if (d.canWrite) h += S.addDay ? '<input type="date" data-act="addday" aria-label="Jour à ajouter" data-focus-day>' : '<button type="button" class="sp-btn ghost" data-act="addday-open">+ Jour</button>';
    h += '<span class="sp-sp"></span>';
    h += '<a class="sp-btn ghost" target="_blank" href="' + esc(CFG.print + '?day=' + S.day) + '">PDF du jour</a>';
    h += '<a class="sp-btn" target="_blank" href="' + esc(CFG.print) + '">PDF du programme</a>';
    h += '</div>';
    if (!d.canWrite) h += '<div class="sp-info">' + (d.locked ? 'Compétition verrouillée dans Ianseo : lecture seule.' : 'Lecture seule : votre compte n’a pas le droit « Programmation ».') + '</div>';
    if (S.err) h += '<div class="sp-alert" role="alert">' + esc(S.err) + '</div>';
    if (S.msg) h += '<div class="sp-info" role="status">' + esc(S.msg) + '</div>';

    h += '<div class="sp-wrap"><div class="sp-sheet">';
    var t = d.tournament;
    h += '<div class="sp-head"><img alt="" src="' + esc((CFG.root || '/') + 'TV/Photos/' + t.code + '-ToLeft.jpg') + '" onerror="this.remove()"><div><b>' + esc(t.name) + '</b><div class="sp-muted">' + esc(t.where) + '</div></div></div>';
    h += '<div class="sp-doc">PROGRAMME</div>';
    h += '<div class="sp-day">' + esc(dayLabel(S.day)) + '</div>';
    var list = cardsOf(S.day);
    var editNew = S.edit && S.edit.isNew;
    h += addBar(-1, list);
    if (editNew && S.edit.after === -1) h += editor();
    if (!list.length && !editNew) h += '<div class="sp-empty">Rien de prévu ce jour-là. Ajoutez une ligne avec les boutons ci-dessus.</div>';
    var prev = null;
    list.forEach(function (c, i) {
      if (S.edit && !S.edit.isNew && S.edit.id === c.id) h += editor();
      else h += line(c, prev);
      h += addBar(i, list);
      if (editNew && S.edit.after === i) h += editor();
      prev = c;
    });
    h += '</div>';
    h += side();
    h += '</div>';
    app.innerHTML = h;
    var f = app.querySelector('.sp-ed [data-focus]');
    if (f && S.edit && S.edit.focus) { f.focus(); S.edit.focus = false; }
  }

  function line(c, prev) {
    var k = kindOf(c);
    var ro = !S.data.canWrite || k === 'finals' || k === 'finwarm';
    var h = '<div class="sp-it k-' + k + (ro && k !== 'finals' && k !== 'finwarm' ? ' ro' : '') + '" data-act="open" data-id="' + esc(c.id) + '">';
    h += '<div class="sp-tm">';
    h += '<b>' + esc(c.start) + '</b>';
    if (prev && prev.start === c.start) h += '<span class="sp-par" title="Commence en même temps que la ligne au-dessus">∥ en même temps</span>';
    if (c.end) h += '<span>à ' + esc(c.end) + ' · ' + esc(durLabel(c.dur)) + '</span>';
    if (c.own === -1) h += '<br><span class="sp-shift end">fin du retard</span>';
    else if (c.shift > 0) h += '<br><span class="sp-shift" title="Retard annoncé, imprimé dans la marge">+' + c.shift + ' min</span>';
    h += '</div><div class="sp-bar-c"></div><div class="sp-tx">';
    if (c.title) h += '<b>' + esc(c.title) + '</b>';
    if (c.sub) h += '<span class="st">' + esc(c.sub) + '</span>';
    (c.lines || []).forEach(function (l) { h += '<span' + (l.i ? ' class="i"' : '') + '>' + esc(l.t) + '</span>'; });
    if (c.targets) h += '<span class="sp-muted" style="font-size:12px">Sur le plan du terrain : ' + esc(c.targets.split(',').map(function (z) { return 'cibles ' + z.split('@')[0]; }).join(', ')) + '</span>';
    h += '</div><span class="sp-src">' + esc(KIND[k] || '') + (k === 'finals' ? ' ↗' : '') + '</span></div>';
    return h;
  }

  function addBar(i, list) {
    if (!S.data.canWrite || S.edit) return '';
    return '<div class="sp-add' + (i === -1 ? ' first' : '') + '">'
      + '<button type="button" class="sp-chip" data-act="new" data-p="moment" data-i="' + i + '">+ Moment</button>'
      + '<button type="button" class="sp-chip" data-act="new" data-p="pause" data-i="' + i + '">Pause</button>'
      + '<button type="button" class="sp-chip" data-act="new" data-p="repas" data-i="' + i + '">Repas</button>'
      + '<button type="button" class="sp-chip" data-act="new" data-p="greffe" data-i="' + i + '">Greffe</button>'
      + '<button type="button" class="sp-chip" data-act="new" data-p="prix" data-i="' + i + '">Remise des prix</button>'
      + '<button type="button" class="sp-chip" data-act="new" data-p="texte" data-i="' + i + '">Texte</button></div>';
  }

  function chips(field, values, cur, cls) {
    return values.map(function (v) {
      return '<button type="button" class="sp-chip' + (cls ? ' ' + cls : '') + (String(cur) === String(v[0]) ? ' on' : '') + '" data-act="set" data-f="' + field + '" data-v="' + v[0] + '">' + esc(v[1]) + '</button>';
    }).join('');
  }

  function editor() {
    var e = S.edit, d = e.draft, k = e.kind;
    var h = '<div class="sp-ed">';
    if (k === 'free') {
      h += '<div class="sp-lbl"><small>Titre</small><input class="t" data-f="title" data-focus value="' + esc(d.title) + '" placeholder="ex. : Remise des prix" maxlength="255"></div>';
      h += '<div class="sp-lbl"><small>Sous-titre</small><input class="s" data-f="sub" value="' + esc(d.sub) + '" placeholder="facultatif" maxlength="255"></div>';
      h += '<div class="sp-lbl"><small>Texte</small><input data-f="text" value="' + esc(d.text) + '" placeholder="facultatif — ex. : salle principale" maxlength="255"></div>';
    } else {
      h += '<div class="sp-lbl"><small>Titre</small><span class="ro">' + esc(e.card.title) + '</span></div>';
      if (e.card.sub) h += '<div class="sp-lbl"><small>Sous-titre</small><span class="ro">' + esc(e.card.sub) + '</span></div>';
      if (k === 'session') h += '<div class="sp-lbl"><small>Texte</small><input data-f="notes" data-focus value="' + esc(d.notes) + '" placeholder="ex. : 2 volées d’essai puis tirs AB/CD"></div>';
      h += '<div class="sp-hint">Titre et nom du départ viennent des sessions de Ianseo.</div>';
    }
    h += '<div class="sp-row"><small>Jour</small>';
    if (k === 'warm') h += '<b>' + esc(dayLabel(d.day)) + '</b> <span class="sp-hint">(celui du départ)</span>';
    else h += '<select data-f="day">' + allDays().map(function (x) { return '<option value="' + x + '"' + (x === d.day ? ' selected' : '') + '>' + esc(dayLabel(x)) + '</option>'; }).join('') + '</select>';
    h += '</div>';
    h += '<div class="sp-row"><small>Début</small><input type="time" data-f="start" value="' + esc(d.start) + '"> <span class="sp-hint">fin ' + esc(d.dur ? addMin(d.start, d.dur) : '—') + '</span></div>';
    h += '<div class="sp-row"><small>Durée</small>' + chips('dur', [[0, 'aucune'], [15, '15 min'], [30, '30 min'], [45, '45 min'], [60, '1 h'], [90, '1 h 30'], [120, '2 h'], [180, '3 h']], d.dur)
      + '<input type="number" min="0" max="1440" step="5" data-f="dur" value="' + esc(d.dur) + '"> min</div>';
    if (k !== 'warm') {
      h += '<div class="sp-row"><small>Retard</small>' + chips('shift', [['', 'aucun'], [5, '+5'], [10, '+10'], [15, '+15'], [30, '+30'], [-1, 'fin du retard']], d.shift == null ? '' : d.shift, 'warn') + '</div>';
      h += '<div class="sp-hint">Comme dans Ianseo, un retard vaut pour cette ligne et toutes les suivantes du jour, jusqu’à « fin du retard ». Il est imprimé dans la marge.</div>';
    }
    h += '<div class="sp-row">';
    if (k === 'free' && !e.isNew) h += '<button type="button" class="sp-btn bad" data-act="del">Supprimer</button>';
    h += '<span class="sp-sp"></span><button type="button" class="sp-btn ghost" data-act="cancel">Annuler</button>';
    h += '<button type="button" class="sp-btn" data-act="ok"' + (S.busy ? ' disabled' : '') + '>' + (S.busy ? 'Enregistrement…' : 'Enregistrer') + '</button></div>';
    h += '</div>';
    return h;
  }

  function side() {
    var d = S.data, h = '<div class="sp-side">';
    if (d.unscheduled && d.unscheduled.length) {
      h += '<div class="sp-card"><b>Départs sans horaire</b><span class="sp-muted">Absents du programme imprimé tant qu’ils n’ont ni jour ni heure.</span>';
      d.unscheduled.forEach(function (u, i) {
        h += '<div class="sp-row"><span style="flex:1">' + esc(u.name) + ' · distance ' + u.distance + '</span>' + (d.canWrite ? '<button type="button" class="sp-chip" data-act="plan" data-i="' + i + '">Programmer</button>' : '') + '</div>';
      });
      h += '</div>';
    }
    h += '<div class="sp-card"><b>Couleurs à l’écran</b>'
      + '<div class="sp-legend k-session"><i></i>Départ — horaires des sessions Ianseo</div>'
      + '<div class="sp-legend k-warm"><i></i>Échauffement d’un départ</div>'
      + '<div class="sp-legend k-finals"><i></i>Finales — ' + (d.planif ? 'à placer dans Planif finales' : 'à placer dans Ianseo') + '</div>'
      + '<div class="sp-legend k-free"><i></i>Moment ajouté (greffe, pause, texte…)</div>'
      + '<div class="sp-legend k-train"><i></i>Entraînement placé sur le terrain (Smart FOP)</div></div>';
    h += '<div class="sp-card"><b>Les 3 niveaux de texte</b><div><b>Titre</b> — en gras</div><div style="font-weight:700;font-style:italic">Sous-titre — gras italique</div><div>Texte — une ligne</div></div>';
    h += '<div class="sp-card"><b>Ordre</b><span class="sp-muted">Les lignes se classent toutes seules par heure. « ∥ en même temps » marque deux lignes qui commencent ensemble.</span></div>';
    return h + '</div>';
  }

  /* ---------- actions ---------- */
  function openCard(id) {
    var c = (S.data.cards || []).filter(function (x) { return x.id === id; })[0];
    if (!c) return;
    if (c.kind === 'finals' || c.kind === 'finwarm') {
      if (S.data.planif) location.href = (CFG.root || '/') + 'Modules/Custom/planif-finales/';
      else S.msg = 'Les finales se programment dans Ianseo (Phases finales ▸ Programmation) ou avec le module Planif finales.', render();
      return;
    }
    if (!S.data.canWrite) return;
    var k = c.kind;
    S.edit = { id: c.id, kind: k, card: c, isNew: false, focus: true, draft: {
      uid: c.uid, title: c.title, sub: c.sub, text: c.text || '', notes: c.notes || '',
      day: c.day, start: c.start, dur: c.dur, shift: c.own
    } };
    S.err = '';
    render();
  }
  function newCard(preset, i) {
    var list = cardsOf(S.day), p = PRESETS[preset] || PRESETS.moment;
    var start = '08:00';
    if (i >= 0 && list[i]) start = list[i].end || list[i].start;
    else if (list[0]) start = addMin(list[0].start, -(p.dur || 30));
    S.edit = { id: 'new', kind: 'free', isNew: true, after: i, focus: true, draft: {
      uid: '', title: p.title, sub: p.sub, text: p.text, day: S.day, start: start, dur: p.dur, shift: null
    } };
    S.err = '';
    render();
  }
  function planSession(i) {
    var u = S.data.unscheduled[i];
    var list = cardsOf(S.day);
    var last = list[list.length - 1];
    S.edit = { id: 'new', kind: 'session', isNew: true, after: list.length - 1, focus: true,
      card: { title: u.name, sub: 'Distance ' + u.distance },
      draft: { type: u.type, session: u.session, distance: u.distance, notes: '', day: S.day, start: last ? (last.end || last.start) : '08:00', dur: u.dur || 180, shift: null } };
    render();
  }
  function commit() {
    var e = S.edit, d = e.draft;
    if (!/^\d{2}:\d{2}$/.test(d.start || '')) { S.err = 'Indiquez une heure de début.'; render(); return; }
    if (e.kind === 'free') {
      if (!(d.title || d.sub || d.text)) { S.err = 'Donnez au moins un titre.'; render(); return; }
      save('free', { uid: d.uid, day: d.day, start: d.start, dur: +d.dur || 0, title: d.title, sub: d.sub, text: d.text, shift: d.shift });
    } else {
      var c = e.card || {};
      save('session', { type: d.type || c.type, session: d.session || c.session, distance: d.distance || c.distance, warm: e.kind === 'warm' ? 1 : 0,
        day: d.day, start: d.start, dur: +d.dur || 0, shift: d.shift, notes: d.notes });
    }
    S.day = d.day || S.day;
  }

  app.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-act]');
    if (!b || !app.contains(b)) return;
    var a = b.getAttribute('data-act');
    if (a === 'addday-open') { S.addDay = true; render(); var di = app.querySelector('[data-focus-day]'); if (di) { di.focus(); try { di.showPicker(); } catch (e) {} } }
    else if (a === 'day') { S.day = b.getAttribute('data-v'); S.edit = null; render(); }
    else if (a === 'open') { if (!S.edit) openCard(b.getAttribute('data-id')); }
    else if (a === 'new') newCard(b.getAttribute('data-p'), +b.getAttribute('data-i'));
    else if (a === 'plan') planSession(+b.getAttribute('data-i'));
    else if (a === 'cancel') { S.edit = null; S.err = ''; render(); }
    else if (a === 'ok') commit();
    else if (a === 'del') { if (confirm('Supprimer cette ligne du programme ?')) save('freedel', { uid: S.edit.draft.uid }, 'Ligne supprimée.'); }
    else if (a === 'set') {
      var f = b.getAttribute('data-f'), v = b.getAttribute('data-v');
      S.edit.draft[f] = f === 'shift' ? (v === '' ? null : +v) : +v;
      render();
    }
  });
  app.addEventListener('input', function (ev) {
    var f = ev.target.getAttribute('data-f');
    if (!f || !S.edit) return;
    var v = ev.target.value;
    S.edit.draft[f] = f === 'dur' ? (+v || 0) : v;
    if (f === 'start' || f === 'dur') {
      var hint = ev.target.closest('.sp-ed').querySelector('.sp-row .sp-hint');
      if (hint) hint.textContent = 'fin ' + (S.edit.draft.dur ? addMin(S.edit.draft.start, S.edit.draft.dur) : '—');
    }
  });
  app.addEventListener('change', function (ev) {
    var a = ev.target.getAttribute('data-act');
    if (a === 'addday' && /^\d{4}-\d{2}-\d{2}$/.test(ev.target.value)) {
      if (S.extraDays.indexOf(ev.target.value) < 0) S.extraDays.push(ev.target.value);
      S.day = ev.target.value; S.addDay = false; render();
    }
  });
  app.addEventListener('keydown', function (ev) {
    if (!S.edit) return;
    if (ev.key === 'Escape') { S.edit = null; render(); }
    else if (ev.key === 'Enter' && ev.target.tagName === 'INPUT' && ev.target.type !== 'number') { ev.preventDefault(); commit(); }
  });

  load();
})();
