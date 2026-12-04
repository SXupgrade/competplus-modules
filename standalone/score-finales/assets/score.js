/* Score finales — the finals on a field view. One time slot at a time, each match stands at its
   targets and is scored end by end; every match is saved on its own and Ianseo decides the
   winner and moves it on (api.php). */
(function () {
  'use strict';
  var CFG = window.SCOREF || {};
  var root = document.getElementById('sf-app');
  var S = null;          // last server state
  var BY = {};           // match key -> match
  var EVK = [];          // root event keys, for the colours (same as Planif finales)
  var slot = null;       // current slot key
  var drafts = {};       // match key -> {a, b, v}
  var timers = {};       // match key -> save timer
  var inflight = {};     // match key -> draft version being sent
  var msg = null;
  var modePref = {};     // match key -> 'res' | 'ends' chosen with the match's button
  var modeDefault = recall('sf-mode') === 'res' ? 'res' : 'ends'; // for matches with nothing typed yet
  var lsKey = 'sf-slot';

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function b64(obj) { var s = unescape(encodeURIComponent(JSON.stringify(obj))); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function dayLabel(d) {
    var dt = new Date(d + 'T12:00:00');
    return isNaN(dt) ? d : ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'][dt.getDay()] + ' ' + ('0' + dt.getDate()).slice(-2) + '/' + ('0' + (dt.getMonth() + 1)).slice(-2);
  }
  function store(k, v) { try { if (v == null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { /* private mode */ } }
  function recall(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }

  // ---------- rules (mirror lib/score.php and Ianseo's move2NextPhase) ----------
  function side(M, s) { var d = drafts[M.key]; return d ? d[s] : M[s]; }
  // 'res': only the final result is typed (set points, or total in cumulative); 'ends': end by end.
  // A match already in Ianseo with a result but no end scores opens as 'res'.
  function modeOf(M) {
    if (drafts[M.key]) return drafts[M.key].mode;
    if (modePref[M.key]) return modePref[M.key];
    var a = M.a, b = M.b;
    if (a.ends.length || b.ends.length) return 'ends';
    return a.sets || b.sets || a.score || b.score || a.win || b.win ? 'res' : modeDefault;
  }
  function resOf(M, s) {
    var d = drafts[M.key];
    if (d) return d[s].res;
    var x = M[s], v = M.p.mode === 1 ? x.sets : x.score;
    return modeOf(M) === 'res' && (v || x.win || M.a.sets || M.b.sets || M.a.score || M.b.score) ? v : '';
  }
  function maxRes(M) { return M.p.mode === 1 ? 2 * M.p.ends + 1 : M.p.ends * M.p.maxEnd; }
  function filled(e) { return e.filter(function (v) { return v !== ''; }).length; }
  function sum(e) { return e.reduce(function (t, v) { return t + (v === '' ? 0 : +v); }, 0); }
  function sets(a, b) {
    var r = { a: 0, b: 0, pa: [], pb: [] };
    for (var i = 0; i < Math.min(a.length, b.length); i++) {
      var x = a[i], y = b[i];
      if (x === '' || y === '') { r.pa.push(null); r.pb.push(null); continue; }
      if (+x > +y) { r.a += 2; r.pa.push(2); r.pb.push(0); }
      else if (+x < +y) { r.b += 2; r.pa.push(0); r.pb.push(2); }
      else { r.a++; r.b++; r.pa.push(1); r.pb.push(1); }
    }
    return r;
  }
  function soValue(M, arr) {
    var map = {};
    M.p.target.forEach(function (t) { map[t.p] = t.v; });
    return arr.reduce(function (t, v) { return t + (map[v] || 0); }, 0);
  }
  // {stage: todo|live|so|done, win: 'a'|'b'|null, ta, tb (shown totals), pa, pb (set points by end)}
  function outcome(M) {
    var A = side(M, 'a'), B = side(M, 'b'), p = M.p, r = { stage: 'todo', win: null, pa: [], pb: [] };
    if (modeOf(M) === 'res') return outcomeRes(M, A, B);
    var st = p.mode === 1 ? sets(A.ends, B.ends) : null;
    r.ta = st ? st.a : sum(A.ends);
    r.tb = st ? st.b : sum(B.ends);
    if (st) { r.pa = st.pa; r.pb = st.pb; }
    if (A.irm || B.irm) { r.stage = 'done'; r.win = A.irm && B.irm ? null : (A.irm ? 'b' : 'a'); return r; }
    if (!filled(A.ends) && !filled(B.ends)) return r;
    var all = filled(A.ends) === p.ends && filled(B.ends) === p.ends;
    if (st && (st.a > p.ends || st.b > p.ends)) { r.stage = 'done'; r.win = st.a > st.b ? 'a' : 'b'; return r; }
    if (!all) { r.stage = 'live'; return r; }
    if (!st && r.ta !== r.tb) { r.stage = 'done'; r.win = r.ta > r.tb ? 'a' : 'b'; return r; }
    r.stage = 'so';
    var n = A.tb.length;
    if (n && n === B.tb.length && n % p.so === 0) {
      var x = soValue(M, A.tb), y = soValue(M, B.tb);
      if (x !== y) r.win = x > y ? 'a' : 'b';
      else if (A.cl !== B.cl) r.win = A.cl ? 'a' : 'b';
    } else if (A.cl !== B.cl && n && n === B.tb.length) {
      r.win = A.cl ? 'a' : 'b';
    }
    if (r.win) {
      r.stage = 'done';
      if (st) { if (r.win === 'a') r.ta++; else r.tb++; }
    }
    return r;
  }
  function soWinner(M, A, B) {
    var n = A.tb.length, p = M.p;
    if (n && n === B.tb.length && n % p.so === 0) {
      var x = soValue(M, A.tb), y = soValue(M, B.tb);
      if (x !== y) return x > y ? 'a' : 'b';
    }
    if (n && n === B.tb.length && A.cl !== B.cl) return A.cl ? 'a' : 'b';
    return null;
  }
  function outcomeRes(M, A, B) {
    var x = resOf(M, 'a'), y = resOf(M, 'b'), r = { stage: 'todo', win: null, pa: [], pb: [], ta: x, tb: y };
    if (A.irm || B.irm) { r.stage = 'done'; r.win = A.irm && B.irm ? null : (A.irm ? 'b' : 'a'); return r; }
    if (x === '' && y === '') return r;
    if (x === '' || y === '') { r.stage = 'live'; return r; }
    var tie = +x === +y || (M.p.mode === 1 && Math.abs(x - y) === 1 && A.tb.length > 0);
    if (!tie) { r.stage = 'done'; r.win = +x > +y ? 'a' : 'b'; return r; }
    r.stage = 'so';
    var w = soWinner(M, A, B);
    if (w) {
      r.stage = 'done'; r.win = w;
      if (M.p.mode === 1 && +x === +y) { if (w === 'a') r.ta = +x + 1; else r.tb = +y + 1; }
    }
    return r;
  }
  function editable(M) {
    return S.canWrite[M.team] && M.a.id > 0 && M.b.id > 0 && !M.a.arrows && !M.b.arrows;
  }

  // ---------- slots ----------
  function slotKey(M) { return M.time ? M.date + ' ' + M.time : '~'; }
  function slotLabel(k) {
    if (k === '~') return 'Sans horaire';
    var p = k.split(' ');
    var days = {};
    (S.matches || []).forEach(function (m) { if (m.date) days[m.date] = 1; });
    return (Object.keys(days).length > 1 ? dayLabel(p[0]) + ' ' : '') + p[1].replace(':', 'h');
  }
  function slots() {
    var out = [], seen = {};
    S.matches.forEach(function (M) {
      var k = slotKey(M);
      if (!seen[k]) { seen[k] = { key: k, n: 0, done: 0, live: 0 }; out.push(seen[k]); }
      seen[k].n++;
      var o = outcome(M).stage;
      if (o === 'done') seen[k].done++;
      else if (o !== 'todo') seen[k].live++;
    });
    out.sort(function (a, b) { return a.key === '~' ? 1 : b.key === '~' ? -1 : a.key.localeCompare(b.key); });
    return out;
  }
  function pickSlot(list) {
    var keep = slot || recall(lsKey);
    for (var i = 0; i < list.length; i++) if (list[i].key === keep) return keep;
    for (i = 0; i < list.length; i++) if (list[i].done < list[i].n && list[i].key !== '~') return list[i].key;
    return list.length ? list[0].key : null;
  }

  // ---------- colours ----------
  var HUES = [212, 145, 28, 280, 352, 188, 52, 248, 112, 320, 8, 168];
  function index() {
    BY = {};
    if (S.tournament) lsKey = 'sf-slot-' + S.tournament.code;
    var evs = {}, list = [];
    S.matches.forEach(function (M) {
      BY[M.key] = M;
      var k = M.team + '|' + M.ev;
      if (!evs[k]) { evs[k] = M; list.push(M); }
    });
    list.sort(function (a, b) { return a.team - b.team || a.progr - b.progr || (a.ev < b.ev ? -1 : 1); });
    EVK = list.filter(function (M) { return !M.parent || !evs[M.team + '|' + M.parent]; }).map(function (M) { return M.team + '|' + M.ev; });
    S.evs = evs;
  }
  function hueOf(M) {
    var k = M.team + '|' + M.ev;
    if (M.parent && S.evs[M.team + '|' + M.parent]) k = M.team + '|' + M.parent;
    var i = EVK.indexOf(k);
    return HUES[(i < 0 ? 0 : i) % HUES.length] + (i >= HUES.length ? 15 : 0);
  }

  // ---------- drawing ----------
  var STAGE = { todo: 'à tirer', live: 'en cours', so: 'barrage', done: 'terminé' };
  function tgLabel(M, s) {
    var at = M.at[s === 'a' ? 0 : 1];
    return at.t ? at.t + (at.l || '') : '—';
  }
  function lineHtml(M, s, o, can, so) {
    var d = side(M, s), who = M[s], other = s === 'a' ? 'b' : 'a';
    var p = M.p, cls = 'sf-line';
    if (o.win === s) cls += ' win';
    if (o.win === other) cls += ' lose';
    if (d.irm) cls += ' irm';
    var h = '<div class="' + cls + '" data-side="' + s + '">' +
      '<span class="sf-tg num">' + esc(tgLabel(M, s)) + '</span>' +
      '<span class="sf-who">' + (who.id ? '<b>' + esc(who.name) + '</b>' + (M.team ? '' : ' <small>' + esc(who.club) + '</small>') : '<i class="sf-muted">à venir</i>') +
      (can && who.id ? '<button type="button" class="sf-irm' + (d.irm ? ' on' : '') + '" data-act="irm" data-k="' + esc(M.key) + '" data-s="' + s + '" title="Abandon (DNF) : l’adversaire gagne">abd.</button>' : '') +
      '</span><span class="sf-ends">';
    var pts = s === 'a' ? o.pa : o.pb, res = modeOf(M) === 'res';
    if (res) {
      h += '<input class="sf-in res num" inputmode="numeric" maxlength="3" autocomplete="off" data-k="' + esc(M.key) + '" data-s="' + s + '" data-f="r0" value="' + esc(resOf(M, s)) + '" placeholder="' + (p.mode === 1 ? 'sets' : 'total') + '" aria-label="' + esc((who.name || '') + (p.mode === 1 ? ' points de set' : ' total')) + '"' + (can ? '' : ' disabled') + '>';
    }
    for (var i = 0; !res && i < p.ends; i++) {
      var v = d.ends[i] == null ? '' : d.ends[i];
      var q = pts[i];
      var tint = q === 2 ? ' w' : q === 1 ? ' d' : q === 0 ? ' l' : '';
      h += '<input class="sf-in num' + tint + '" inputmode="numeric" maxlength="2" autocomplete="off" data-k="' + esc(M.key) + '" data-s="' + s + '" data-f="e' + i + '" value="' + esc(v) + '" placeholder="' + (i + 1) + '" aria-label="' + esc((who.name || '') + ' volée ' + (i + 1)) + '"' + (can ? '' : ' disabled') + '>';
    }
    h += '</span>';
    if (so) {
      h += '<span class="sf-so">';
      var n = Math.max(p.so, Math.ceil(Math.max(d.tb.length, side(M, other).tb.length, 1) / p.so) * p.so);
      if (d.tb.length >= n && side(M, other).tb.length >= n && o.stage === 'so') n += p.so;
      for (var j = 0; j < n; j++) {
        h += '<input class="sf-in so" maxlength="2" autocomplete="off" autocapitalize="characters" data-k="' + esc(M.key) + '" data-s="' + s + '" data-f="t' + j + '" value="' + esc(d.tb[j] || '') + '" placeholder="B" aria-label="Barrage flèche ' + (j + 1) + '"' + (can ? '' : ' disabled') + '>';
      }
      h += '<button type="button" class="sf-cl' + (d.cl ? ' on' : '') + '" data-act="cl" data-k="' + esc(M.key) + '" data-s="' + s + '" title="Plus près du centre"' + (can ? '' : ' disabled') + '>◎</button></span>';
    }
    var tot = res ? (o.stage === 'done' && String(s === 'a' ? o.ta : o.tb) !== String(resOf(M, s)) ? (s === 'a' ? o.ta : o.tb) : '')
      : (filled(d.ends) || o.stage === 'done' ? (s === 'a' ? o.ta : o.tb) : '');
    h += '<span class="sf-tot num">' + tot + '</span>' +
      '<span class="sf-mark">' + (o.win === s ? '✓' : '') + '</span></div>';
    return h;
  }
  function matchHtml(M) {
    var o = outcome(M), can = editable(M);
    var so = o.stage === 'so' || side(M, 'a').tb.length || side(M, 'b').tb.length;
    var pend = drafts[M.key] ? (inflight[M.key] != null ? 'saving' : 'dirty') : '';
    var note = M.a.arrows || M.b.arrows ? 'saisi flèche par flèche dans Ianseo' : (!S.canWrite[M.team] ? 'lecture seule' : '');
    return '<section class="sf-m st-' + o.stage + (pend ? ' ' + pend : '') + '" data-k="' + esc(M.key) + '" style="--h:' + hueOf(M) + '">' +
      '<header><span class="sf-ev" title="' + esc(M.evName) + '">' + esc(M.ev) + '</span><span class="sf-ph">' + esc(M.phase) + '</span>' +
      (note ? '<span class="sf-note">' + esc(note) + '</span>' : '') +
      (can ? '<button type="button" class="sf-mode" data-act="mode" data-k="' + esc(M.key) + '" title="' + (modeOf(M) === 'res' ? 'Saisir volée par volée' : 'Saisir seulement le résultat final') + '">' + (modeOf(M) === 'res' ? 'par volées' : 'résultat seul') + '</button>' : '') +
      '<span class="sf-st">' + (pend === 'saving' ? 'enregistrement…' : pend === 'dirty' ? '…' : STAGE[o.stage]) + '</span></header>' +
      lineHtml(M, 'a', o, can, so) + lineHtml(M, 'b', o, can, so) + '</section>';
  }
  function minTarget(M) { return Math.min(M.at[0].t || 9999, M.at[1].t || 9999); }
  function maxTarget(M) { return Math.max(M.at[0].t || 0, M.at[1].t || 0); }
  function fieldHtml() {
    var list = S.matches.filter(function (M) { return slotKey(M) === slot; });
    if (!list.length) return '<p class="sf-muted">Aucun match.</p>';
    list.sort(function (x, y) { return minTarget(x) - minTarget(y) || (x.key < y.key ? -1 : 1); });
    var h = '', last = 0;
    list.forEach(function (M) {
      var t0 = minTarget(M);
      if (last && t0 < 9999 && t0 > last + 1) {
        h += '<div class="sf-gap num">' + (t0 - last - 1 > 1 ? (last + 1) + '–' + (t0 - 1) : (last + 1)) + '</div>';
      }
      h += matchHtml(M);
      if (t0 < 9999) last = Math.max(last, maxTarget(M));
    });
    return h;
  }
  function draw() {
    if (!S.tournament) {
      root.innerHTML = '<div class="sf-card"><b>Aucune compétition ouverte.</b><p>Ouvrez une compétition dans Ianseo.</p></div>';
      return;
    }
    var list = slots();
    if (!list.length) {
      root.innerHTML = head() + '<div class="sf-card"><b>Aucun match de phases finales.</b><p class="sf-muted">Les tableaux se remplissent dans Ianseo une fois le classement des qualifications fait.</p></div>';
      return;
    }
    slot = pickSlot(list);
    var focus = document.activeElement, fk = null;
    if (focus && focus.dataset && focus.dataset.f && root.contains(focus)) {
      fk = { k: focus.dataset.k, s: focus.dataset.s, f: focus.dataset.f, a: focus.selectionStart, b: focus.selectionEnd };
    }
    root.innerHTML = head() +
      '<nav class="sf-slots" aria-label="Créneaux">' + list.map(function (x) {
        var pc = Math.round(100 * x.done / x.n);
        return '<button type="button" class="sf-slot' + (x.key === slot ? ' on' : '') + (x.done === x.n ? ' full' : '') + '" data-act="slot" data-v="' + esc(x.key) + '">' +
          '<b>' + esc(slotLabel(x.key)) + '</b><small class="num">' + x.done + '/' + x.n + '</small><i style="--pc:' + pc + '%"></i></button>';
      }).join('') + '</nav>' +
      (msg ? '<div class="sf-alert" role="alert">' + esc(msg) + '</div>' : '') +
      '<div class="sf-field">' + fieldHtml() + '</div>';
    if (fk) {
      var el = root.querySelector('.sf-in[data-k="' + cssq(fk.k) + '"][data-s="' + fk.s + '"][data-f="' + fk.f + '"]');
      if (el) { el.focus(); try { el.setSelectionRange(fk.a, fk.b); } catch (e) { /* ignore */ } }
    }
  }
  function cssq(s) { return String(s).replace(/["\\]/g, '\\$&'); }
  function head() {
    return '<div class="sf-top"><div><h1>Score finales</h1><p class="sf-muted sf-small">' + esc(S.tournament.code + ' · ' + S.tournament.name) + '</p></div>' +
      '<span class="sf-sp"></span><span class="sf-seg" role="group" aria-label="Saisie des matchs pas encore commencés">' +
      '<button type="button" data-act="default" data-v="ends" class="' + (modeDefault === 'ends' ? 'on' : '') + '" title="Saisie volée par volée">Volées</button>' +
      '<button type="button" data-act="default" data-v="res" class="' + (modeDefault === 'res' ? 'on' : '') + '" title="Saisie du résultat final seulement">Résultat seul</button></span>' +
      '<button type="button" class="sf-btn ghost" data-act="reload" title="Relire Ianseo">↻</button></div>';
  }
  function redrawMatch(k) {
    var M = BY[k], el = root.querySelector('.sf-m[data-k="' + cssq(k) + '"]');
    if (!M || !el) { draw(); return; }
    var focus = document.activeElement, fk = null;
    if (focus && el.contains(focus) && focus.dataset.f) fk = { s: focus.dataset.s, f: focus.dataset.f, a: focus.selectionStart, b: focus.selectionEnd };
    var tmp = document.createElement('div');
    tmp.innerHTML = matchHtml(M);
    el.replaceWith(tmp.firstChild);
    if (fk) {
      var n = root.querySelector('.sf-in[data-k="' + cssq(k) + '"][data-s="' + fk.s + '"][data-f="' + fk.f + '"]');
      if (n) { n.focus(); try { n.setSelectionRange(fk.a, fk.b); } catch (e) { /* ignore */ } }
    }
    var nav = root.querySelector('.sf-slots');
    if (nav) {
      slots().forEach(function (x) {
        var b = nav.querySelector('[data-v="' + cssq(x.key) + '"]');
        if (!b) return;
        b.classList.toggle('full', x.done === x.n);
        b.querySelector('small').textContent = x.done + '/' + x.n;
        b.querySelector('i').style.setProperty('--pc', Math.round(100 * x.done / x.n) + '%');
      });
    }
  }

  // ---------- editing ----------
  function draftOf(M) {
    if (!drafts[M.key]) {
      var mode = modeOf(M), r = { a: resOf(M, 'a'), b: resOf(M, 'b') };
      drafts[M.key] = { v: 0, mode: mode };
      ['a', 'b'].forEach(function (s) {
        drafts[M.key][s] = { ends: M[s].ends.slice(), tb: M[s].tb.slice(), cl: M[s].cl, irm: M[s].irm, res: r[s] };
      });
    }
    return drafts[M.key];
  }
  function touch(k, now) {
    drafts[k].v++;
    clearTimeout(timers[k]);
    timers[k] = setTimeout(function () { send(k); }, now ? 0 : 900);
  }
  function send(k) {
    var d = drafts[k], M = BY[k];
    if (!d || !M) return;
    if (inflight[k] != null) { timers[k] = setTimeout(function () { send(k); }, 300); return; }
    inflight[k] = d.v;
    var payload = { team: M.team, ev: M.ev, m: M.m, mode: d.mode, a: clean(d.a, d.mode), b: clean(d.b, d.mode) };
    var body = 'action=save&token=' + encodeURIComponent(CFG.token || '') + '&p=' + b64(payload);
    fetch(CFG.api, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' }, body: body })
      .then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, message: 'Ianseo ne répond pas : la saisie est gardée, elle repartira.' }; })
      .then(function (r) {
        var sent = inflight[k];
        delete inflight[k];
        if (r.ok) {
          msg = null;
          if (drafts[k] && drafts[k].v === sent) delete drafts[k];
          S = r; index(); draw();
        } else {
          msg = r.message || 'Erreur.';
          if (/rechargez|Lecture seule|inconnu|connus|flèche par flèche/i.test(msg)) delete drafts[k];
          else timers[k] = setTimeout(function () { send(k); }, 5000);
          draw();
        }
      });
    redrawMatch(k);
  }
  function clean(s, mode) {
    var e = mode === 'res' ? [] : s.ends.slice();
    while (e.length && e[e.length - 1] === '') e.pop();
    var out = { ends: e, tb: s.tb.filter(function (v) { return v !== ''; }), cl: s.cl ? 1 : 0, irm: s.irm || 0 };
    if (mode === 'res') out.res = s.res;
    return out;
  }
  function order(k) {
    return Array.prototype.slice.call(root.querySelectorAll('.sf-m[data-k="' + cssq(k) + '"] .sf-in')).sort(function (x, y) {
      var fx = x.dataset.f, fy = y.dataset.f;
      if ((fx[0] === 't') !== (fy[0] === 't')) return fx[0] === 't' ? 1 : -1;
      var ix = +fx.slice(1), iy = +fy.slice(1);
      return ix - iy || (x.dataset.s < y.dataset.s ? -1 : 1);
    });
  }
  function next(el, back) {
    var all = order(el.dataset.k), i = all.indexOf(el);
    var n = all[i + (back ? -1 : 1)];
    if (!n) {
      var ms = Array.prototype.slice.call(root.querySelectorAll('.sf-m'));
      var j = ms.indexOf(el.closest('.sf-m'));
      var m2 = ms[j + (back ? -1 : 1)];
      if (m2) { var o2 = order(m2.dataset.k); n = back ? o2[o2.length - 1] : o2[0]; }
    }
    if (n && !n.disabled) { n.focus(); n.select(); }
  }
  function onInput(el) {
    var M = BY[el.dataset.k];
    if (!M) return;
    var d = draftOf(M), s = d[el.dataset.s], f = el.dataset.f, i = +f.slice(1);
    var v = el.value;
    if (f[0] === 'r') {
      v = v.replace(/\D/g, '').slice(0, 3);
      if (v !== '' && +v > maxRes(M)) v = v.slice(0, -1);
      el.value = v;
      s.res = v === '' ? '' : +v;
    } else if (f[0] === 'e') {
      v = v.replace(/\D/g, '').slice(0, 2);
      if (v !== '' && +v > M.p.maxEnd) v = v.slice(0, -1);
      el.value = v;
      while (s.ends.length <= i) s.ends.push('');
      s.ends[i] = v === '' ? '' : +v;
    } else {
      v = v.toUpperCase().replace(/[^0-9XM]/g, '');
      el.value = v;
      while (s.tb.length <= i) s.tb.push('');
      s.tb[i] = v;
    }
    touch(M.key);
    var lim = f[0] === 'r' ? maxRes(M) : M.p.maxEnd;
    var full = f[0] !== 't'
      ? v !== '' && (v.length >= String(lim).length || +v * 10 > lim)
      : known(M, v) && !M.p.target.some(function (t) { return t.p !== v && t.p.indexOf(v) === 0; });
    redrawMatch(M.key);
    if (full) {
      var n = root.querySelector('.sf-in[data-k="' + cssq(M.key) + '"][data-s="' + el.dataset.s + '"][data-f="' + f + '"]');
      if (n) next(n);
    }
  }
  function known(M, v) { return M.p.target.some(function (t) { return t.p === v; }); }

  root.addEventListener('input', function (e) { if (e.target.classList.contains('sf-in')) onInput(e.target); });
  root.addEventListener('keydown', function (e) {
    var el = e.target;
    if (!el.classList || !el.classList.contains('sf-in')) return;
    if (e.key === 'Enter' || (e.key === 'Tab' && !e.altKey && !e.ctrlKey)) { e.preventDefault(); next(el, e.shiftKey); }
    else if (e.key === 'Backspace' && el.value === '') { e.preventDefault(); next(el, true); }
  });
  root.addEventListener('focusout', function (e) {
    var m = e.target.closest && e.target.closest('.sf-m');
    if (!m) return;
    setTimeout(function () {
      var k = m.dataset.k;
      var now = root.querySelector('.sf-m[data-k="' + cssq(k) + '"]');
      if (drafts[k] && inflight[k] == null && !(now && now.contains(document.activeElement))) { clearTimeout(timers[k]); send(k); }
    }, 0);
  });
  root.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b) return;
    var act = b.dataset.act;
    if (act === 'slot') { slot = b.dataset.v; store(lsKey, slot); msg = null; draw(); return; }
    if (act === 'reload') { load(); return; }
    if (act === 'default') { modeDefault = b.dataset.v; store('sf-mode', modeDefault); draw(); return; }
    var M = BY[b.dataset.k];
    if (!M || !editable(M)) return;
    var d = draftOf(M), s = d[b.dataset.s], o = d[b.dataset.s === 'a' ? 'b' : 'a'];
    if (act === 'mode') {
      d = draftOf(M);
      var had = d.mode === 'res' ? d.a.res !== '' || d.b.res !== '' : filled(d.a.ends) || filled(d.b.ends);
      if (had && !confirm(d.mode === 'res' ? 'Passer à la saisie par volées ? Le résultat saisi sera remplacé par les volées.' : 'Passer au résultat seul ? Les volées saisies seront effacées.')) return;
      d.mode = modePref[M.key] = d.mode === 'res' ? 'ends' : 'res';
      d.a.ends = []; d.b.ends = []; d.a.res = ''; d.b.res = '';
      if (!had && inflight[M.key] == null) { delete drafts[M.key]; redrawMatch(M.key); return; } // nothing to write yet
      touch(M.key, true); redrawMatch(M.key); return;
    }
    if (act === 'cl') { s.cl = s.cl ? 0 : 1; if (s.cl) o.cl = 0; }
    if (act === 'irm') {
      if (!s.irm && !confirm((M[b.dataset.s].name || 'Cet archer') + ' abandonne (DNF) ?')) return;
      s.irm = s.irm ? 0 : 5;
    }
    touch(M.key, true);
    redrawMatch(M.key);
  });

  function busy() {
    return Object.keys(drafts).length || Object.keys(inflight).length ||
      (document.activeElement && document.activeElement.classList && document.activeElement.classList.contains('sf-in'));
  }
  function load() {
    return fetch(CFG.api + '?action=state', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.ok) { fail(d.message || 'Erreur.'); return; }
        S = d; index(); draw();
      })
      .catch(function () { if (!S) fail('Ianseo ne répond pas : vérifiez la connexion.'); });
  }
  function fail(t) {
    root.innerHTML = '<div class="sf-card" role="alert"><b>' + esc(t) + '</b><p><button type="button" class="sf-btn" onclick="location.reload()">Recharger</button></p></div>';
  }
  // the other tablets score too: re-read Ianseo when nobody is typing here
  setInterval(function () { if (S && !busy() && document.visibilityState !== 'hidden') load(); }, 20000);
  window.addEventListener('beforeunload', function (e) { if (Object.keys(drafts).length) { e.preventDefault(); e.returnValue = ''; } });
  load();
})();
