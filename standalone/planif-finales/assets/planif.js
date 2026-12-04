/* Planif finales — field view of the finals. Rows are time slots, columns the targets of the
   field; the phases of the events are dropped on them as blocks. Every change is saved and
   written into Ianseo (times, targets, archers per target) through api.php. */
(function () {
  'use strict';
  var CFG = window.PLANIF || {};
  var root = document.getElementById('pf-app');
  var S = null;        // last server state
  var P = null;        // plan being edited: {field:{from,to}, slots:[], blocks:[]}
  var EV = {};         // event key -> event
  var sel = null;      // selected block key "ev#phase"
  var status = '';     // '', 'saving', 'saved', 'error'
  var msg = null;
  var W = 32;          // pixels per target
  var saveTimer = null, inflight = false, again = false;
  var drag = null;
  var chain = null;    // {id, next: [slot ids]}: a slot whose time or duration just changed, and the
                       // slots that came after it that day before the change (offered to re-time)

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function b64(obj) { var s = unescape(encodeURIComponent(JSON.stringify(obj))); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function bkey(b) { return b.ev + '#' + b.phase; }
  function mins(t) { var p = String(t || '0:0').split(':'); return (+p[0]) * 60 + (+p[1]); }
  function hhmm(m) { m = ((m % 1440) + 1440) % 1440; return ('0' + Math.floor(m / 60)).slice(-2) + ':' + ('0' + (m % 60)).slice(-2); }
  function dayLabel(d) {
    var dt = new Date(d + 'T12:00:00');
    return isNaN(dt) ? d : ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'][dt.getDay()] + ' ' + ('0' + dt.getDate()).slice(-2) + '/' + ('0' + (dt.getMonth() + 1)).slice(-2);
  }
  function iso(dt) { return dt.getFullYear() + '-' + ('0' + (dt.getMonth() + 1)).slice(-2) + '-' + ('0' + dt.getDate()).slice(-2); }
  function nextDay(d) { var dt = new Date(d + 'T12:00:00'); dt.setDate(dt.getDate() + 1); return iso(dt); }
  // the competition's days and every day a slot is on, in order
  function knownDays() {
    var u = {};
    (S.days || []).forEach(function (d) { u[d] = 1; });
    P.slots.forEach(function (x) { if (x.date) u[x.date] = 1; });
    return Object.keys(u).sort();
  }
  // slots of the same day after slot s, in order
  function after(s) {
    var i = P.slots.indexOf(s);
    return P.slots.slice(i + 1).filter(function (x) { return x.date === s.date; });
  }
  // each following slot of the day starts when the one before ends (its configured duration)
  function chainFrom(s, next) {
    var t = mins(s.time) + (+s.len || 0), moved = 0;
    (next || after(s)).forEach(function (x) {
      if (t >= 1440) return;
      if (x.time !== hhmm(t)) { x.time = hhmm(t); moved++; }
      t += (+x.len || 0);
    });
    return moved;
  }
  function chainNext() {
    return chain ? chain.next.map(slotById).filter(function (x) { return x && x.id !== chain.id; }) : [];
  }
  function newId() { return 's' + Date.now().toString(36) + Math.floor(Math.random() * 1e4).toString(36); }
  function canWrite() { return S && S.canWrite; }

  // ---------- model ----------
  function phaseOf(evKey, ph) {
    var e = EV[evKey];
    if (!e) return null;
    for (var i = 0; i < e.phases.length; i++) if (e.phases[i].phase === ph) return e.phases[i];
    return null;
  }
  function phaseIndex(evKey, ph) {
    var e = EV[evKey];
    for (var i = 0; e && i < e.phases.length; i++) if (e.phases[i].phase === ph) return i;
    return -1;
  }
  function slotById(id) { for (var i = 0; i < P.slots.length; i++) if (P.slots[i].id === id) return P.slots[i]; return null; }
  function blockByKey(k) { for (var i = 0; i < P.blocks.length; i++) if (bkey(P.blocks[i]) === k) return P.blocks[i]; return null; }
  function nMatches(b) { var ph = phaseOf(b.ev, b.phase); return ph ? ph.pairs.length : 0; }
  function widthOf(n, ath, gap) {
    if (!n) return 1;
    return ath === 2 ? n + (n - 1) * gap : 2 * n + (n - 1) * gap;
  }
  function bwidth(b) { return widthOf(nMatches(b), b.ath, b.gap); }
  // targets used by each match: [[t1, t2|null], ...]
  function cells(b) {
    var out = [], t = b.start, n = nMatches(b);
    for (var i = 0; i < n; i++) {
      if (b.ath === 2) { out.push([t]); t += 1; } else { out.push([t, t + 1]); t += 2; }
      t += b.gap;
    }
    return out;
  }
  function used(b) { var u = {}; cells(b).forEach(function (c) { c.forEach(function (t) { u[t] = 1; }); }); return u; }
  function sortSlots() { P.slots.sort(function (a, b) { return (a.date + a.time).localeCompare(b.date + b.time); }); }

  // conflicts: same targets at overlapping times, or off the field; order: a phase before the one feeding it
  function analyse() {
    var bad = {}, warn = {};
    var list = P.blocks.map(function (b) {
      var s = slotById(b.slot);
      var t0 = s ? mins(s.time) : 0;
      return { b: b, d: s ? s.date : '', t0: t0, t1: t0 + Math.max(1, s ? +s.len : 1), u: used(b) };
    });
    list.forEach(function (x) {
      if (x.b.start < P.field.from || x.b.start + bwidth(x.b) - 1 > P.field.to) bad[bkey(x.b)] = 'Hors du terrain';
    });
    for (var i = 0; i < list.length; i++) for (var j = i + 1; j < list.length; j++) {
      var a = list[i], c = list[j];
      if (a.d !== c.d || a.t0 >= c.t1 || c.t0 >= a.t1) continue;
      for (var t in a.u) if (c.u[t]) { bad[bkey(a.b)] = bad[bkey(c.b)] = 'Cible ' + t + ' prise deux fois'; break; }
    }
    list.forEach(function (x) {
      var k = phaseIndex(x.b.ev, x.b.phase);
      list.forEach(function (y) {
        if (y.b.ev !== x.b.ev || y === x) return;
        if (phaseIndex(y.b.ev, y.b.phase) < k && (y.d + hhmm(y.t0)) >= (x.d + hhmm(x.t0))) warn[bkey(x.b)] = 'Avant la phase précédente';
      });
    });
    return { bad: bad, warn: warn };
  }

  // ---------- saving ----------
  function save() {
    clearTimeout(saveTimer);
    status = 'saving';
    drawStatus();
    saveTimer = setTimeout(send, 450);
  }
  function send() {
    if (inflight) { again = true; return; }
    inflight = true;
    var body = 'action=save&token=' + encodeURIComponent(CFG.token || '') + '&p=' + b64(P);
    var req = body.length > 6000
      ? fetch(CFG.api, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' }, body: body })
      : fetch(CFG.api + '?' + body, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    req.then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, message: 'Ianseo ne répond pas.' }; })
      .then(function (d) {
        inflight = false;
        if (again) { again = false; send(); return; }
        if (d.ok) {
          status = 'saved';
          S = d; index();
          drawStatus();
          redraw();
        } else {
          status = 'error';
          msg = d.message || 'Erreur.';
          load(); // back to what Ianseo has
        }
      });
  }
  function load() {
    return fetch(CFG.api + '?action=state', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) { fail(d.message || 'Erreur.'); return; }
        S = d; P = d.plan ? clone(d.plan) : null; index(); draw();
      })
      .catch(function () { fail('Ianseo ne répond pas : vérifiez la connexion.'); });
  }
  function index() { EV = {}; (S.events || []).forEach(function (e) { EV[e.key] = e; }); }

  // ---------- drawing ----------
  var HUES = [212, 145, 28, 280, 352, 188, 52, 248, 112, 320, 8, 168];
  function hueOf(evKey) {
    var e = EV[evKey];
    if (e && e.parent && EV[e.parent]) return hueOf(e.parent);
    var keys = (S.events || []).filter(function (x) { return !x.parent || !EV[x.parent]; }).map(function (x) { return x.key; });
    var i = keys.indexOf(evKey);
    return HUES[(i < 0 ? 0 : i) % HUES.length] + (i >= HUES.length ? 15 : 0);
  }

  function drawStatus() {
    var el = document.getElementById('pf-status');
    if (!el) return;
    var t = { saving: ['', 'Enregistrement…'], saved: ['ok', '✓ Dans Ianseo'], error: ['bad', 'Non enregistré'] }[status] || ['', ''];
    el.className = 'pf-status ' + t[0];
    el.textContent = t[1];
  }

  function drawPalette() {
    var box = document.getElementById('pf-pal');
    if (!box) return;
    var placed = {};
    P.blocks.forEach(function (b) { placed[bkey(b)] = slotById(b.slot); });
    var roots = S.events.filter(function (e) { return !e.parent || !EV[e.parent]; });
    var h = '';
    function places(e) {
      return e.size > 1 ? 'pl. ' + e.rank + '–' + (e.rank + e.size - 1) : (e.winnerBranch ? '' : 'perdants');
    }
    function evHtml(e, depth) {
      var child = depth > 0;
      var out = '<div class="pf-ev' + (child ? ' child' : '') + '" style="--h:' + hueOf(e.key) + ';--d:' + Math.min(depth, 4) + '">' +
        '<div class="pf-evh" title="' + esc(e.name) + '">' + (child ? '<span class="pf-sub">↳ ' + esc(places(e)) + '</span>' : '') +
        '<b>' + esc(e.code) + '</b>' + (e.team ? '<span class="pf-tag">Éq.</span>' : '') + '</div><div class="pf-chips">';
      e.phases.forEach(function (ph) {
        var k = e.key + '#' + ph.phase, s = placed[k];
        out += '<button type="button" class="pf-chip' + (s ? ' placed' : '') + (sel === k ? ' sel' : '') + '" data-drag="chip" data-ev="' + esc(e.key) + '" data-ph="' + ph.phase + '"' +
          ' title="' + esc(e.code + ' ' + ph.label + ' — ' + ph.pairs.length + ' duel(s)' + (s ? ' — ' + s.time : '')) + '">' +
          esc(ph.label.replace('Petite finale', 'Bronze')) + '<small>' + (s ? esc(s.time) : ph.pairs.length) + '</small></button>';
      });
      return out + '</div></div>';
    }
    // the whole tree: losers of the 1/8 (9-16), then their own losers (13-16), and so on
    var done = {};
    function tree(e, depth) {
      if (done[e.key]) return;
      done[e.key] = true;
      h += evHtml(e, depth);
      S.events.filter(function (c) { return c.parent === e.key; })
        .sort(function (a, b) { return (a.rank || 0) - (b.rank || 0); })
        .forEach(function (c) { tree(c, depth + 1); });
    }
    roots.forEach(function (e) { tree(e, 0); });
    box.innerHTML = h || '<p class="pf-muted pf-small">Aucune épreuve avec phases finales dans Ianseo.</p>';
  }

  function blockHtml(b, A) {
    var e = EV[b.ev], ph = phaseOf(b.ev, b.phase), k = bkey(b);
    var w = bwidth(b), n = nMatches(b);
    var inner = '';
    if (n) {
      var t = b.start, i;
      for (i = 0; i < n; i++) {
        // one duel: a box over its target(s), one dot per archer
        inner += '<span class="pf-m' + (b.ath === 2 ? ' two' : '') + '" style="width:' + ((b.ath === 2 ? 1 : 2) * W) + 'px">' +
          (b.ath === 2 ? '<i></i><i></i>' : '<i></i><b></b><i></i>') + '</span>';
        if (b.gap && i < n - 1) inner += '<span class="pf-g" style="width:' + W + 'px"></span>';
        t += (b.ath === 2 ? 1 : 2) + b.gap;
      }
    }
    var cls = 'pf-blk' + (A.bad[k] ? ' bad' : '') + ((S.drift || []).indexOf(k) >= 0 ? ' drift' : '') + (sel === k ? ' sel' : '') + (!n ? ' empty' : '');
    var tip = e.code + ' ' + ph.label + ' — ' + n + ' duel(s), cibles ' + b.start + '–' + (b.start + w - 1) + (A.bad[k] ? ' — ' + A.bad[k] : '') + (A.warn[k] ? ' — ' + A.warn[k] : '');
    return '<div class="' + cls + '" data-drag="blk" data-key="' + esc(k) + '" tabindex="0" style="--h:' + hueOf(b.ev) + ';left:' + ((b.start - P.field.from) * W) + 'px;width:' + (w * W) + 'px" title="' + esc(tip) + '">' +
      '<div class="pf-lbl"><b>' + esc(e.code) + '</b> ' + esc(ph.label === 'Petite finale' ? 'Bronze' : ph.label) + (A.warn[k] ? ' <span class="pf-warn">!</span>' : '') + '</div>' +
      '<div class="pf-cells">' + inner + '</div></div>';
  }

  function popHtml(b) {
    var w = bwidth(b), dis = canWrite() ? '' : ' disabled';
    var left = Math.max(0, Math.min((b.start - P.field.from) * W, (P.field.to - P.field.from + 1) * W - 250));
    return '<div class="pf-pop" style="left:' + left + 'px">' +
      '<span class="pf-seg" role="group" aria-label="Archers par cible">' +
        '<button type="button" data-act="ath" data-v="1"' + (b.ath === 1 ? ' class="on"' : '') + dis + ' title="Un archer par cible">●│●</button>' +
        '<button type="button" data-act="ath" data-v="2"' + (b.ath === 2 ? ' class="on"' : '') + dis + ' title="Deux archers sur la cible">●●</button></span>' +
      '<button type="button" class="pf-tog' + (b.gap ? ' on' : '') + '" data-act="gap"' + dis + ' title="Cible vide entre deux duels">␣ vide</button>' +
      '<span class="pf-muted pf-small">' + b.start + '→' + (b.start + w - 1) + '</span>' +
      '<button type="button" class="pf-x" data-act="unplace"' + dis + ' title="Retirer du terrain" aria-label="Retirer">×</button></div>';
  }

  function drawTimeline() {
    var box = document.getElementById('pf-tl');
    if (!box) return;
    var N = P.field.to - P.field.from + 1;
    var avail = box.clientWidth - 132 - 4;
    W = Math.max(24, Math.min(46, Math.floor(avail / N)));
    var A = analyse();
    var trackW = N * W;
    var h = '<div class="pf-grid" style="--w:' + W + 'px;width:' + (trackW + 132) + 'px">';
    h += '<div class="pf-row head"><div class="pf-when"></div><div class="pf-track" style="width:' + trackW + 'px">';
    for (var t = P.field.from; t <= P.field.to; t++) h += '<span class="pf-tn" style="width:' + W + 'px">' + t + '</span>';
    h += '</div></div>';
    var dis = canWrite() ? '' : ' disabled';
    var days = knownDays(), multi = days.length > 1, curDay = null;
    P.slots.forEach(function (s) {
      if (s.date !== curDay) {
        curDay = s.date;
        var out = (S.days || []).length && S.days.indexOf(s.date) < 0;
        h += '<div class="pf-row day" data-day="' + esc(s.date) + '"><div class="pf-when"><b>' + esc(dayLabel(s.date)) + '</b></div><div class="pf-dayctl">' +
          '<input type="date" data-act="day" data-day="' + esc(s.date) + '" value="' + esc(s.date) + '"' + dis + ' title="Changer le jour de tous ces créneaux" aria-label="Jour">' +
          (out ? '<span class="pf-pill warn">hors dates de la compétition</span>' : '') +
          (canWrite() ? '<button type="button" class="pf-btn ghost sm" data-act="addslot" data-day="' + esc(s.date) + '">+ Créneau</button>' +
            '<button type="button" class="pf-btn ghost sm" data-act="chainday" data-day="' + esc(s.date) + '" title="Tous les créneaux du jour s’enchaînent à partir du premier, selon leur durée">↓ Enchaîner le jour</button>' : '') +
          '</div></div>';
      }
      h += '<div class="pf-row" data-slot="' + esc(s.id) + '"><div class="pf-when">' +
        (multi ? '<select data-act="date" data-slot="' + esc(s.id) + '"' + dis + ' aria-label="Jour du créneau" title="Jour du créneau">' + days.map(function (d) { return '<option value="' + d + '"' + (d === s.date ? ' selected' : '') + '>' + esc(dayLabel(d).replace(/\.? .*/, '')) + ' ' + esc(d.slice(8)) + '</option>'; }).join('') + '</select>' : '') +
        '<input type="text" inputmode="numeric" maxlength="5" class="pf-time" data-act="time" data-slot="' + esc(s.id) + '" value="' + esc(s.time) + '"' + dis + ' aria-label="Heure">' +
        '<label class="pf-len"><input type="number" min="0" max="600" step="5" data-act="len" data-slot="' + esc(s.id) + '" value="' + s.len + '"' + dis + ' aria-label="Durée en minutes">′</label>' +
        (canWrite() ? '<button type="button" class="pf-x" data-act="delslot" data-slot="' + esc(s.id) + '" title="Supprimer le créneau" aria-label="Supprimer le créneau">×</button>' : '') +
        (canWrite() && chain && chain.id === s.id && chainNext().length ? '<button type="button" class="pf-btn sm pf-chain" data-act="chain" data-slot="' + esc(s.id) + '" title="Les créneaux suivants du jour s’enchaînent : chacun commence à la fin du précédent (sa durée)">↓ Décaler la suite (' + chainNext().length + ')</button>' : '') +
        '</div><div class="pf-track" data-track="' + esc(s.id) + '" style="width:' + trackW + 'px">';
      P.blocks.forEach(function (b) { if (b.slot === s.id) h += blockHtml(b, A); });
      var sb = sel && blockByKey(sel);
      if (sb && sb.slot === s.id) h += popHtml(sb);
      h += '</div></div>';
    });
    if (canWrite()) {
      h += '<div class="pf-row new"><div class="pf-when"><button type="button" class="pf-btn ghost sm" data-act="addslot">+ Créneau</button>' +
        (P.slots.length ? '<button type="button" class="pf-btn ghost sm" data-act="addday" title="Une nouvelle journée, après la dernière">+ Jour</button>' : '') + '</div>' +
        '<div class="pf-track" data-track="__new" style="width:' + trackW + 'px"><span>' + (P.slots.length ? '' : 'Glissez une phase ici') + '</span></div></div>';
    }
    h += '</div>';
    box.innerHTML = h;
    var nb = Object.keys(A.bad).length, nd = (S.drift || []).length;
    var al = document.getElementById('pf-alert');
    if (al) al.innerHTML = (nb ? '<span class="pf-pill bad">' + nb + ' bloc(s) en conflit</span> ' : '') +
      (nd ? '<button type="button" class="pf-btn sm" data-act="rewrite" title="Modifié dans Ianseo depuis : réécrire ce plan">↻ ' + nd + ' bloc(s) à réécrire</button>' : '');
  }

  function draw() {
    if (!S) return;
    if (!S.tournament) { root.innerHTML = '<div class="pf-card">Ouvrez d’abord une compétition dans Ianseo.</div>'; return; }
    var dis = canWrite() ? '' : ' disabled';
    var h = '<div class="pf-top"><h1>Planif finales</h1><span class="pf-muted pf-small">' + esc(S.tournament.code + ' — ' + S.tournament.name) + '</span>' +
      '<span class="pf-sp"></span><span id="pf-alert"></span><span id="pf-status" class="pf-status"></span>' +
      '<label class="pf-field" title="Cibles du terrain">Cibles <input type="number" min="1" max="999" data-act="from" value="' + P.field.from + '"' + dis + '> → <input type="number" min="1" max="999" data-act="to" value="' + P.field.to + '"' + dis + '></label></div>';
    if (msg) h += '<div class="pf-msg bad" role="alert"><span>' + esc(msg) + '</span><button type="button" class="pf-x" data-act="closemsg" aria-label="Fermer">×</button></div>';
    else if (S.locked) h += '<div class="pf-msg warn"><span>Compétition verrouillée dans Ianseo : lecture seule.</span></div>';
    else if (!S.canWrite) h += '<div class="pf-msg warn"><span>Lecture seule (droit « Programmation »).</span></div>';
    else if (S.imported && !draw.seenImport) { draw.seenImport = true; h += '<div class="pf-msg"><span>Repris de la programmation actuelle d’Ianseo.</span><button type="button" class="pf-x" data-act="closemsg" aria-label="Fermer">×</button></div>'; }
    h += '<div class="pf-main"><aside class="pf-pal" id="pf-pal" aria-label="Phases à placer"></aside><section class="pf-tl" id="pf-tl"></section></div>';
    root.innerHTML = h;
    drawPalette();
    drawTimeline();
    drawStatus();
  }
  function redraw() { drawPalette(); drawTimeline(); }

  function fail(t) {
    root.innerHTML = '<div class="pf-card" role="alert"><b>La page ne s’affiche pas.</b><p>' + esc(t) + '</p><button type="button" class="pf-btn" onclick="location.reload()">Recharger</button></div>';
  }

  // ---------- edits ----------
  function addSlot(day) {
    var pool = day ? P.slots.filter(function (x) { return x.date === day; }) : P.slots;
    var last = pool[pool.length - 1];
    var s = { id: newId(), date: day || (last ? last.date : (S.days[0] || iso(new Date()))), time: last ? hhmm(mins(last.time) + (+last.len || 30)) : '09:00', len: last ? (+last.len || 30) : 30 };
    if (last && mins(last.time) + (+last.len || 30) >= 1440) {
      s.date = nextDay(last.date); s.time = '09:00';
    }
    P.slots.push(s);
    sortSlots();
    return s;
  }
  function place(evKey, ph, slotId, start, from) {
    var b = from ? blockByKey(from) : null;
    if (slotId === '__new') slotId = addSlot().id;
    if (!b) {
      var info = phaseOf(evKey, ph);
      b = { ev: evKey, phase: ph, slot: slotId, start: start, ath: info ? info.ath : 1, gap: 0 };
      P.blocks.push(b);
    }
    b.slot = slotId;
    b.start = Math.max(P.field.from, start);
    sel = bkey(b);
    redraw(); save();
  }
  // a click on a phase not yet placed: first free targets of the selected block's slot, else the
  // last slot, else a new one
  function autoPlace(evKey, ph) {
    var cur = sel && blockByKey(sel);
    var slot = cur ? cur.slot : (P.slots.length ? P.slots[P.slots.length - 1].id : '__new');
    if (slot !== '__new') {
      var info = phaseOf(evKey, ph), probe = { ev: evKey, phase: ph, slot: slot, start: P.field.from, ath: info ? info.ath : 1, gap: 0 };
      var keep = P.blocks;
      for (var t = P.field.from; t <= P.field.to; t++) {
        probe.start = t;
        P.blocks = keep.concat([probe]);
        var A = analyse();
        P.blocks = keep;
        if (!A.bad[bkey(probe)]) { place(evKey, ph, slot, t, null); return; }
      }
      slot = '__new';
    }
    place(evKey, ph, slot, P.field.from, null);
  }
  function unplace(k) {
    P.blocks = P.blocks.filter(function (b) { return bkey(b) !== k; });
    if (sel === k) sel = null;
    redraw(); save();
  }

  // ---------- drag & drop (pointer events: mouse, pen, touch) ----------
  function trackAt(x, y) {
    var el = document.elementFromPoint(x, y);
    var tr = el && el.closest ? el.closest('[data-track]') : null;
    if (tr) return tr;
    var pal = el && el.closest ? el.closest('#pf-pal') : null;
    return pal ? 'palette' : null;
  }
  function previewAt(x, y) {
    var tr = trackAt(x, y);
    var old = document.querySelector('.pf-prev');
    if (old) old.parentNode.removeChild(old);
    document.querySelectorAll('.pf-row.over').forEach(function (r) { r.classList.remove('over'); });
    drag.target = null;
    if (!tr || tr === 'palette') { drag.ghost.classList.toggle('out', tr === 'palette' && !!drag.from); return; }
    drag.ghost.classList.remove('out');
    var r = tr.getBoundingClientRect();
    var start = P.field.from + Math.floor((x - r.left) / W) - drag.grab;
    start = Math.max(P.field.from, Math.min(P.field.to, start));
    var slot = tr.getAttribute('data-track');
    drag.target = { slot: slot, start: start };
    tr.parentNode.classList.add('over');
    if (slot === '__new') return;
    var probe = { ev: drag.ev, phase: drag.ph, slot: slot, start: start, ath: drag.ath, gap: drag.gap };
    var saveBlocks = P.blocks;
    P.blocks = P.blocks.filter(function (b) { return bkey(b) !== drag.from; }).concat([probe]);
    var A = analyse();
    P.blocks = saveBlocks;
    var p = document.createElement('div');
    p.className = 'pf-prev' + (A.bad[bkey(probe)] ? ' bad' : '');
    p.style.left = ((start - P.field.from) * W) + 'px';
    p.style.width = (widthOf(drag.n, drag.ath, drag.gap) * W) + 'px';
    tr.appendChild(p);
  }
  root.addEventListener('pointerdown', function (ev) {
    if (ev.button > 0 || !canWrite()) return;
    var el = ev.target.closest ? ev.target.closest('[data-drag]') : null;
    if (!el || ev.target.closest('.pf-pop')) return;
    var isBlk = el.getAttribute('data-drag') === 'blk';
    var b = isBlk ? blockByKey(el.getAttribute('data-key')) : null;
    var evKey = b ? b.ev : el.getAttribute('data-ev'), ph = b ? b.phase : +el.getAttribute('data-ph');
    if (!b) b = blockByKey(evKey + '#' + ph); // a placed chip drags its block
    var info = phaseOf(evKey, ph);
    var grab = 0;
    if (isBlk) grab = Math.floor((ev.clientX - el.getBoundingClientRect().left) / W);
    drag = { el: el, x: ev.clientX, y: ev.clientY, moved: false, ev: evKey, ph: ph, from: b ? bkey(b) : null, grab: grab,
      ath: b ? b.ath : (info ? info.ath : 1), gap: b ? b.gap : 0, n: info ? info.pairs.length : 0, pid: ev.pointerId };
  });
  window.addEventListener('pointermove', function (ev) {
    if (!drag || ev.pointerId !== drag.pid) return;
    if (!drag.moved) {
      if (Math.abs(ev.clientX - drag.x) + Math.abs(ev.clientY - drag.y) < 5) return;
      drag.moved = true;
      var g = document.createElement('div');
      g.className = 'pf-ghost';
      g.style.setProperty('--h', hueOf(drag.ev));
      g.textContent = EV[drag.ev].code + ' ' + phaseOf(drag.ev, drag.ph).label;
      document.body.appendChild(g);
      drag.ghost = g;
      document.body.classList.add('pf-dragging');
    }
    ev.preventDefault();
    drag.ghost.style.left = (ev.clientX + 10) + 'px';
    drag.ghost.style.top = (ev.clientY + 8) + 'px';
    previewAt(ev.clientX, ev.clientY);
  }, { passive: false });
  function endDrag(ev, cancel) {
    if (!drag || (ev && ev.pointerId !== drag.pid)) return;
    var d = drag; drag = null;
    document.body.classList.remove('pf-dragging');
    if (d.ghost) d.ghost.parentNode.removeChild(d.ghost);
    var p = document.querySelector('.pf-prev'); if (p) p.parentNode.removeChild(p);
    document.querySelectorAll('.pf-row.over').forEach(function (r) { r.classList.remove('over'); });
    if (cancel) return;
    if (!d.moved) { // click: select
      var k = d.ev + '#' + d.ph;
      if (blockByKey(k)) { sel = (sel === k && d.el.classList.contains('pf-chip')) ? null : k; redraw(); var f = document.querySelector('.pf-blk.sel'); if (f) { f.focus({ preventScroll: true }); f.scrollIntoView({ block: 'nearest', inline: 'nearest' }); } }
      else autoPlace(d.ev, d.ph);
      return;
    }
    if (d.target) place(d.ev, d.ph, d.target.slot, d.target.start, d.from);
    else if (d.from && trackAt(ev.clientX, ev.clientY) === 'palette') unplace(d.from);
  }
  window.addEventListener('pointerup', function (ev) { endDrag(ev, false); });
  window.addEventListener('pointercancel', function (ev) { endDrag(ev, true); });

  // ---------- other events ----------
  root.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('[data-act]') : null;
    if (!b) {
      if (sel && !ev.target.closest('.pf-blk, .pf-chip, .pf-pop')) { sel = null; redraw(); }
      return;
    }
    var act = b.getAttribute('data-act'), blk = sel && blockByKey(sel);
    if (act !== 'chain') chain = null;
    if (act === 'chain' || act === 'chainday') {
      var first = act === 'chain' ? slotById(b.getAttribute('data-slot'))
        : P.slots.filter(function (x) { return x.date === b.getAttribute('data-day'); })[0];
      var next = act === 'chain' ? chainNext() : null;
      chain = null;
      if (first) chainFrom(first, next);
      sortSlots(); redraw(); save();
      return;
    }
    if (act === 'closemsg') { msg = null; draw(); }
    else if (act === 'addslot') { addSlot(b.getAttribute('data-day') || ''); redraw(); save(); }
    else if (act === 'addday') {
      var ds = knownDays(), lastDay = P.slots[P.slots.length - 1].date;
      var nd = ds.filter(function (d) { return d > lastDay; })[0] || nextDay(lastDay);
      var first = P.slots.filter(function (x) { return x.date === lastDay; })[0];
      P.slots.push({ id: newId(), date: nd, time: first ? first.time : '09:00', len: first ? (+first.len || 30) : 30 });
      sortSlots(); redraw(); save();
    }
    else if (act === 'rewrite') { S.drift = []; redraw(); save(); }
    else if (act === 'delslot') {
      var id = b.getAttribute('data-slot');
      var n = P.blocks.filter(function (x) { return x.slot === id; }).length;
      if (n && !window.confirm('Supprimer ce créneau et ses ' + n + ' bloc(s) ?')) return;
      P.slots = P.slots.filter(function (s) { return s.id !== id; });
      P.blocks = P.blocks.filter(function (x) { return x.slot !== id; });
      redraw(); save();
    }
    else if (act === 'ath' && blk) { blk.ath = +b.getAttribute('data-v'); redraw(); save(); }
    else if (act === 'gap' && blk) { blk.gap = blk.gap ? 0 : 1; redraw(); save(); }
    else if (act === 'unplace' && blk) unplace(sel);
  });
  root.addEventListener('change', function (ev) {
    var t = ev.target, act = t.getAttribute('data-act');
    if (act === 'from' || act === 'to') {
      var v = parseInt(t.value, 10);
      if (!(v >= 1 && v <= 999)) { t.value = P.field[act]; return; }
      P.field[act] = v;
      if (P.field.to < P.field.from) P.field.to = P.field.from;
      redraw(); save();
      return;
    }
    if (act === 'day') {
      var from = t.getAttribute('data-day');
      if (!/^\d{4}-\d{2}-\d{2}$/.test(t.value)) { t.value = from; return; }
      P.slots.forEach(function (x) { if (x.date === from) x.date = t.value; });
      sortSlots(); redraw(); save();
      return;
    }
    var s = slotById(t.getAttribute('data-slot') || '');
    if (!s) return;
    var before = after(s).map(function (x) { return x.id; });
    if (act === 'time') {
      var m = String(t.value).trim().match(/^(\d{1,2})\s*[:hH.]?\s*(\d{2})?$/);
      if (!m || +m[1] > 23 || +(m[2] || 0) > 59) { t.value = s.time; return; }
      s.time = ('0' + m[1]).slice(-2) + ':' + (m[2] || '00');
    }
    else if (act === 'len') s.len = Math.max(0, Math.min(600, parseInt(t.value, 10) || 0));
    if (act === 'time' || act === 'len') chain = { id: s.id, next: chain && chain.id === s.id ? chain.next : before };
    else if (act === 'date') s.date = t.value;
    else return;
    sortSlots(); redraw(); save();
  });
  document.addEventListener('keydown', function (ev) {
    if (!sel || !canWrite() || /INPUT|SELECT|TEXTAREA/.test((document.activeElement || {}).tagName || '')) return;
    var b = blockByKey(sel);
    if (!b) return;
    var i = P.slots.indexOf(slotById(b.slot));
    if (ev.key === 'ArrowLeft' && b.start > P.field.from) b.start--;
    else if (ev.key === 'ArrowRight' && b.start < P.field.to) b.start++;
    else if (ev.key === 'ArrowUp' && i > 0) b.slot = P.slots[i - 1].id;
    else if (ev.key === 'ArrowDown' && i < P.slots.length - 1) b.slot = P.slots[i + 1].id;
    else if (ev.key === 'Delete' || ev.key === 'Backspace') { unplace(sel); ev.preventDefault(); return; }
    else if (ev.key === 'Escape') { sel = null; redraw(); return; }
    else return;
    ev.preventDefault();
    redraw(); save();
    var f = document.querySelector('.pf-blk.sel'); if (f) f.focus({ preventScroll: true });
  });
  var rz = null;
  window.addEventListener('resize', function () { clearTimeout(rz); rz = setTimeout(function () { if (P) drawTimeline(); }, 150); });

  load();
})();
