/* Greffe — screen. Every amount comes from the server (api.php ?action=desk), computed by the
   same ledger as Compet+ and Quiver+; this file only shows it and sends what was ticked. */
(function () {
  'use strict';
  var G = window.GRF || {};
  var root = document.getElementById('grf-app');
  if (!root) return;

  var METHODS = [['cash', 'Espèces'], ['card', 'Carte'], ['cheque', 'Chèque'], ['transfer', 'Virement'], ['other', 'Autre']];
  var DOC_LABELS = { licence: 'Licence', medical: 'Certificat médical' };
  var STATUS = { due: 'À payer', partial: 'Partiel', paid: 'Payé', free: 'Gratuit', exempt: 'Exonéré' };

  var state = {
    desk: null, tab: 'desk', club: null, q: '', selected: new Set(), method: 'cheque', methodLabel: '', reference: '',
    amount: '', busy: false, draft: null, dirty: false
  };
  try { state.tab = sessionStorage.getItem('grf.tab') || 'desk'; } catch (e) { /* private mode */ }

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function eur(c) { return ((Number(c) || 0) / 100).toLocaleString('fr-FR', { style: 'currency', currency: (state.desk && state.desk.tournament && state.desk.tournament.currency) || 'EUR' }); }
  function ordinal(n) { return n === 1 ? '1er' : n + 'e'; }
  function docLabel(d) { return d.label || DOC_LABELS[d.id] || d.id; }
  function plural(n, one, many) { return n + ' ' + (n > 1 ? many : one); }

  function call(action, params) {
    var q = new URLSearchParams(params || {});
    q.set('action', action);
    if (action !== 'desk') q.set('token', G.token || '');
    return fetch(G.api + '?' + q.toString(), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (res) { return res.json().catch(function () { return { ok: false, message: 'Réponse inattendue du serveur (session Ianseo expirée ?).' }; }); })
      .catch(function () { return { ok: false, message: 'Serveur injoignable.' }; });
  }

  function act(action, params, done) {
    if (state.busy) return Promise.resolve(null);
    state.busy = true;
    return call(action, params).then(function (res) {
      state.busy = false;
      if (!res.ok) { toast(res.message || 'Échec.', true); render(); return null; }
      state.desk = res.desk;
      if (done) toast(typeof done === 'function' ? done(res) : done);
      render();
      return res;
    });
  }

  var toastTimer;
  function toast(msg, bad) {
    var t = document.getElementById('grf-toast');
    if (!t) { t = document.createElement('div'); t.id = 'grf-toast'; t.className = 'grf-toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
    t.textContent = msg; t.className = 'grf-toast' + (bad ? ' bad' : ''); t.hidden = false;
    clearTimeout(toastTimer); toastTimer = setTimeout(function () { t.hidden = true; }, 3200);
  }

  // ── Helpers on the desk ──────────────────────────────────────────────────
  function peopleByKey() { var m = {}; state.desk.people.forEach(function (p) { m[p.key] = p; }); return m; }
  function clubPeople(club) { var m = peopleByKey(); return club.people.map(function (k) { return m[k]; }).filter(Boolean); }
  function currentClub() {
    var d = state.desk;
    return d.clubs.find(function (c) { return c.code === state.club; }) || d.clubs[0] || null;
  }
  function owedOf(dep) { return Math.max(0, dep.priceCents - dep.paidCents); }
  function selectionInfo() {
    var club = currentClub(); var total = 0; var owners = {};
    if (club) clubPeople(club).forEach(function (p) {
      p.departures.forEach(function (d) { if (state.selected.has(d.entryId)) { total += owedOf(d); owners[p.key] = true; } });
    });
    return { total: total, count: state.selected.size, owners: Object.keys(owners) };
  }
  function matches(p, q) {
    return (p.name + ' ' + p.code + ' ' + p.club.name + ' ' + p.club.code).toLowerCase().indexOf(q) >= 0;
  }

  // ── Rendering ────────────────────────────────────────────────────────────
  function render() {
    var d = state.desk;
    if (!G.hasTournament) { root.innerHTML = '<div class="grf-note">Ouvrez d’abord une compétition dans Ianseo pour utiliser la greffe.</div>'; return; }
    if (!d) { root.innerHTML = '<p class="grf-muted">Chargement de la greffe…</p>'; return; }
    var t = d.tournament || {};
    var html = '<div class="grf-head"><div><h2>Greffe</h2><p>' + esc(t.name || '') + ' · ' + plural(d.totals.people, 'archer', 'archers') + ' · ' + plural(d.totals.checkedIn, 'présent', 'présents') + '</p></div>'
      + '<span class="grf-chip" title="Même enregistrement que l’écran Greffe de Compet+ et la greffe de Quiver+">Même caisse que Compet+ et Quiver+</span></div>';
    if (!G.canWrite) html += '<div class="grf-note">Lecture seule : votre compte n’a pas le droit « Accréditation » en écriture.</div>';
    if (d.totals.unpriced) html += '<div class="grf-note bad">' + plural(d.totals.unpriced, 'archer a un départ', 'archers ont un départ') + ' sans prix : ajoutez un tarif qui le couvre (onglet Tarifs et réglages).</div>';
    html += '<div class="grf-tabs" role="tablist" aria-label="Sections">'
      + [['desk', 'Guichet'], ['settings', 'Tarifs et réglages'], ['report', 'Bilan']].map(function (x) {
        return '<button type="button" role="tab" data-tab="' + x[0] + '" aria-selected="' + (state.tab === x[0]) + '">' + x[1] + '</button>';
      }).join('') + '</div>';
    html += '<div id="grf-view"></div>';
    root.innerHTML = html;
    var view = document.getElementById('grf-view');
    if (state.tab === 'settings') view.innerHTML = renderSettings();
    else if (state.tab === 'report') view.innerHTML = renderReport();
    else view.innerHTML = renderDesk();
  }

  function renderDesk() {
    var d = state.desk;
    if (!d.clubs.length) return '<div class="grf-card">Aucun archer inscrit dans cette compétition.</div>';
    var q = state.q.trim().toLowerCase();
    var clubs = d.clubs.filter(function (c) { return !q || clubPeople(c).some(function (p) { return matches(p, q); }); });
    if (!clubs.some(function (c) { return c.code === state.club; })) state.club = (clubs[0] || d.clubs[0]).code;
    var list = clubs.map(function (c) {
      var bal = Math.max(0, c.balanceCents);
      var pill = c.dueCents === 0 ? '<span class="grf-pill exempt">Rien à payer</span>' : bal <= 0 ? '<span class="grf-pill paid">Soldé</span>' : '<span class="grf-pill due num">' + eur(bal) + '</span>';
      return '<button type="button" class="grf-club" data-club="' + esc(c.code) + '" aria-pressed="' + (c.code === state.club) + '"><b>' + esc(c.name) + '</b>'
        + '<small>' + esc(c.code) + ' · ' + plural(c.people.length, 'archer', 'archers') + ' · ' + c.checkedIn + ' présent' + (c.checkedIn > 1 ? 's' : '') + '</small><span class="bal">' + pill + '</span></button>';
    }).join('') || '<p class="grf-muted">Aucun résultat.</p>';
    return '<div class="grf-desk"><aside class="grf-card"><label class="grf-label" for="grf-q">Club ou archer</label>'
      + '<input id="grf-q" class="grf-search" placeholder="Nom, club, licence…" autocomplete="off" value="' + esc(state.q) + '">'
      + '<div class="grf-clubs">' + list + '</div></aside><div>' + renderClub(currentClub(), q) + '</div></div>';
  }

  function renderClub(club, q) {
    if (!club) return '';
    var d = state.desk;
    var docs = (d.config.documents || []);
    var people = clubPeople(club);
    var rows = people.map(function (p) {
      var open = p.departures.filter(function (x) { return owedOf(x) > 0; });
      var allSel = open.length > 0 && open.every(function (x) { return state.selected.has(x.entryId); });
      var tariff = p.departures[0] ? (p.departures[0].exempt ? 'exonéré' : p.departures[0].tariffLabel ? 'tarif ' + p.departures[0].tariffLabel : (p.departures[0].unpriced ? 'sans prix' : 'grille Ianseo')) : '';
      var cats = p.departures.map(function (x) { return (x.division + ' ' + x.cls).trim(); }).filter(function (v, i, a) { return a.indexOf(v) === i; }).join(', ');
      var deps = p.departures.map(function (x) {
        var label = esc(x.sessionLabel || ('Départ ' + x.session)) + (x.targetNo ? ' · cible ' + esc(x.targetNo) : '');
        if (x.exempt) return '<span class="grf-dep exempt">' + label + ' · exonéré</span>';
        if (x.unpriced) return '<span class="grf-dep unpriced">' + label + ' · sans prix</span>';
        if (x.priceCents === 0) return '<span class="grf-dep free">' + label + ' · gratuit</span>';
        if (owedOf(x) === 0) return '<span class="grf-dep paid">✓ ' + label + ' <span class="num">' + eur(x.priceCents) + '</span></span>';
        var sel = state.selected.has(x.entryId);
        return '<label class="grf-dep' + (sel ? ' sel' : '') + '"><input type="checkbox" data-dep="' + x.entryId + '"' + (sel ? ' checked' : '') + (G.canWrite ? '' : ' disabled') + '>'
          + label + ' <span class="rk">' + ordinal(x.rank) + ' départ</span> <b class="num">' + eur(owedOf(x)) + '</b>'
          + (x.paidCents > 0 ? ' <span class="rk">(' + eur(x.paidCents) + ' déjà réglés)</span>' : '') + '</label>';
      }).join('');
      var blocked = d.config.requireDocuments && !p.documentsOk;
      var tools = '<button type="button" class="grf-tog" data-checkin="' + esc(p.key) + '" aria-pressed="' + !!p.checkedIn + '"' + (G.canWrite && !blocked ? '' : ' disabled') + (blocked ? ' title="Pièces obligatoires manquantes"' : '') + '>' + (p.checkedIn ? '✓ Présent' : 'Présent ?') + '</button>'
        + docs.map(function (doc) {
          var on = !!(p.documents && p.documents[doc.id]);
          return '<button type="button" class="grf-tog' + (doc.required ? ' need' : '') + '" data-doc="' + esc(doc.id) + '" data-key="' + esc(p.key) + '" aria-pressed="' + on + '"' + (G.canWrite ? '' : ' disabled') + '>' + (on ? '✓ ' : '') + esc(docLabel(doc)) + '</button>';
        }).join('')
        + '<button type="button" class="grf-tog" data-exempt="' + esc(p.key) + '" aria-pressed="' + (p.status === 'exempt') + '"' + (G.canWrite ? '' : ' disabled') + ' title="Ianseo : « gratuit » (bénévole, arbitre…)">' + (p.status === 'exempt' ? '✓ Exonéré' : 'Exonérer') + '</button>'
        + (p.dueCents > 0 ? '<button type="button" class="grf-tog" data-invoice="person" data-key="' + esc(p.key) + '"' + (G.canWrite ? '' : ' disabled') + '>Facture</button>' : '')
        + (p.note ? '<span class="grf-muted" style="font-size:12px">Note : ' + esc(p.note) + '</span>' : '');
      var hit = q && matches(p, q);
      return '<div class="grf-archer' + (p.settled ? ' settled' : '') + (hit ? ' hit' : '') + '">'
        + '<input type="checkbox" aria-label="Tous les départs de ' + esc(p.name) + '" data-person="' + esc(p.key) + '"' + (allSel ? ' checked' : '') + (open.length && G.canWrite ? '' : ' disabled') + '>'
        + '<div class="grf-who"><b>' + esc(p.name) + '</b><small>' + esc([p.code, cats, tariff].filter(Boolean).join(' · ')) + '</small></div>'
        + '<div class="grf-amount num">' + eur(p.dueCents) + '<small><span class="grf-pill ' + p.status + '">' + (STATUS[p.status] || p.status) + '</span>'
        + (p.balanceCents < 0 ? ' <span class="grf-pill partial">avoir ' + eur(-p.balanceCents) + '</span>' : '') + '</small></div>'
        + '<div class="grf-deps">' + deps + '</div><div class="grf-tools">' + tools + '</div></div>';
    }).join('');

    var keys = {}; club.people.forEach(function (k) { keys[k] = true; });
    var pays = d.payments.filter(function (pay) {
      return (pay.payer && pay.payer.kind === 'club' && pay.payer.key === club.code) || (pay.allocations || []).some(function (a) { return keys[a.person]; });
    });
    var payList = pays.length ? '<div class="grf-card grf-pays"><span class="grf-label">Paiements de ce club</span>' + pays.map(function (pay) {
      return '<div class="grf-pay' + (pay.cancelledAt ? ' cancelled' : '') + '"><span class="num">' + esc(String(pay.at || '').slice(0, 16).replace('T', ' ')) + '</span>'
        + '<span>' + esc(pay.payer && pay.payer.label || '') + '</span><span class="grf-muted">' + esc(pay.methodText) + (pay.reference ? ' · ' + esc(pay.reference) : '') + ' · ' + esc(pay.sourceText) + '</span>'
        + '<b class="num">' + eur(pay.amountCents) + '</b>'
        + (!pay.cancelledAt && G.canWrite ? '<button type="button" class="grf-btn danger small" data-cancel="' + esc(pay.id) + '">Annuler</button>' : '') + '</div>';
    }).join('') + '</div>' : '';

    var bal = Math.max(0, club.balanceCents);
    return '<div class="grf-card"><div class="grf-club-head"><div><h3>' + esc(club.name) + '</h3><small class="grf-muted num">' + esc(club.code) + ' · dû ' + eur(club.dueCents) + ' · encaissé ' + eur(club.paidCents)
      + (club.creditCents ? ' · avoir ' + eur(club.creditCents) : '') + (bal ? ' · reste ' + eur(bal) : '') + '</small></div>'
      + '<div class="grf-actions"><button type="button" class="grf-btn ghost" data-select="all"' + (G.canWrite ? '' : ' disabled') + '>Tout le reste dû</button>'
      + '<button type="button" class="grf-btn ghost" data-select="none">Rien</button>'
      + (club.dueCents > 0 ? '<button type="button" class="grf-btn ghost" data-invoice="club" data-key="' + esc(club.code) + '"' + (G.canWrite ? '' : ' disabled') + '>Facture du club</button>' : '') + '</div></div>'
      + '<div class="grf-legend">Cochez un archer pour tous ses départs, ou un seul départ. Le 2e départ d’un archer prend le 2e prix de son tarif.</div>'
      + '<div class="grf-archers">' + rows + '</div></div>' + payList + (G.canWrite ? renderPaybar() : '');
  }

  function renderPaybar() {
    var s = selectionInfo();
    var amount = state.amount !== '' ? state.amount : (s.total / 100).toFixed(2).replace('.', ',');
    return '<div class="grf-paybar"><div class="grf-card">'
      + '<div class="grf-sum num">' + eur(s.total) + '<small>' + (s.count ? plural(s.count, 'départ sélectionné', 'départs sélectionnés') : 'Aucun départ sélectionné') + '</small></div>'
      + '<div class="grf-methods" role="group" aria-label="Moyen de paiement">' + METHODS.map(function (m) {
        return '<button type="button" data-method="' + m[0] + '" aria-pressed="' + (state.method === m[0]) + '">' + m[1] + '</button>';
      }).join('') + '</div>'
      + (state.method === 'other' ? '<input class="grf-input" id="grf-mlabel" placeholder="Lequel ? (HelloAsso…)" value="' + esc(state.methodLabel) + '">' : '')
      + '<input class="grf-input" id="grf-ref" placeholder="Référence (n° chèque…)" value="' + esc(state.reference) + '">'
      + '<label class="grf-muted" style="display:flex;align-items:center;gap:6px;font-size:13px">Montant <input class="grf-input num" id="grf-amount" inputmode="decimal" style="width:90px;text-align:right" value="' + esc(s.count ? amount : '') + '"' + (s.count ? '' : ' disabled') + '> €</label>'
      + '<span class="grf-grow"></span>'
      + '<button type="button" class="grf-btn ok" id="grf-pay"' + (s.count && !state.busy ? '' : ' disabled') + '>Encaisser</button></div></div>';
  }

  // ── Settings ─────────────────────────────────────────────────────────────
  function draft() {
    if (!state.draft) {
      var c = state.desk.config || {};
      state.draft = {
        tariffs: JSON.parse(JSON.stringify(c.tariffs || [])),
        documents: JSON.parse(JSON.stringify(c.documents || [])),
        requireDocuments: !!c.requireDocuments,
        organizer: Object.assign({ mention: 'TVA non applicable, art. 261-7-1° b du CGI' }, c.organizer || {}),
        invoicePrefix: c.invoicePrefix != null ? c.invoicePrefix : ((state.desk.tournament && state.desk.tournament.code) || 'F') + '-'
      };
    }
    return state.draft;
  }

  function renderSettings() {
    var dr = draft();
    var ro = G.canWrite ? '' : ' disabled';
    var tariffs = dr.tariffs.map(function (t, i) {
      var ranks = (t.ranks || []).map(function (c, r) {
        var last = r === t.ranks.length - 1;
        return '<label>' + (last ? ordinal(r + 1) + ' et suivants' : ordinal(r + 1) + ' départ') + '<input class="grf-input num" data-rank="' + i + ':' + r + '" inputmode="decimal" value="' + ((Number(c) || 0) / 100).toFixed(2).replace('.', ',') + '"' + ro + '></label>';
      }).join('');
      var ex = [1, 2, 3].map(function (n) { var rk = t.ranks || [0]; return Number(rk[Math.min(n, rk.length) - 1]) || 0; });
      return '<div class="grf-card grf-tariff">'
        + '<div class="row"><span class="grf-label">Nom</span><input class="grf-input" data-tf="' + i + ':label" value="' + esc(t.label) + '"' + ro + '></div>'
        + '<div class="row"><span class="grf-label">Armes</span><input class="grf-input" data-tf="' + i + ':divisions" placeholder="toutes (ex. CL, CO)" value="' + esc((t.divisions || []).join(', ')) + '"' + ro + '></div>'
        + '<div class="row"><span class="grf-label">Classes</span><input class="grf-input" data-tf="' + i + ':classes" placeholder="toutes (ex. S1*, U18H)" value="' + esc((t.classes || []).join(', ')) + '"' + ro + '></div>'
        + '<div class="row"><span class="grf-label">Cat. d’âge</span><input class="grf-input" data-tf="' + i + ':ageClasses" placeholder="toutes" value="' + esc((t.ageClasses || []).join(', ')) + '"' + ro + '></div>'
        + '<div class="grf-ranks">' + ranks + (G.canWrite ? '<button type="button" class="grf-btn ghost small" data-rank-add="' + i + '">+ prix</button>' + (t.ranks.length > 1 ? '<button type="button" class="grf-btn ghost small" data-rank-del="' + i + '">− prix</button>' : '') : '') + '</div>'
        + '<div class="grf-example">3 départs : <b class="num">' + ex.map(eur).join(' + ') + ' = ' + eur(ex[0] + ex[1] + ex[2]) + '</b></div>'
        + (G.canWrite ? '<div><button type="button" class="grf-btn danger small" data-tf-del="' + i + '">Supprimer ce tarif</button></div>' : '') + '</div>';
    }).join('');
    var acc = state.desk.accPrices || [];
    var docs = dr.documents.map(function (doc, i) {
      return '<div class="grf-doc"><input class="grf-input" data-docl="' + i + '" value="' + esc(docLabel(doc)) + '"' + ro + '>'
        + '<label style="display:flex;gap:6px;align-items:center;font-size:13px"><input type="checkbox" data-docr="' + i + '"' + (doc.required ? ' checked' : '') + ro + '> obligatoire</label>'
        + (G.canWrite ? '<button type="button" class="grf-btn ghost small" data-doc-del="' + i + '">Retirer</button>' : '') + '</div>';
    }).join('');
    var o = dr.organizer;
    return '<div class="grf-club-head"><div><h3>Tarifs</h3><small class="grf-muted">Un prix par départ, dans l’ordre où l’archer tire (par licence, même s’il change d’arme). Le dernier prix vaut pour les départs suivants. « U18* » = toutes les classes qui commencent par U18. Le tarif le plus précis l’emporte.</small></div>'
      + (G.canWrite ? '<button type="button" class="grf-btn ghost" data-tf-add="1">+ Ajouter un tarif</button>' : '') + '</div>'
      + '<div class="grf-tariffs">' + (tariffs || '<div class="grf-card">Aucun tarif : chaque départ prend le prix de la grille Ianseo.</div>') + '</div>'
      + '<div class="grf-card" style="margin-top:12px"><span class="grf-label">Sans tarif correspondant</span><p style="margin:4px 0 0">Le départ prend le prix de la grille Ianseo (<i>Accréditation › Tarifs</i>)'
      + (acc.length ? ' : ' + acc.map(function (a) { return '<span class="grf-tag">' + esc(a.divClass) + '</span> ' + eur(a.priceCents); }).join(', ') : ', vide pour cette compétition : un tel départ apparaît « sans prix »') + '.</p></div>'
      + '<div class="grf-settings"><div class="grf-card grf-form"><span class="grf-label">Pièces à vérifier à l’accueil</span>' + docs
      + (G.canWrite ? '<div><button type="button" class="grf-btn ghost small" data-doc-add="1">+ Ajouter une pièce</button></div>' : '')
      + '<label style="display:flex;gap:6px;align-items:center"><input type="checkbox" id="grf-reqdocs"' + (dr.requireDocuments ? ' checked' : '') + ro + '> Pas de « présent » sans les pièces obligatoires</label></div>'
      + '<div class="grf-card grf-form"><span class="grf-label">Factures</span>'
      + '<label>Organisateur<input class="grf-input" data-org="name" value="' + esc(o.name || '') + '"' + ro + '></label>'
      + '<label>Adresse<textarea class="grf-input" rows="2" data-org="address"' + ro + '>' + esc(o.address || '') + '</textarea></label>'
      + '<label>SIRET / RNA<input class="grf-input" data-org="legalId" value="' + esc(o.legalId || '') + '"' + ro + '></label>'
      + '<label>Mention légale<input class="grf-input" data-org="mention" value="' + esc(o.mention || '') + '"' + ro + '></label>'
      + '<label>Préfixe des numéros<input class="grf-input" id="grf-prefix" value="' + esc(dr.invoicePrefix) + '"' + ro + '></label>'
      + '<small class="grf-muted">Numérotation commune avec Compet+ : une seule suite de factures par compétition.</small></div></div>'
      + (G.canWrite ? '<div class="grf-savebar">' + (state.dirty ? '<span class="grf-muted">Modifications non enregistrées</span><button type="button" class="grf-btn ghost" data-settings="reset">Annuler</button>' : '')
        + '<button type="button" class="grf-btn" data-settings="save"' + (state.dirty ? '' : ' disabled') + '>Enregistrer les réglages</button></div>' : '');
  }

  // ── Report ───────────────────────────────────────────────────────────────
  function renderReport() {
    var r = state.desk.report;
    var tiles = [['Attendu', r.dueCents, ''], ['Encaissé', r.collectedCents, 'ok'], ['Reste dû', r.outstandingCents, 'warn'], ['Avoirs', r.creditCents, ''], ['Exonérations', r.exemptCents, '']]
      .map(function (x) { return '<div class="grf-card grf-tile ' + x[2] + '"><span class="grf-label">' + x[0] + '</span><div class="v num">' + eur(x[1]) + '</div></div>'; }).join('');
    var tot = r.byMethod.reduce(function (s, m) { return s + m.amountCents; }, 0) || 1;
    var methods = '<table><thead><tr><th>Moyen</th><th class="r">Paiements</th><th class="r">Montant</th><th>Part</th></tr></thead><tbody>'
      + (r.byMethod.map(function (m) { return '<tr><td>' + esc(m.method) + '</td><td class="r num">' + m.count + '</td><td class="r num">' + eur(m.amountCents) + '</td><td><div class="grf-bar"><span style="width:' + Math.round(m.amountCents * 100 / tot) + '%"></span></div></td></tr>'; }).join('') || '<tr><td colspan="4" class="grf-muted">Aucun paiement.</td></tr>')
      + '</tbody><tfoot><tr><td>Total</td><td></td><td class="r num">' + eur(r.collectedCents) + '</td><td></td></tr></tfoot></table>';
    var sources = Object.keys(r.bySource || {});
    var bySource = sources.length ? '<p class="grf-muted" style="margin:8px 0 0;font-size:13px">Saisi depuis : ' + sources.map(function (k) { return esc(k) + ' ' + eur(r.bySource[k]); }).join(' · ') + '</p>' : '';
    var tariffs = '<table><thead><tr><th>Tarif</th><th>Rang</th><th class="r">Départs</th><th class="r">Dû</th><th class="r">Encaissé</th></tr></thead><tbody>'
      + r.byTariff.map(function (t) { return '<tr><td>' + esc(t.tariff) + '</td><td>' + ordinal(t.rank) + '</td><td class="r num">' + t.departures + '</td><td class="r num">' + eur(t.dueCents) + '</td><td class="r num">' + eur(t.paidCents) + '</td></tr>'; }).join('') + '</tbody></table>';
    var clubs = '<table><thead><tr><th>Club</th><th class="r">Archers</th><th class="r">Départs</th><th class="r">Dû</th><th class="r">Encaissé</th><th class="r">Reste</th><th>État</th></tr></thead><tbody>'
      + r.byClub.map(function (c) {
        var left = Math.max(0, c.balanceCents);
        var st = c.dueCents === 0 ? '<span class="grf-pill exempt">Rien à payer</span>' : left <= 0 ? '<span class="grf-pill paid">Soldé</span>' : c.paidCents ? '<span class="grf-pill partial">Partiel</span>' : '<span class="grf-pill due">À payer</span>';
        return '<tr><td>' + esc(c.name) + ' <span class="grf-tag">' + esc(c.code) + '</span></td><td class="r num">' + c.people + '</td><td class="r num">' + c.departures + '</td><td class="r num">' + eur(c.dueCents) + '</td><td class="r num">' + eur(c.paidCents) + '</td><td class="r num">' + eur(left) + '</td><td>' + st + '</td></tr>';
      }).join('') + '</tbody><tfoot><tr><td>Total</td><td class="r num">' + r.people + '</td><td class="r num">' + r.departures + '</td><td class="r num">' + eur(r.dueCents) + '</td><td class="r num">' + eur(r.collectedCents) + '</td><td class="r num">' + eur(r.outstandingCents) + '</td><td></td></tr></tfoot></table>';
    var log = '<table><thead><tr><th>Date (UTC)</th><th>Payeur</th><th>Moyen</th><th>Origine</th><th>Saisi par</th><th class="r">Montant</th><th></th></tr></thead><tbody>'
      + (state.desk.payments.map(function (p) {
        return '<tr class="' + (p.cancelledAt ? 'cancelled' : '') + '"><td class="num">' + esc(String(p.at || '').slice(0, 16).replace('T', ' ')) + '</td><td>' + esc(p.payer && p.payer.label || '') + '</td><td>' + esc(p.methodText) + (p.reference ? ' · ' + esc(p.reference) : '') + '</td><td>' + esc(p.sourceText) + '</td><td>' + esc(p.by || '') + '</td><td class="r num">' + eur(p.amountCents) + '</td>'
          + '<td>' + (!p.cancelledAt && G.canWrite ? '<button type="button" class="grf-btn danger small" data-cancel="' + esc(p.id) + '">Annuler</button>' : '') + '</td></tr>';
      }).join('') || '<tr><td colspan="7" class="grf-muted">Aucun paiement.</td></tr>') + '</tbody></table>';
    var inv = state.desk.invoices.length ? '<div class="grf-card wide"><span class="grf-label">Factures émises</span><div class="grf-tbl"><table><thead><tr><th>Numéro</th><th>Facturé à</th><th>Date</th><th class="r">Montant</th><th></th></tr></thead><tbody>'
      + state.desk.invoices.map(function (i) { return '<tr><td>' + esc(i.number) + '</td><td>' + esc(i.payer && i.payer.name || '') + '</td><td class="num">' + esc(String(i.issuedAt || '').slice(0, 10)) + '</td><td class="r num">' + eur(i.totalCents) + '</td><td><a class="grf-btn ghost small" target="_blank" href="' + G['export'] + '?type=invoice&n=' + i.seq + '">PDF</a></td></tr>'; }).join('')
      + '</tbody></table></div></div>' : '';
    return '<div class="grf-club-head"><div><h3>Bilan financier</h3><small class="grf-muted">' + plural(r.people, 'archer', 'archers') + ' · ' + plural(r.departures, 'départ', 'départs')
      + (r.cancelled ? ' · ' + plural(r.cancelled, 'paiement annulé', 'paiements annulés') : '') + '</small></div>'
      + '<div class="grf-actions"><a class="grf-btn ghost" href="' + G['export'] + '?type=report-csv">Exporter (CSV)</a><a class="grf-btn ghost" target="_blank" href="' + G['export'] + '?type=report-pdf">Imprimer (PDF)</a></div></div>'
      + '<div class="grf-tiles">' + tiles + '</div><div class="grf-report">'
      + '<div class="grf-card"><span class="grf-label">Par moyen de paiement</span><div class="grf-tbl">' + methods + '</div>' + bySource + '</div>'
      + '<div class="grf-card"><span class="grf-label">Par tarif et rang de départ</span><div class="grf-tbl">' + tariffs + '</div></div>'
      + '<div class="grf-card wide"><span class="grf-label">Par club</span><div class="grf-tbl">' + clubs + '</div></div>'
      + '<div class="grf-card wide"><span class="grf-label">Journal des paiements</span><div class="grf-tbl">' + log + '</div></div>' + inv + '</div>';
  }

  // ── Modal (invoice, confirmations) ───────────────────────────────────────
  function modal(html, onOk) {
    var m = document.createElement('div');
    m.className = 'grf-modal'; m.innerHTML = '<div class="grf-card" role="dialog" aria-modal="true">' + html + '<div class="grf-actions" style="justify-content:flex-end"><button type="button" class="grf-btn ghost" data-m="no">Annuler</button><button type="button" class="grf-btn" data-m="ok">Valider</button></div></div>';
    m.addEventListener('click', function (e) {
      var b = e.target.closest('[data-m]');
      if (e.target === m || (b && b.dataset.m === 'no')) { m.remove(); return; }
      if (b && b.dataset.m === 'ok') { onOk(m); m.remove(); }
    });
    document.body.appendChild(m);
    var first = m.querySelector('input,textarea'); if (first) first.focus();
  }

  function openInvoice(kind, key) {
    var d = state.desk;
    var name = kind === 'club' ? ((d.clubs.find(function (c) { return c.code === key; }) || {}).name || '') : ((peopleByKey()[key] || {}).name || '');
    modal('<h3>Facture ' + (kind === 'club' ? 'du club' : 'de l’archer') + '</h3><p class="grf-muted" style="margin:0">Numéro suivant de la compétition, avec tous les départs payants. Elle ne peut plus être modifiée une fois émise.</p>'
      + '<label class="grf-form"><span class="grf-muted">Facturé à</span><input class="grf-input" id="grf-inv-name" value="' + esc(name) + '"></label>'
      + '<label class="grf-form"><span class="grf-muted">Adresse (facultatif)</span><textarea class="grf-input" id="grf-inv-addr" rows="2"></textarea></label>', function (m) {
      act('invoice', { kind: kind, key: key, payerName: m.querySelector('#grf-inv-name').value, payerAddress: m.querySelector('#grf-inv-addr').value }, function (res) {
        window.open(G['export'] + '?type=invoice&n=' + res.invoice.seq, '_blank');
        return 'Facture ' + res.invoice.number + ' émise.';
      });
    });
  }

  // ── Events ───────────────────────────────────────────────────────────────
  function toggleEntries(ids, on) { ids.forEach(function (id) { if (on) state.selected.add(id); else state.selected.delete(id); }); state.amount = ''; }

  root.addEventListener('click', function (e) {
    var b = e.target.closest('button,[data-dep]');
    if (!b || b.disabled) return;
    var ds = b.dataset;
    if (ds.tab) { if (state.dirty && ds.tab !== 'settings') { toast('Réglages non enregistrés : enregistrez ou annulez d’abord.', true); return; } state.tab = ds.tab; try { sessionStorage.setItem('grf.tab', ds.tab); } catch (x) { /* ignore */ } render(); return; }
    if (ds.club) { state.club = ds.club; state.selected.clear(); state.amount = ''; render(); return; }
    if (ds.method) { state.method = ds.method; render(); return; }
    if (ds.select) {
      var club = currentClub();
      if (ds.select === 'none') state.selected.clear();
      else clubPeople(club).forEach(function (p) { p.departures.forEach(function (x) { if (owedOf(x) > 0) state.selected.add(x.entryId); }); });
      state.amount = ''; render(); return;
    }
    if (b.id === 'grf-pay') { pay(); return; }
    if (ds.cancel) {
      var pay0 = state.desk.payments.find(function (p) { return p.id === ds.cancel; });
      modal('<h3>Annuler ce paiement ?</h3><p style="margin:0">' + esc(pay0 && pay0.payer && pay0.payer.label || '') + ' · ' + eur(pay0 ? pay0.amountCents : 0) + ' · ' + esc(pay0 ? pay0.methodText : '') + '</p><p class="grf-muted" style="margin:0">Il reste visible, barré, dans le journal ; les départs concernés redeviennent à payer.</p>',
        function () { act('cancel', { id: ds.cancel }, 'Paiement annulé.'); });
      return;
    }
    if (ds.checkin) { act('checkin', { key: ds.checkin, on: b.getAttribute('aria-pressed') === 'true' ? '0' : '1' }); return; }
    if (ds.doc) { act('document', { key: ds.key, doc: ds.doc, on: b.getAttribute('aria-pressed') === 'true' ? '0' : '1' }); return; }
    if (ds.exempt) { act('exempt', { key: ds.exempt, on: b.getAttribute('aria-pressed') === 'true' ? '0' : '1' }, b.getAttribute('aria-pressed') === 'true' ? 'Exonération retirée.' : 'Archer exonéré.'); return; }
    if (ds.invoice) { openInvoice(ds.invoice, ds.key); return; }
    // settings
    var dr = state.draft;
    if (ds.tfAdd) { draft().tariffs.push({ id: '', label: 'Nouveau tarif', divisions: [], classes: [], ageClasses: [], ranks: [1000] }); state.dirty = true; render(); return; }
    if (ds.tfDel != null && dr) { dr.tariffs.splice(+ds.tfDel, 1); state.dirty = true; render(); return; }
    if (ds.rankAdd != null && dr) { var tr = dr.tariffs[+ds.rankAdd]; tr.ranks.push(tr.ranks[tr.ranks.length - 1] || 0); state.dirty = true; render(); return; }
    if (ds.rankDel != null && dr) { dr.tariffs[+ds.rankDel].ranks.pop(); state.dirty = true; render(); return; }
    if (ds.docAdd) { draft().documents.push({ id: '', label: 'Nouvelle pièce', required: false }); state.dirty = true; render(); return; }
    if (ds.docDel != null && dr) { dr.documents.splice(+ds.docDel, 1); state.dirty = true; render(); return; }
    if (ds.settings === 'reset') { state.draft = null; state.dirty = false; render(); return; }
    if (ds.settings === 'save') { saveSettings(); }
  });

  root.addEventListener('change', function (e) {
    var el = e.target, ds = el.dataset;
    if (ds.dep) { toggleEntries([+ds.dep], el.checked); render(); return; }
    if (ds.person) {
      var p = peopleByKey()[ds.person];
      toggleEntries(p.departures.filter(function (x) { return owedOf(x) > 0; }).map(function (x) { return x.entryId; }), el.checked); render(); return;
    }
    var dr = state.draft;
    if (!dr) return;
    if (ds.tf) {
      var parts = ds.tf.split(':'), t = dr.tariffs[+parts[0]];
      t[parts[1]] = parts[1] === 'label' ? el.value : el.value.split(',').map(function (s) { return s.trim().toUpperCase(); }).filter(Boolean);
    } else if (ds.rank) {
      var rp = ds.rank.split(':'); var v = Math.round(parseFloat(el.value.replace(',', '.')) * 100);
      if (!isFinite(v) || v < 0) { toast('Prix invalide.', true); render(); return; }
      dr.tariffs[+rp[0]].ranks[+rp[1]] = v;
    } else if (ds.docl != null) dr.documents[+ds.docl].label = el.value;
    else if (ds.docr != null) dr.documents[+ds.docr].required = el.checked;
    else if (ds.org) dr.organizer[ds.org] = el.value;
    else if (el.id === 'grf-reqdocs') dr.requireDocuments = el.checked;
    else if (el.id === 'grf-prefix') dr.invoicePrefix = el.value;
    else return;
    state.dirty = true;
    // A text field changes on blur: re-rendering now would swallow a click on "Enregistrer".
    if (el.type === 'checkbox') render(); else syncSavebar();
  });

  function syncSavebar() {
    var save = root.querySelector('[data-settings="save"]');
    if (save) save.disabled = false;
  }

  root.addEventListener('input', function (e) {
    var el = e.target;
    if (el.id === 'grf-q') {
      state.q = el.value; var pos = el.selectionStart; render();
      var again = document.getElementById('grf-q'); if (again) { again.focus(); again.setSelectionRange(pos, pos); }
    } else if (el.id === 'grf-ref') state.reference = el.value;
    else if (el.id === 'grf-mlabel') state.methodLabel = el.value;
    else if (el.id === 'grf-amount') state.amount = el.value;
  });

  function pay() {
    var s = selectionInfo();
    if (!s.count) return;
    var club = currentClub();
    var person = s.owners.length === 1 ? s.owners[0] : null;
    var params = { kind: person ? 'person' : 'club', key: person || club.code, entryIds: Array.from(state.selected).join(','), method: state.method, methodLabel: state.methodLabel, reference: state.reference };
    var typed = state.amount.trim();
    if (typed !== '') {
      var cents = Math.round(parseFloat(typed.replace(',', '.')) * 100);
      if (!isFinite(cents) || cents <= 0) { toast('Montant invalide.', true); return; }
      if (cents !== s.total) params.amount = typed;
    }
    var who = person ? peopleByKey()[person].name : club.name;
    act('pay', params, function (res) {
      state.selected.clear(); state.amount = ''; state.reference = '';
      return eur(res.payment.amountCents) + ' encaissés (' + res.payment.method.replace('cash', 'espèces').replace('card', 'carte').replace('cheque', 'chèque').replace('transfer', 'virement').replace('other', state.methodLabel || 'autre') + ') pour ' + who + '.';
    });
  }

  function saveSettings() {
    var dr = state.draft; if (!dr) return;
    act('config', { config: JSON.stringify(dr) }, 'Réglages enregistrés.').then(function (res) { if (res) { state.draft = null; state.dirty = false; render(); } });
  }

  window.addEventListener('beforeunload', function (e) { if (state.dirty) { e.preventDefault(); e.returnValue = ''; } });

  if (!G.hasTournament) { render(); return; }
  call('desk').then(function (res) {
    if (!res.ok) { root.innerHTML = '<div class="grf-note bad">' + esc(res.message || 'Erreur.') + '</div>'; return; }
    state.desk = res.desk; render();
  });
})();
