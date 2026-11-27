/* Contrôle des feuilles de marque — simple UI over Ianseo's QuConfirm.
   Vocabulary shown to users: "feuille", "vérifiée", "distance", "départ";
   never QuConfirm / bits / masks. */
(function () {
  'use strict';
  var CFG = window.CSC || {};
  var root = document.getElementById('csc-app');
  var ctx = CFG.context;
  var st = {
    session: (CFG.sessions[0] || {}).id || 1, items: [], loading: true, error: '',
    filter: 'todo', q: '', open: {}, busy: {}
  };

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>'"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[c]; }); }
  function api(action, params) {
    var q = new URLSearchParams(params || {}); q.set('action', action); q.set('token', CFG.token);
    return fetch(CFG.api + '?' + q.toString(), { credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, message: 'Ianseo ne répond pas. Vérifiez la connexion puis réessayez.' }; });
  }
  function distName(d) {
    var n = ctx && ctx.distanceNames && ctx.distanceNames[d];
    return n ? n : 'Distance ' + d;
  }
  function norm(s) { return String(s || '').toLocaleLowerCase('fr').normalize('NFD').replace(/[̀-ͯ]/g, ''); }

  function load(silent) {
    if (!silent) { st.loading = true; render(); }
    return api('list', { session: st.session }).then(function (res) {
      st.loading = false;
      if (res.ok) { st.items = res.items; st.error = ''; } else st.error = res.message || 'Chargement impossible.';
      render();
    });
  }

  // ── Rendering ───────────────────────────────────────────────────────────
  function render() {
    if (!ctx) {
      root.innerHTML = '<div class="sc-empty-page"><div class="sc-big-ic" aria-hidden="true">📋</div><h2>Aucune compétition ouverte</h2><p>Ouvrez une compétition dans Ianseo (menu Compétition ▸ Ouvrir), puis revenez ici.</p></div>';
      return;
    }
    var all = st.items, done = all.filter(function (i) { return i.done; }).length;
    var pct = all.length ? Math.round(done * 100 / all.length) : 0;
    var h = '<header class="sc-head"><div><h2>Contrôle des feuilles de marque</h2><p>Vérifiez chaque feuille, puis validez-la d’un clic.</p></div>' +
      '<span class="sc-chip">' + esc(ctx.name) + '</span></header>';
    if (!CFG.canWrite) h += '<div class="sc-note">Vous pouvez consulter les feuilles, mais pas les valider avec ce poste.</div>';
    if (st.error) h += '<div class="sc-note bad">' + esc(st.error) + '</div>';

    h += '<section class="sc-bar">';
    if (CFG.sessions.length > 1) {
      h += '<div class="sc-seg" role="tablist" aria-label="Départ">' + CFG.sessions.map(function (s) {
        return '<button type="button" role="tab" aria-selected="' + (s.id === st.session) + '" data-session="' + s.id + '">' + esc(s.label) + '</button>';
      }).join('') + '</div>';
    }
    h += '<input class="sc-search" type="search" data-f="q" placeholder="Chercher un nom, un club ou une cible" value="' + esc(st.q) + '" aria-label="Rechercher">' +
      '<button type="button" class="sc-btn ghost" data-a="refresh">Actualiser</button></section>';

    h += '<section class="sc-progress" aria-label="Avancement"><div class="sc-progress-txt"><b>' + done + ' / ' + all.length + '</b> feuilles vérifiées' +
      (all.length && done === all.length ? ' <span class="sc-party">🎉 Tout est vérifié !</span>' : '') + '</div>' +
      '<div class="sc-track"><span style="width:' + pct + '%"></span></div></section>';

    var todo = all.length - done;
    h += '<div class="sc-filters">' + [['todo', 'À vérifier', todo], ['done', 'Vérifiées', done], ['all', 'Toutes', all.length]].map(function (f) {
      return '<button type="button" class="sc-filter' + (st.filter === f[0] ? ' on' : '') + '" data-filter="' + f[0] + '">' + f[1] + ' <span>' + f[2] + '</span></button>';
    }).join('') + '</div>';

    h += '<section class="sc-list">' + renderList() + '</section>';
    h += '<p class="sc-foot">Contrôle des feuilles ' + esc(CFG.version) + ' · module Compet+ Store</p>';
    var focused = document.activeElement && document.activeElement.getAttribute('data-f') === 'q';
    root.innerHTML = h;
    if (focused) { var i = root.querySelector('[data-f="q"]'); i.focus(); i.setSelectionRange(i.value.length, i.value.length); }
  }

  function visibleItems() {
    var q = norm(st.q);
    return st.items.filter(function (i) {
      if (st.filter === 'todo' && i.done) return false;
      if (st.filter === 'done' && !i.done) return false;
      return !q || norm(i.name + ' ' + i.club + ' ' + i.target + ' ' + i.category).indexOf(q) !== -1;
    });
  }

  function renderList() {
    if (st.loading) return '<div class="sc-loading">Chargement des feuilles…</div>';
    if (!st.items.length) return '<div class="sc-empty">Aucun archer sur ce départ.</div>';
    var list = visibleItems();
    if (!list.length) {
      return '<div class="sc-empty">' + (st.filter === 'todo' && !st.q ? '✅ Toutes les feuilles de ce départ sont vérifiées.' : 'Aucune feuille ne correspond.') + '</div>';
    }
    return list.map(renderRow).join('');
  }

  function renderRow(i) {
    var open = !!st.open[i.id], busy = !!st.busy[i.id];
    var h = '<article class="sc-row' + (i.done ? ' done' : '') + (open ? ' open' : '') + '">' +
      '<button type="button" class="sc-main" data-toggle="' + i.id + '" aria-expanded="' + open + '">' +
      '<span class="sc-target">' + esc(i.target || '—') + '</span>' +
      '<span class="sc-who"><b>' + esc(i.name) + '</b><small>' + esc([i.category, i.club].filter(Boolean).join(' · ')) + '</small></span>' +
      '<span class="sc-dists">' + i.distances.map(function (d) {
        return '<span class="sc-d' + (d.checked ? ' ok' : '') + '" title="' + esc(distName(d.index)) + '"><small>' + esc(distName(d.index)) + '</small>' + d.score + '</span>';
      }).join('') + '</span>' +
      '<span class="sc-total"><small>Total</small>' + i.total + '</span></button>';
    if (i.done) {
      h += '<div class="sc-state"><span class="sc-ok">✓ Vérifiée</span>' +
        (CFG.canWrite ? '<button type="button" class="sc-link" data-set="' + i.id + '" data-part="all" data-checked="0"' + (busy ? ' disabled' : '') + '>Annuler</button>' : '') + '</div>';
    } else {
      h += '<div class="sc-state">' + (CFG.canWrite
        ? '<button type="button" class="sc-btn" data-set="' + i.id + '" data-part="all" data-checked="1"' + (busy ? ' disabled' : '') + '>' + (busy ? '…' : 'Valider la feuille') + '</button>'
        : '<span class="sc-wait">À vérifier</span>') + '</div>';
    }
    if (open) h += renderDetail(i);
    return h + '</article>';
  }

  function renderDetail(i) {
    var h = '<div class="sc-detail">';
    i.distances.forEach(function (d) {
      h += '<div class="sc-dist"><div class="sc-dist-head"><b>' + esc(distName(d.index)) + '</b><span>' + d.score + ' points · ' + d.gold + ' × ' + esc(ctx.goldLabel) + ' · ' + d.xnine + ' × ' + esc(ctx.xnineLabel) + '</span>' +
        (CFG.canWrite ? '<label class="sc-switch"><input type="checkbox" data-part-check="' + d.index + '" data-id="' + i.id + '"' + (d.checked ? ' checked' : '') + '> Vérifiée</label>'
          : (d.checked ? '<span class="sc-ok small">✓ Vérifiée</span>' : '')) + '</div>';
      if (d.arrows.length) {
        var ends = [], per = d.arrowsPerEnd || 3;
        for (var k = 0; k < d.arrows.length; k += per) ends.push(d.arrows.slice(k, k + per));
        h += '<div class="sc-ends">' + ends.map(function (e, n) {
          var sum = e.reduce(function (a, v) { var x = parseInt(v, 10); return a + (isNaN(x) ? (/x/i.test(v) ? 10 : 0) : x); }, 0);
          return '<div class="sc-end"><small>' + (n + 1) + '</small>' + e.map(function (v) { return '<i>' + esc(String(v).trim() || '·') + '</i>'; }).join('') + '<b>' + sum + '</b></div>';
        }).join('') + '</div>';
      } else {
        h += '<p class="sc-muted">Pas de flèches saisies une par une pour cette distance.</p>';
      }
      h += '</div>';
    });
    h += '<div class="sc-dist sc-dist-total"><div class="sc-dist-head"><b>Total</b><span>' + i.total + ' points · ' + i.gold + ' × ' + esc(ctx.goldLabel) + ' · ' + i.xnine + ' × ' + esc(ctx.xnineLabel) + '</span>' +
      (CFG.canWrite ? '<label class="sc-switch"><input type="checkbox" data-part-check="total" data-id="' + i.id + '"' + (i.totalChecked ? ' checked' : '') + '> Vérifié</label>' : '') + '</div></div>';
    return h + '</div>';
  }

  // ── Actions ─────────────────────────────────────────────────────────────
  function setPart(id, part, checked) {
    st.busy[id] = true; render();
    api('set', { id: id, part: part, checked: checked ? '1' : '0' }).then(function (res) {
      delete st.busy[id];
      if (!res.ok) { st.error = res.message || 'Enregistrement impossible.'; render(); return; }
      st.error = '';
      st.items = st.items.map(function (x) { return x.id === id ? res.item : x; });
      render();
    });
  }

  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-session],[data-filter],[data-toggle],[data-set],[data-a]');
    if (!t) return;
    if (t.hasAttribute('data-session')) { st.session = +t.getAttribute('data-session'); st.open = {}; load(); return; }
    if (t.hasAttribute('data-filter')) { st.filter = t.getAttribute('data-filter'); render(); return; }
    if (t.hasAttribute('data-toggle')) { var id = +t.getAttribute('data-toggle'); st.open[id] = !st.open[id]; render(); return; }
    if (t.hasAttribute('data-set')) { setPart(+t.getAttribute('data-set'), t.getAttribute('data-part'), t.getAttribute('data-checked') === '1'); return; }
    if (t.getAttribute('data-a') === 'refresh') load();
  });
  root.addEventListener('change', function (e) {
    var p = e.target.getAttribute('data-part-check');
    if (p) setPart(+e.target.getAttribute('data-id'), p, e.target.checked);
  });
  root.addEventListener('input', function (e) {
    if (e.target.getAttribute('data-f') === 'q') { st.q = e.target.value; render(); }
  });
  // Scores keep arriving during the competition: refresh quietly every minute.
  setInterval(function () { if (ctx && !document.hidden && !Object.keys(st.busy).length) load(true); }, 60000);

  render();
  if (ctx) load();
})();
