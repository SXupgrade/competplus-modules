/* Smart FOP — the field of play as it will be printed; a click on a zone edits it in place. */
(function () {
  'use strict';
  var CFG = window.SMARTFOP || {};
  var app = document.getElementById('fp-app');
  var S = { data: null, day: '', edit: null, busy: false, msg: '', err: '', drag: null };
  var PALETTE = [['#dbeafe', '#1e40af'], ['#fce7f3', '#9d174d'], ['#dcfce7', '#166534'], ['#fef3c7', '#92400e'], ['#ede9fe', '#5b21b6'],
    ['#cffafe', '#0e7490'], ['#ffe4e6', '#9f1239'], ['#ecfccb', '#3f6212'], ['#ffedd5', '#9a3412']];
  var KIND = { session: 'Départ', warm: 'Échauffement', train: 'Phase ajoutée', finals: 'Finales', finwarm: 'Échauffement finales' };
  var PRESETS = { train: ['Entraînement', 45], warm: ['Échauffement', 30], other: ['', 30] };

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function addMin(hm, m) { var p = (hm || '00:00').split(':'); var t = ((+p[0] * 60 + +p[1] + (+m || 0)) % 1440 + 1440) % 1440; return pad(Math.floor(t / 60)) + ':' + pad(t % 60); }
  function dayLabel(d, short) {
    var x = new Date(d + 'T12:00:00');
    if (isNaN(x)) return d;
    return x.toLocaleDateString('fr-FR', short ? { weekday: 'short', day: 'numeric', month: 'numeric' } : { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  }
  function b64(o) { return btoa(unescape(encodeURIComponent(JSON.stringify(o)))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }

  function api(action, payload) {
    var body = new URLSearchParams();
    body.set('action', action);
    body.set('token', CFG.token || '');
    if (payload) body.set('p', b64(payload));
    return fetch(CFG.api, action === 'state' ? { credentials: 'same-origin' } : { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (r) { return r.json().catch(function () { return { ok: false, message: 'Réponse illisible (' + r.status + ').' }; }); });
  }
  function load() {
    api('state').then(function (d) { if (!d.ok) { S.err = d.message || 'Erreur.'; render(); return; } take(d); })
      .catch(function () { S.err = 'Réseau indisponible.'; render(); });
  }
  function take(d) {
    S.data = d; S.err = '';
    if (!S.day || d.days.indexOf(S.day) < 0) {
      var withBlocks = d.days.filter(function (x) { return d.blocks.some(function (b) { return b.day === x; }); });
      S.day = withBlocks[0] || d.days[0] || '';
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

  /* blocks of the day, the one being edited shown with its draft */
  function blocksOf(day) {
    var list = (S.data.blocks || []).filter(function (b) { return b.day === day; }).map(function (b) {
      return S.edit && S.edit.id === b.id ? Object.assign({}, b, { zones: S.edit.draft.zones, start: S.edit.draft.start || b.start }) : b;
    });
    if (S.edit && S.edit.isNew && S.edit.draft.day === day) {
      var d = S.edit.draft;
      list.push({ id: 'new', kind: 'train', day: day, start: d.start, end: d.dur ? addMin(d.start, d.dur) : '', title: d.title || 'Nouvelle phase', lines: [], zones: d.zones, ath: 0, occ: {}, editable: true });
    }
    list.sort(function (a, b) { return (a.start + (a.kind === 'warm' ? '0' : '1')).localeCompare(b.start + (b.kind === 'warm' ? '0' : '1')); });
    return list;
  }
  function colourer() {
    var seen = {}, n = 0;
    return function (z, kind) {
      var k = kind === 'finals' || kind === 'finwarm' ? 'F|' + z.label : z.label + '|' + z.dist;
      if (!(k in seen)) seen[k] = PALETTE[n++ % PALETTE.length];
      return seen[k];
    };
  }

  /* ---------- render ---------- */
  function render() {
    if (!S.data) { app.innerHTML = S.err ? '<div class="fp-alert">' + esc(S.err) + '</div>' : '<p class="fp-muted">Chargement…</p>'; return; }
    var d = S.data;
    if (!d.tournament) { app.innerHTML = '<div class="fp-card"><b>Aucune compétition ouverte.</b><p>Ouvrez une compétition dans Ianseo, puis revenez ici.</p></div>'; return; }
    var h = '<div class="fp-bar"><h1>Smart FOP</h1><span class="fp-muted">Le plan du terrain tel qu’il sera imprimé — cliquez sur une zone pour la modifier</span></div>';
    h += '<div class="fp-bar">';
    d.days.forEach(function (x) {
      var n = d.blocks.filter(function (b) { return b.day === x; }).length;
      h += '<button type="button" class="fp-tab' + (x === S.day ? ' on' : '') + '" data-act="day" data-v="' + x + '">' + esc(dayLabel(x, true)) + (n ? '<small>' + n + '</small>' : '') + '</button>';
    });
    h += '<span class="fp-sp"></span>';
    if (d.planning) h += '<a class="fp-btn ghost" href="../smart-planning/">Programme</a>';
    h += '<a class="fp-btn ghost" target="_blank" href="' + esc(CFG.print + '?day=' + S.day) + '">PDF du jour</a>';
    h += '<a class="fp-btn" target="_blank" href="' + esc(CFG.print) + '">PDF du terrain</a></div>';
    if (!d.canWrite) h += '<div class="fp-info">' + (d.locked ? 'Compétition verrouillée dans Ianseo : lecture seule.' : 'Lecture seule : votre compte n’a pas le droit « Programmation ».') + '</div>';
    if (S.err) h += '<div class="fp-alert" role="alert">' + esc(S.err) + '</div>';
    if (S.msg) h += '<div class="fp-info" role="status">' + esc(S.msg) + '</div>';

    var t = d.tournament;
    h += '<div class="fp-sheet"><div class="fp-head"><img alt="" src="' + esc((CFG.root || '/') + 'TV/Photos/' + t.code + '-ToLeft.jpg') + '" onerror="this.remove()"><div><b>' + esc(t.name) + '</b><div class="fp-muted">' + esc(t.where) + '</div></div><span class="fp-sp"></span><span class="fp-muted" style="font-size:12px">Aménagement du terrain</span></div>';
    h += '<div class="fp-dayt">' + esc(dayLabel(S.day)) + '</div>';
    var list = blocksOf(S.day), col = colourer();
    h += addBar(-1, list);
    if (!list.length) h += '<div class="fp-empty">Rien sur le terrain ce jour-là.</div>';
    list.forEach(function (b, i) {
      h += block(b, col);
      if (S.edit && S.edit.id === b.id) h += editor(b);
      h += addBar(i, list);
    });
    h += '</div>';
    h += '<div class="fp-bar fp-help"><span><b>Clic</b> sur une zone : la modifier</span><span><b>Glisser</b> ses bords : changer ses cibles</span><span><b>+ Entraînement</b> entre deux créneaux : placer une nouvelle phase</span><span><i class="fp-pos"><i class="o"></i><i></i></i> places A-B-C-D (grisée = archer placé)</span></div>';
    app.innerHTML = h;
  }

  function block(b, col) {
    var F = S.data.field, N = F[1] - F[0] + 1, ed = S.edit && S.edit.id === b.id;
    var cls = 'fp-blk k-' + b.kind + (ed ? ' editing' : '');
    var h = '<div class="' + cls + '" data-id="' + esc(b.id) + '" style="--n:' + N + '">';
    h += '<div class="fp-lab" style="grid-row:1 / span 5"><b>' + esc(b.start) + (b.end ? '–' + esc(b.end) : '') + '</b><span class="t">' + esc(b.title) + '</span>';
    (b.lines || []).forEach(function (l) { h += '<span>' + esc(l) + '</span>'; });
    h += '<span class="fp-src">' + esc(KIND[b.kind] || '') + (b.kind === 'session' && !b.manual ? ' · auto' : '') + '</span>';
    if (b.editable && S.data.canWrite && !S.edit) h += '<button type="button" class="fp-chip" data-act="open" data-id="' + esc(b.id) + '">Modifier</button>';
    h += '</div>';
    for (var t = F[0]; t <= F[1]; t++) h += '<div class="fp-n" style="grid-row:1;grid-column:' + (t - F[0] + 2) + '">' + t + '</div>';
    // distances
    var segs = [];
    b.zones.forEach(function (z) {
      var l = segs[segs.length - 1];
      if (l && l.dist === z.dist && l.to + 1 === z.from) l.to = z.to; else segs.push({ from: z.from, to: z.to, dist: z.dist });
    });
    segs.forEach(function (s) { if (s.dist) h += '<div class="fp-d" style="grid-row:2;' + span(s, F) + '">' + esc(s.dist) + '</div>'; });
    // bands
    b.zones.forEach(function (z, i) {
      if (z.to < F[0] || z.from > F[1]) return;
      var c = col(z, b.kind), sel = ed && S.edit.zone === i;
      var label = (z.label || b.title || '') + (z.phase ? ' · ' + z.phase : '');
      h += '<div class="fp-band' + (sel ? ' sel' : '') + (b.editable && S.data.canWrite ? ' ed' : '') + '" style="grid-row:3;' + span(z, F) + ';--f:' + c[0] + ';--i:' + c[1] + '" data-act="band" data-id="' + esc(b.id) + '" data-z="' + i + '" title="' + esc(label + ' — cibles ' + z.from + (z.to > z.from ? ' à ' + z.to : '')) + '">';
      h += '<span>' + esc(label) + '</span>';
      if (ed) h += '<i class="h l" data-drag="from" data-z="' + i + '"></i><i class="h r" data-drag="to" data-z="' + i + '"></i>';
      h += '</div>';
    });
    // places
    if (b.kind === 'session' && b.ath > 0) {
      b.zones.forEach(function (z) {
        for (var t = Math.max(F[0], z.from); t <= Math.min(F[1], z.to); t++) {
          var occ = (b.occ && b.occ[t]) || [];
          h += '<div class="fp-pos" style="grid-row:4;grid-column:' + (t - F[0] + 2) + '">';
          for (var k = 0; k < b.ath; k++) h += '<i' + (occ.indexOf(String.fromCharCode(65 + k)) >= 0 ? ' class="o"' : '') + '></i>';
          h += '</div>';
        }
      });
    }
    // faces
    b.zones.forEach(function (z) {
      if (!z.face || z.to < F[0] || z.from > F[1]) return;
      h += '<div class="fp-face" style="grid-row:5;' + span(z, F) + '" title="' + esc(z.face) + '"><i class="' + (/tri/i.test(z.face) ? 'tri' : 'one') + '"></i><span>' + esc(z.face) + '</span></div>';
    });
    return h + '</div>';
  }
  function span(z, F) { var a = Math.max(F[0], z.from), b = Math.min(F[1], z.to); return 'grid-column:' + (a - F[0] + 2) + ' / span ' + (b - a + 1); }

  function addBar(i, list) {
    if (!S.data.canWrite || S.edit) return '';
    return '<div class="fp-add' + (i === -1 ? ' first' : '') + '"><button type="button" class="fp-chip" data-act="new" data-p="train" data-i="' + i + '">+ Entraînement</button>'
      + '<button type="button" class="fp-chip" data-act="new" data-p="warm" data-i="' + i + '">+ Échauffement</button>'
      + '<button type="button" class="fp-chip" data-act="new" data-p="other" data-i="' + i + '">+ Autre phase</button></div>';
  }

  function dl(id, values) { return '<datalist id="' + id + '">' + (values || []).map(function (v) { return '<option value="' + esc(v) + '">'; }).join('') + '</datalist>'; }

  function editor(b) {
    var e = S.edit, d = e.draft, ch = S.data.choices || {};
    var h = '<div class="fp-ed">';
    if (e.kind === 'train') {
      h += '<div class="fp-row"><small>Titre</small><input class="t" data-f="title" value="' + esc(d.title) + '" placeholder="ex. : Entraînement" maxlength="255"></div>';
      h += '<div class="fp-row"><small>Précision</small><input data-f="sub" value="' + esc(d.sub) + '" placeholder="facultatif — ex. : archers qualifiés pour les finales" maxlength="255"></div>';
      h += '<div class="fp-row"><small>Horaire</small><select data-f="day">' + S.data.days.map(function (x) { return '<option value="' + x + '"' + (x === d.day ? ' selected' : '') + '>' + esc(dayLabel(x, true)) + '</option>'; }).join('') + '</select>'
        + '<input type="time" data-f="start" value="' + esc(d.start) + '"> durée <input type="number" min="0" max="1440" step="5" data-f="dur" value="' + esc(d.dur) + '"> min'
        + [15, 30, 45, 60].map(function (m) { return '<button type="button" class="fp-chip' + (+d.dur === m ? ' on' : '') + '" data-act="dur" data-v="' + m + '">' + m + '</button>'; }).join('') + '</div>';
      h += '<div class="fp-hint">Cette phase s’ajoute aussi au programme (Smart planning / Programmation de Ianseo).</div>';
    } else {
      h += '<div class="fp-hint">' + (b.manual ? 'Zones saisies à la main.' : 'Zones calculées par Ianseo à partir des archers placés : modifiez-les pour les figer.') + '</div>';
    }
    h += '<div class="fp-zones">';
    d.zones.forEach(function (z, i) {
      h += '<div class="fp-zone' + (e.zone === i ? ' sel' : '') + '" data-act="zone" data-z="' + i + '">'
        + '<span class="fp-lbl">Cibles</span>' + stepper(i, 'from', z.from) + '→' + stepper(i, 'to', z.to)
        + '<input data-zf="dist" data-z="' + i + '" value="' + esc(z.dist) + '" placeholder="distance" list="fp-dl-d" class="w-d">'
        + '<input data-zf="label" data-z="' + i + '" value="' + esc(z.label) + '" placeholder="pour qui (ex. : Arc classique)" list="fp-dl-l" class="w-l">'
        + '<input data-zf="face" data-z="' + i + '" value="' + esc(z.face) + '" placeholder="blason" list="fp-dl-f" class="w-f">'
        + '<button type="button" class="fp-x" data-act="zdel" data-z="' + i + '" title="Retirer cette zone">✕</button></div>';
    });
    h += '</div>' + dl('fp-dl-d', ch.dists) + dl('fp-dl-l', ch.labels) + dl('fp-dl-f', ch.faces);
    h += '<div class="fp-row"><button type="button" class="fp-chip" data-act="zadd">+ Zone</button>';
    if (e.kind === 'session' && b.manual) h += '<button type="button" class="fp-chip" data-act="auto">Revenir au calcul automatique</button>';
    h += '<span class="fp-sp"></span>';
    if (e.kind === 'train' && !e.isNew) h += '<button type="button" class="fp-btn bad" data-act="del">Supprimer la phase</button>';
    h += '<button type="button" class="fp-btn ghost" data-act="cancel">Annuler</button><button type="button" class="fp-btn" data-act="ok"' + (S.busy ? ' disabled' : '') + '>' + (S.busy ? 'Enregistrement…' : 'Enregistrer') + '</button></div>';
    return h + '</div>';
  }
  function stepper(i, f, v) {
    return '<span class="fp-step"><button type="button" data-act="step" data-z="' + i + '" data-f="' + f + '" data-v="-1">−</button><input type="number" min="1" data-zf="' + f + '" data-z="' + i + '" value="' + v + '"><button type="button" data-act="step" data-z="' + i + '" data-f="' + f + '" data-v="1">+</button></span>';
  }

  /* ---------- actions ---------- */
  function open(id, zone) {
    var b = (S.data.blocks || []).filter(function (x) { return x.id === id; })[0];
    if (!b) return;
    if (b.kind === 'finals' || b.kind === 'finwarm') {
      S.msg = 'Les finales se placent dans ' + (S.data.planif ? 'Planif finales' : 'Ianseo (Phases finales ▸ Programmation)') + '.';
      render();
      return;
    }
    if (b.kind === 'warm') { S.msg = 'L’échauffement utilise le terrain de son départ : modifiez le départ.'; render(); return; }
    if (!S.data.canWrite || !b.editable) return;
    S.edit = { id: b.id, kind: b.kind, isNew: false, zone: zone || 0, src: b.src, draft: {
      zones: clone(b.zones).map(function (z) { return { from: z.from, to: z.to, dist: z.dist || '', label: z.label || '', face: z.face || '' }; }),
      uid: (b.src || {}).uid || '', title: b.title, sub: b.sub || '', text: b.text || '', day: b.day, start: b.start, dur: b.dur
    } };
    S.err = ''; S.msg = '';
    render();
  }
  function newPhase(p, i) {
    var list = blocksOf(S.day), F = S.data.field, pr = PRESETS[p] || PRESETS.other;
    var start = i >= 0 && list[i] ? (list[i].end || list[i].start) : (list[0] ? addMin(list[0].start, -pr[1]) : '08:00');
    var dist = (S.data.choices.dists || [])[0] || '';
    S.edit = { id: 'new', kind: 'train', isNew: true, zone: 0, draft: {
      zones: [{ from: F[0], to: F[1], dist: dist, label: '', face: '' }], uid: '', title: pr[0], sub: '', text: '', day: S.day, start: start, dur: pr[1]
    } };
    S.err = '';
    render();
  }
  function freeSpot(zones) {
    var F = S.data.field, taken = {};
    zones.forEach(function (z) { for (var t = z.from; t <= z.to; t++) taken[t] = 1; });
    for (var t = F[0]; t <= F[1]; t++) if (!taken[t]) { var e = t; while (e + 1 <= F[1] && !taken[e + 1]) e++; return [t, e]; }
    var last = zones.length ? zones[zones.length - 1].to : 0;
    return [last + 1, last + 1];
  }
  function commit() {
    var e = S.edit, d = e.draft;
    var zones = d.zones.map(function (z) { var a = +z.from, b = +z.to; return { from: Math.min(a, b), to: Math.max(a, b), dist: z.dist, label: z.label, face: z.face }; });
    if (e.kind === 'train') save('train', { uid: d.uid, title: d.title, sub: d.sub, text: d.text, day: d.day, start: d.start, dur: +d.dur || 0, zones: zones });
    else save('session', Object.assign({}, e.src, { zones: zones }));
  }

  app.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-act]');
    if (!b || !app.contains(b) || S.drag) return;
    var a = b.getAttribute('data-act'), z = +b.getAttribute('data-z');
    if (a === 'day') { S.day = b.getAttribute('data-v'); S.edit = null; render(); }
    else if (a === 'open') open(b.getAttribute('data-id'), 0);
    else if (a === 'band') {
      var id = b.getAttribute('data-id');
      if (S.edit && S.edit.id === id) { S.edit.zone = z; render(); }
      else if (!S.edit) open(id, z);
    }
    else if (a === 'zone') { if (S.edit.zone !== z && ev.target.tagName !== 'INPUT') { S.edit.zone = z; render(); } }
    else if (a === 'new') newPhase(b.getAttribute('data-p'), +b.getAttribute('data-i'));
    else if (a === 'cancel') { S.edit = null; S.err = ''; render(); }
    else if (a === 'ok') commit();
    else if (a === 'step') {
      var zz = S.edit.draft.zones[z], f = b.getAttribute('data-f');
      zz[f] = Math.max(1, (+zz[f] || 1) + +b.getAttribute('data-v'));
      if (zz.from > zz.to) { if (f === 'from') zz.to = zz.from; else zz.from = zz.to; }
      S.edit.zone = z; render();
    }
    else if (a === 'zadd') {
      var sp = freeSpot(S.edit.draft.zones), last = S.edit.draft.zones[S.edit.draft.zones.length - 1] || {};
      S.edit.draft.zones.push({ from: sp[0], to: sp[1], dist: last.dist || (S.data.choices.dists || [])[0] || '', label: '', face: last.face || '' });
      S.edit.draft.zones.sort(function (x, y) { return x.from - y.from; });
      S.edit.zone = S.edit.draft.zones.length - 1; render();
    }
    else if (a === 'zdel') { S.edit.draft.zones.splice(z, 1); S.edit.zone = 0; render(); }
    else if (a === 'dur') { S.edit.draft.dur = +b.getAttribute('data-v'); render(); }
    else if (a === 'auto') { if (confirm('Effacer les zones saisies et laisser Ianseo les calculer à partir des archers placés ?')) save('session', Object.assign({}, S.edit.src, { zones: null }), 'Retour au calcul automatique de Ianseo.'); }
    else if (a === 'del') { if (confirm('Supprimer cette phase du terrain et du programme ?')) save('traindel', { uid: S.edit.draft.uid }, 'Phase supprimée.'); }
  });
  // typing never redraws the form (a redraw between press and release would swallow the click on
  // "Enregistrer"): the draft is updated and only the block above is redrawn, as a live preview
  function refreshBlock() {
    if (!S.edit) return;
    var col = colourer();
    blocksOf(S.day).forEach(function (b) {
      var html = block(b, col);
      if (b.id !== S.edit.id) return;
      var el = app.querySelector('.fp-blk.editing');
      if (el) el.outerHTML = html;
    });
  }
  app.addEventListener('input', function (ev) {
    if (!S.edit) return;
    var f = ev.target.getAttribute('data-f'), zf = ev.target.getAttribute('data-zf');
    if (f) S.edit.draft[f] = ev.target.value;
    if (zf) {
      var z = S.edit.draft.zones[+ev.target.getAttribute('data-z')];
      if (zf === 'from' || zf === 'to') {
        if (ev.target.value === '') return;
        z[zf] = Math.max(1, +ev.target.value || 1);
      } else z[zf] = ev.target.value;
    }
    if (f === 'title' || zf) refreshBlock();
  });
  app.addEventListener('keydown', function (ev) {
    if (S.edit && ev.key === 'Escape') { S.edit = null; render(); }
  });

  /* drag a band's edge: the target under the pointer becomes its first / last */
  app.addEventListener('pointerdown', function (ev) {
    var hd = ev.target.closest('[data-drag]');
    if (!hd || !S.edit) return;
    ev.preventDefault();
    var blk = hd.closest('.fp-blk');
    var nums = blk.querySelectorAll('.fp-n');
    S.drag = { z: +hd.getAttribute('data-z'), f: hd.getAttribute('data-drag'), rects: Array.prototype.map.call(nums, function (n) { return n.getBoundingClientRect(); }) };
    S.edit.zone = S.drag.z;
  });
  window.addEventListener('pointermove', function (ev) {
    if (!S.drag) return;
    var F = S.data.field, r = S.drag.rects, t = null;
    for (var i = 0; i < r.length; i++) if (ev.clientX >= r[i].left - 2 && ev.clientX <= r[i].right + 2) { t = F[0] + i; break; }
    if (t === null) t = ev.clientX < r[0].left ? F[0] : F[1];
    var z = S.edit.draft.zones[S.drag.z];
    if (S.drag.f === 'from') z.from = Math.min(t, z.to); else z.to = Math.max(t, z.from);
    render();
  });
  window.addEventListener('pointerup', function () { if (S.drag) setTimeout(function () { S.drag = null; }, 0); });

  load();
})();
