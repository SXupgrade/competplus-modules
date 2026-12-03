/* RGPD — refusal of publication per archer of the open competition (Compet+'s own flag), and
   Ianseo's PDF lists and results printed with those archers anonymised. Every write goes through
   api.php, which answers with the whole new state. */
(function () {
  'use strict';
  var CFG = window.RGPD || {};
  var root = document.getElementById('rg-app');
  var S = null;          // last state
  var msg = null;        // {k: ok|bad|warn, t}
  var filter = { q: '', show: '' };
  var busy = false;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function b64(obj) { var s = unescape(encodeURIComponent(JSON.stringify(obj))); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function fold(s) { s = String(s || '').toLowerCase(); return s.normalize ? s.normalize('NFD').replace(/[̀-ͯ]/g, '') : s; }

  function api(action, payload) {
    var q = 'action=' + encodeURIComponent(action) + '&token=' + encodeURIComponent(CFG.token || '');
    if (payload) q += '&p=' + b64(payload);
    busy = true;
    drawList();
    return fetch(CFG.api + '?' + q, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { return { ok: false, message: 'Réponse illisible d’Ianseo (HTTP ' + r.status + ').' }; } }); })
      .catch(function () { return { ok: false, message: 'Ianseo ne répond pas : vérifiez la connexion.' }; })
      .then(function (d) {
        busy = false;
        if (d.ok && d.entries) { S = d; }
        msg = d.message || !d.ok ? { k: d.ok ? 'ok' : 'bad', t: d.message || 'Erreur.' } : msg;
        if (S) draw(); else fail(msg ? msg.t : 'Erreur.');
        return d;
      });
  }

  function counts() {
    var n = 0;
    S.entries.forEach(function (e) { if (e.refuses) n++; });
    return { all: S.entries.length, refuses: n };
  }

  function visible() {
    var q = fold(filter.q).trim();
    return S.entries.filter(function (e) {
      if (filter.show === 'refuses' && !e.refuses) return false;
      if (filter.show === 'published' && e.refuses) return false;
      if (!q) return true;
      return fold([e.family, e.given, e.licence, e.club, e.clubCode, e.div + e.cls, '#' + e.id].join(' ')).indexOf(q) >= 0;
    });
  }

  // ---------- pieces ----------
  function drawMessage() {
    var h = '';
    if (msg) h += '<div class="rg-msg ' + msg.k + '" role="status"><span>' + esc(msg.t) + '</span><button type="button" class="rg-x" data-act="closemsg" aria-label="Fermer">×</button></div>';
    if (S.tournament && !S.canWrite) h += '<div class="rg-msg warn"><span>Lecture seule : votre compte Ianseo ne peut pas modifier les participants.</span></div>';
    return h;
  }

  function row(e) {
    var dis = (!S.canWrite || busy) ? ' disabled' : '';
    var who = esc(e.family.toUpperCase() + ' ' + e.given);
    return '<tr class="' + (e.refuses ? 'is-off' : '') + '">' +
      '<td class="c"><label class="rg-switch" title="Refuse la publication de ses informations">' +
        '<input type="checkbox" data-act="toggle" data-id="' + e.id + '"' + (e.refuses ? ' checked' : '') + dis + ' aria-label="' + who + ' refuse la publication">' +
        '<span aria-hidden="true"></span></label></td>' +
      '<td><b>' + who + '</b>' + (e.athlete ? '' : ' <span class="rg-pill">non-archer</span>') + '</td>' +
      '<td class="num">' + esc(e.licence) + '</td>' +
      '<td>' + esc(e.club) + '</td>' +
      '<td>' + esc(e.div + ' ' + e.cls) + '</td>' +
      '<td class="r num">' + (e.session ? esc(e.session + ' · ' + (e.target || '—')) : '—') + '</td>' +
      '<td>' + (e.refuses ? '<span class="rg-pill off">Archer #' + e.id + '</span>' : '<span class="rg-muted rg-small">nom publié</span>') + '</td>' +
      '</tr>';
  }

  function drawList() {
    var box = document.getElementById('rg-list');
    if (!box || !S) return;
    var list = visible();
    var c = counts();
    var h = '<div class="rg-scroll"><table class="rg-table"><thead><tr>' +
      '<th class="c">Refuse</th><th>Archer</th><th>Licence</th><th>Club</th><th>Catégorie</th><th class="r">Départ · cible</th><th>Dans les impressions</th>' +
      '</tr></thead><tbody>';
    if (!list.length) h += '<tr><td colspan="7" class="rg-muted">' + (S.entries.length ? 'Aucun archer ne correspond.' : 'Aucun archer inscrit dans cette compétition.') + '</td></tr>';
    list.forEach(function (e) { h += row(e); });
    h += '</tbody></table></div>';
    box.innerHTML = h;
    var cnt = document.getElementById('rg-count');
    if (cnt) cnt.innerHTML = '<span class="rg-pill ' + (c.refuses ? 'off' : 'ok') + '">' + c.refuses + ' refus</span> <span class="rg-muted rg-small">sur ' + c.all + ' inscrits' + (list.length !== c.all ? ' · ' + list.length + ' affichés' : '') + '</span>';
    var bulk = document.querySelectorAll('[data-act="bulk"]');
    Array.prototype.forEach.call(bulk, function (b) { b.disabled = busy || !S.canWrite || !list.length; });
  }

  function drawPrints() {
    var c = counts();
    var groups = {};
    S.reports.forEach(function (r) { (groups[r.group] = groups[r.group] || []).push(r); });
    var h = '<section class="rg-card" id="impressions"><div class="rg-head"><h2>Impressions anonymisées</h2>' +
      '<span class="rg-pill ' + (c.refuses ? 'off' : 'ok') + '">' + (c.refuses ? c.refuses + ' archer(s) masqué(s)' : 'aucun archer masqué') + '</span></div>' +
      '<p class="rg-muted rg-small rg-tight">Les mêmes PDF que ceux d’Ianseo, avec pour chaque archer qui refuse : « Archer #numéro » à la place du nom, sans prénom, licence ni date de naissance. Son club, ses scores et son classement restent. Utilisez ces impressions pour l’affichage et la publication : celles du menu Impressions d’Ianseo restent nominatives.</p>';
    Object.keys(groups).forEach(function (g) {
      h += '<h3>' + esc(g) + '</h3><div class="rg-prints">';
      groups[g].forEach(function (r) {
        h += '<a class="rg-print" href="' + esc(CFG.print + '?r=' + encodeURIComponent(r.key)) + '" target="_blank" rel="noopener">' +
          '<span class="rg-pdf" aria-hidden="true">PDF</span><span>' + esc(r.title) + '</span></a>';
      });
      h += '</div>';
    });
    return h + '</section>';
  }

  function drawHelp() {
    return '<details class="rg-card rg-help"><summary><b>Comment ça marche</b></summary><ol>' +
      '<li>Un archer refuse que son nom soit publié (affichage, résultats en ligne, réseaux) : activez « Refuse » sur sa ligne.</li>' +
      '<li>Imprimez listes et résultats depuis la partie « Impressions anonymisées » (ou le menu Impressions ▸ … RGPD d’Ianseo).</li>' +
      '<li>Le refus est enregistré dans la base Ianseo comme le fait Compet+ : Compet+ (web et bureau) et la synchronisation Compet+ (resultats.competplus.fr) le voient aussi, et un refus saisi dans Compet+ apparaît ici.</li>' +
      '</ol><p class="rg-muted rg-small">Le classement n’est pas modifié : l’archer garde sa place, seule son identité est masquée. Pour l’arbitrage et le greffe, les impressions habituelles d’Ianseo restent disponibles.</p></details>';
  }

  function draw() {
    if (!S) return;
    var h = '<div class="rg-top"><div><h1>RGPD : refus de publication</h1>' +
      '<p class="rg-muted rg-tight">' + (S.tournament ? esc(S.tournament.code + ' — ' + S.tournament.name) : 'Aucune compétition ouverte') + '</p></div>' +
      '<span class="rg-muted rg-small">module ' + esc(S.version) + '</span></div>';
    h += drawMessage();
    if (!S.tournament) {
      root.innerHTML = h + '<section class="rg-card"><p>Ouvrez d’abord une compétition dans Ianseo, puis revenez sur cette page.</p></section>' + drawHelp();
      return;
    }
    h += '<section class="rg-card"><div class="rg-head"><h2>Archers</h2><span id="rg-count"></span></div>' +
      '<div class="rg-tools">' +
      '<input type="search" class="rg-grow" data-act="q" placeholder="Rechercher un nom, une licence, un club…" value="' + esc(filter.q) + '" aria-label="Rechercher">' +
      '<select data-act="show" aria-label="Afficher">' +
        '<option value="">Tous les archers</option>' +
        '<option value="refuses"' + (filter.show === 'refuses' ? ' selected' : '') + '>Refusent la publication</option>' +
        '<option value="published"' + (filter.show === 'published' ? ' selected' : '') + '>Publiés</option>' +
      '</select>' +
      '<button type="button" class="rg-btn ghost sm" data-act="bulk" data-v="1">Refus pour les archers affichés</button>' +
      '<button type="button" class="rg-btn ghost sm" data-act="bulk" data-v="0">Autoriser les archers affichés</button>' +
      '</div><div id="rg-list"></div></section>';
    h += drawPrints() + drawHelp();
    root.innerHTML = h;
    drawList();
    if (location.hash === '#impressions' && !draw.scrolled) {
      draw.scrolled = true;
      var p = document.getElementById('impressions');
      if (p && p.scrollIntoView) p.scrollIntoView();
    }
  }

  function fail(t) {
    root.innerHTML = '<div class="rg-card" role="alert"><b>La page ne s’affiche pas.</b><p>' + esc(t) + '</p><button type="button" class="rg-btn" onclick="location.reload()">Recharger</button></div>';
  }

  // ---------- events ----------
  root.addEventListener('change', function (ev) {
    var t = ev.target;
    var act = t.getAttribute('data-act');
    if (act === 'toggle') {
      api('set', { ids: [Number(t.getAttribute('data-id'))], refuses: t.checked ? 1 : 0 });
    } else if (act === 'show') {
      filter.show = t.value;
      drawList();
    }
  });
  root.addEventListener('input', function (ev) {
    if (ev.target.getAttribute('data-act') === 'q') {
      filter.q = ev.target.value;
      drawList();
    }
  });
  root.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('[data-act]') : null;
    if (!b) return;
    var act = b.getAttribute('data-act');
    if (act === 'closemsg') {
      msg = null;
      draw();
    } else if (act === 'bulk') {
      var v = b.getAttribute('data-v') === '1';
      var ids = visible().filter(function (e) { return e.refuses !== v; }).map(function (e) { return e.id; });
      if (!ids.length) { msg = { k: 'warn', t: v ? 'Tous les archers affichés refusent déjà la publication.' : 'Tous les archers affichés sont déjà publiés.' }; draw(); return; }
      if (!window.confirm((v ? 'Marquer le refus de publication pour ' : 'Autoriser à nouveau la publication pour ') + ids.length + ' archer(s) ?')) return;
      api('set', { ids: ids, refuses: v ? 1 : 0 });
    }
  });

  fetch(CFG.api + '?action=state', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then(function (r) { return r.json(); })
    .then(function (d) { if (!d.ok) { fail(d.message || 'Erreur.'); return; } S = d; draw(); })
    .catch(function () { fail('Ianseo ne répond pas : vérifiez la connexion.'); });
})();
