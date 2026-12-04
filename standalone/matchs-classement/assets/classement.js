/* Matchs de classement — one card per mother event: its places as a bar, the placement events
   that exist (✓) or will be created (+), one button. */
(function () {
  'use strict';
  var CFG = window.MATCHSCLASSEMENT || {};
  var S = null, busy = '', msg = null;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function call(action, data) {
    var body = 'action=' + encodeURIComponent(action);
    Object.keys(data || {}).forEach(function (k) { body += '&' + k + '=' + encodeURIComponent(data[k]); });
    var req = action === 'state'
      ? fetch(CFG.api + '?' + body, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      : fetch(CFG.api, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' }, body: body + '&token=' + encodeURIComponent(CFG.token) });
    return req.then(function (r) {
      return r.json().catch(function () { return { ok: false, message: 'Réponse illisible (' + r.status + ').' }; });
    });
  }

  function load() {
    return call('state').then(function (d) {
      if (!d.ok) throw new Error(d.message || 'Erreur');
      S = d; draw();
    }).catch(function (e) {
      document.getElementById('mc-app').innerHTML = '<div class="mc-msg bad">' + esc(e.message) + '</div>';
    });
  }

  function act(action, ev) {
    if (busy) return;
    if (action === 'remove' && !confirm('Supprimer de Ianseo toutes les épreuves de classement de ' + ev.code +
      ' (' + ev.tree.filter(function (n) { return n.exists; }).length + ' épreuve(s)) ? Leurs matchs, cibles et horaires sont supprimés avec elles.')) return;
    busy = ev.key; msg = null; draw();
    call(action, { team: ev.team, event: ev.code }).then(function (d) {
      busy = '';
      if (!d.ok) { msg = ['bad', d.message || 'Erreur']; draw(); return; }
      S = d;
      var n = (d.done || []).length;
      msg = ['ok', action === 'create'
        ? (n ? '✓ ' + ev.code + ' : ' + n + ' épreuve(s) de classement créée(s) dans Ianseo.' : ev.code + ' : rien à créer.')
        : '✓ ' + ev.code + ' : ' + n + ' épreuve(s) de classement supprimée(s).'];
      draw();
    }).catch(function () { busy = ''; msg = ['bad', 'Réseau indisponible.']; draw(); });
  }

  function createAll() {
    var todo = S.events.filter(function (e) { return e.missing > 0; });
    if (!todo.length || busy) return;
    busy = '*'; msg = null; draw();
    var made = 0;
    (function next(i) {
      if (i >= todo.length) { busy = ''; msg = ['ok', '✓ ' + made + ' épreuve(s) de classement créée(s) dans Ianseo.']; draw(); return; }
      call('create', { team: todo[i].team, event: todo[i].code }).then(function (d) {
        if (!d.ok) { busy = ''; msg = ['bad', todo[i].code + ' : ' + (d.message || 'Erreur')]; draw(); return; }
        S = d; made += (d.done || []).length; draw(); next(i + 1);
      }).catch(function () { busy = ''; msg = ['bad', 'Réseau indisponible.']; draw(); });
    })(0);
  }

  function bar(ev) {
    // each event gives 4 places itself (semi-finals, bronze, final); the rest goes to its children
    var segs = [{ from: ev.rank, to: ev.rank + 3, cls: 'main', t: 'Tableau' }];
    ev.tree.forEach(function (n) { segs.push({ from: n.from, to: n.from + 3, cls: n.exists ? 'have' : 'todo', t: n.code }); });
    segs.sort(function (a, b) { return a.from - b.from; });
    var last = segs[segs.length - 1].to, h = '';
    segs.forEach(function (s) {
      h += '<span class="mc-seg ' + s.cls + '" style="flex:4" title="' + esc('Places ' + s.from + ' à ' + s.to + ' — ' + s.t) + '">' + s.from + '–' + s.to + '</span>';
    });
    if (ev.size > last) {
      h += '<span class="mc-seg" style="flex:' + Math.min(ev.size - last, 12) + ';background:var(--mc-soft);color:var(--mc-muted)" title="Perdants du premier tour : pas de match de classement dans Ianseo pour ce tableau">' + (last + 1) + '–' + ev.size + '</span>';
    }
    return '<div class="mc-bar" aria-hidden="true">' + h + '</div>';
  }

  function card(ev) {
    var done = ev.missing === 0, w = S.canWrite, mine = busy === ev.key || busy === '*';
    var have = ev.tree.filter(function (n) { return n.exists; }).length;
    var h = '<div class="mc-card mc-ev' + (done ? ' done' : '') + '">' +
      '<div class="mc-evh"><span><b>' + esc(ev.code) + '</b>' + (ev.team ? '<span class="mc-tag">Équipes</span>' : '') + '</span>' +
      '<span class="mc-small mc-muted">dès les ' + esc(ev.round) + ' · places ' + ev.rank + ' à ' + (ev.rank + ev.size - 1) + '</span></div>' +
      '<div class="mc-name">' + esc(ev.name) + '</div>' + bar(ev) + '<ul class="mc-tree">';
    ev.tree.slice().sort(function (a, b) { return a.from - b.from; }).forEach(function (n) {
      h += '<li class="mc-node ' + (n.exists ? 'have' : 'todo') + '" style="--d:' + (n.depth - 1) + '">' +
        '<span class="mc-pl">' + n.from + '–' + n.to + '</span>' +
        '<span class="mc-from">perdants des ' + esc(n.round) + (n.depth > 1 ? ' de ' + esc(n.parent) : '') + '</span>' +
        '<span class="mc-code" title="' + esc(n.name) + '">' + esc(n.code) + '</span></li>';
    });
    h += '</ul>';
    if (ev.extra.length) {
      h += '<p class="mc-extra">Aussi sous cette épreuve, créée(s) à la main : ' + esc(ev.extra.join(', ')) + '</p>';
    }
    h += '<div class="mc-acts">';
    if (done) {
      h += '<span class="mc-ok">✓ Tous les matchs de classement existent</span>';
    } else if (w) {
      h += '<button type="button" class="mc-btn" data-act="create" data-key="' + esc(ev.key) + '"' + (busy ? ' disabled' : '') + '>' +
        (mine ? 'Création…' : 'Créer ' + (ev.missing > 1 ? 'les ' + ev.missing + ' épreuves' : 'l’épreuve')) + '</button>';
    }
    if (w && (have || ev.extra.length)) {
      h += '<button type="button" class="mc-btn ghost" data-act="remove" data-key="' + esc(ev.key) + '"' + (busy ? ' disabled' : '') + '>Retirer</button>';
    }
    return h + '</div></div>';
  }

  function draw() {
    var app = document.getElementById('mc-app');
    if (!S.tournament) { app.innerHTML = '<div class="mc-card mc-empty">Ouvrez d’abord une compétition dans Ianseo.</div>'; return; }
    var todo = S.events.reduce(function (a, e) { return a + e.missing; }, 0);
    var h = '<div class="mc-top"><h1>Matchs de classement<small>un clic crée les épreuves des places 5, 9, 13…</small></h1>';
    if (S.canWrite && todo && S.events.filter(function (e) { return e.missing; }).length > 1) {
      h += '<button type="button" class="mc-btn" data-act="all"' + (busy ? ' disabled' : '') + '>' + (busy === '*' ? 'Création…' : 'Tout créer (' + todo + ')') + '</button>';
    }
    h += '</div>';
    if (msg) h += '<div class="mc-msg ' + msg[0] + '" role="status">' + esc(msg[1]) + '</div>';
    if (S.locked) h += '<div class="mc-msg bad">Compétition verrouillée dans Ianseo : lecture seule.</div>';
    else if (!S.canWrite) h += '<div class="mc-msg bad">Lecture seule : droit « Données de la compétition » nécessaire.</div>';
    if (!S.events.length) {
      h += '<div class="mc-card mc-empty"><b>Aucune épreuve avec un tableau d’au moins 8.</b><p class="mc-muted">Réglez d’abord la première phase des épreuves dans Ianseo (Phases finales ▸ Liste des épreuves).</p></div>';
    } else {
      h += '<div class="mc-grid">' + S.events.map(card).join('') + '</div>';
      if (S.planif) h += '<p class="mc-small mc-muted">Ensuite, placez leurs phases sur le terrain : <a href="' + esc(CFG.root) + 'Modules/Custom/planif-finales/">Planif finales</a>.</p>';
    }
    app.innerHTML = h;
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('#mc-app [data-act]');
    if (!b || b.disabled) return;
    if (b.getAttribute('data-act') === 'all') { createAll(); return; }
    var ev = S.events.filter(function (x) { return x.key === b.getAttribute('data-key'); })[0];
    if (ev) act(b.getAttribute('data-act'), ev);
  });

  load();
})();
