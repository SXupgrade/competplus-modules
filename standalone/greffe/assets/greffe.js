/* Greffe — screen. Every amount comes from the server (api.php ?action=desk), computed by the
   same ledger as Compet+ and Quiver+; this file only shows it and sends what was ticked.
   Dense on purpose: help lives in small "?" bubbles (data-tip), not in sentences on screen. */
(function () {
  'use strict';
  var G = window.GRF || {};
  var root = document.getElementById('grf-app');
  if (!root) return;
  // The page's own text says "Chargement de la greffe…": replacing it at once shows the script runs.
  root.innerHTML = '<p class="grf-muted">Chargement des données…</p>';

  /** Anything that goes wrong before or while drawing is shown on screen, never a silent blank. */
  function fail(message, retry) {
    root.innerHTML = '<div class="grf-card" role="alert"><b>La greffe n’a pas pu s’afficher.</b><p style="margin:6px 0">' + esc(message) + '</p>'
      + (retry ? '<button type="button" class="grf-btn" id="grf-retry">Réessayer</button>' : '') + '</div>';
    var r = document.getElementById('grf-retry');
    if (r) r.onclick = function () { root.innerHTML = '<p class="grf-muted">Chargement des données…</p>'; load(); };
  }
  window.addEventListener('error', function (e) {
    if (!e.filename || e.filename.indexOf('greffe.js') < 0) return;
    fail('Erreur du script : ' + e.message + ' (ligne ' + e.lineno + '). Navigateur : ' + navigator.userAgent, true);
  });

  var METHODS = [['cash', 'Espèces'], ['card', 'Carte'], ['cheque', 'Chèque'], ['transfer', 'Virement'], ['other', 'Autre']];
  var DOC_LABELS = { licence: 'Licence', medical: 'Certificat médical' };
  var STATUS = { due: 'À payer', partial: 'Partiel', paid: 'Payé', free: 'Gratuit', exempt: 'Exonéré' };
  var HELP = {
    desk: 'Cochez un archer pour tous ses départs, ou un seul départ, puis encaissez en bas. Le 2e départ d’un archer prend le 2e prix de son tarif (par licence, même avec un autre arc). Un club qui paie plus que le dû garde un avoir.',
    tariffs: 'Un prix par départ, dans l’ordre où l’archer tire ; le dernier prix vaut pour les départs suivants. Classes : par âge de début de classe (bornes), ou une liste de codes (« U18* » = toutes les classes qui commencent par U18) ; armes : vide = toutes. Le tarif le plus précis l’emporte. Sans tarif : grille de prix d’Ianseo (Accréditation › Tarifs).',
    docs: 'Pièces à cocher à l’accueil. « Obligatoire » : signalée en orange tant qu’elle manque.',
    invoices: 'Numérotation commune avec Compet+ : une seule suite de factures par compétition.',
    wizard: 'Chaque tarif prend les classes dont l’âge de début (Ianseo › Divisions et classes) est entre les deux bornes. Proposé : Jeune = classes débutant à 18 ans ou avant (Découverte 1–127 comprise), Adulte = à partir de 19 ans. Tout reste modifiable ensuite dans Tarifs et réglages.',
    selection: 'Mode A–Z : chaque clic sur un archer à gauche l’ajoute ici avec ses départs dus (dans le départ choisi), quel que soit son club. Un seul encaissement règle toute la sélection.',
    checkin: 'À l’encaissement, les archers réglés sont marqués présents (sauf si une pièce obligatoire manque). Pratique quand on paie en arrivant ; à décocher si l’on encaisse à l’avance.',
    report: 'Encaissé = somme des paiements non annulés. Avoirs = trop-perçus (club ou archer). Exonérations = prix non demandé aux archers exonérés.'
  };

  var state = {
    desk: null, tab: 'desk', club: null, q: '', selected: new Set(), method: 'cheque', methodLabel: '', reference: '',
    amount: '', busy: false, draft: null, dirty: false, focusNew: false, wizard: null, listMode: 'clubs', session: 0, pinned: new Set(), hideSettled: false
  };
  try {
    state.tab = sessionStorage.getItem('grf.tab') || 'desk';
    state.listMode = sessionStorage.getItem('grf.mode') === 'az' ? 'az' : 'clubs';
    state.session = +(sessionStorage.getItem('grf.session') || 0) || 0;
    state.hideSettled = sessionStorage.getItem('grf.hide') === '1';
  } catch (e) { /* private mode */ }

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  // Ianseo's currency (Tournament.ToCurrency) is free text, usually a symbol ("€"), which
  // Intl.NumberFormat refuses: map the usual symbols to their ISO code, else show the text as typed.
  var CURRENCIES = { '€': 'EUR', 'EURO': 'EUR', 'EUROS': 'EUR', '$': 'USD', 'US$': 'USD', '£': 'GBP', 'FR': 'CHF', 'FRS': 'CHF', '¥': 'JPY' };
  var moneyFormat = { raw: null, fmt: null, text: '' };
  function eur(c) {
    var raw = String((state.desk && state.desk.tournament && state.desk.tournament.currency) || '').trim();
    if (moneyFormat.raw !== raw) {
      var up = raw.toUpperCase();
      var code = raw === '' ? 'EUR' : (CURRENCIES[raw] || CURRENCIES[up] || (/^[A-Z]{3}$/.test(up) ? up : ''));
      var fmt = null;
      if (code) { try { fmt = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: code }); } catch (e) { fmt = null; } }
      moneyFormat = { raw: raw, fmt: fmt, text: raw };
    }
    var value = (Number(c) || 0) / 100;
    return moneyFormat.fmt ? moneyFormat.fmt.format(value)
      : value.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '\u00a0' + moneyFormat.text;
  }
  function ordinal(n) { return n === 1 ? '1er' : n + 'e'; }
  function docLabel(d) { return d.label || DOC_LABELS[d.id] || d.id; }
  function plural(n, one, many) { return n + ' ' + (n > 1 ? many : one); }
  function help(key) { return '<span class="grf-help" tabindex="0" role="note" aria-label="' + esc(HELP[key]) + '" data-tip="' + esc(HELP[key]) + '">?</span>'; }
  function dis(on) { return on ? '' : ' disabled'; }
  /** UTF-8 JSON as base64url: shared-hosting firewalls reject braces and quotes in a query string. */
  function b64(obj) { return btoa(unescape(encodeURIComponent(JSON.stringify(obj)))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }

  function call(action, params) {
    var q = new URLSearchParams(params || {});
    q.set('action', action);
    if (action !== 'desk') q.set('token', G.token || '');
    var ctrl = window.AbortController ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, 30000) : null;
    return fetch(G.api + '?' + q.toString(), { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store', signal: ctrl ? ctrl.signal : undefined })
      .then(function (res) {
        clearTimeout(timer);
        return res.json().catch(function () {
          return { ok: false, message: 'Le serveur a refusé la requête (HTTP ' + res.status + ') : pare-feu de l’hébergeur, ou session Ianseo expirée (rechargez la page).' };
        });
      })
      .catch(function (e) {
        clearTimeout(timer);
        return { ok: false, message: e && e.name === 'AbortError' ? 'Le serveur ne répond pas (plus de 30 secondes).' : 'Serveur injoignable (réseau ?).' };
      });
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
    clearTimeout(toastTimer); toastTimer = setTimeout(function () { t.hidden = true; }, bad ? 6000 : 3000);
  }

  // ── Helpers on the desk ──────────────────────────────────────────────────
  function peopleByKey() { var m = {}; state.desk.people.forEach(function (p) { m[p.key] = p; }); return m; }
  function clubPeople(club) { var m = peopleByKey(); return club.people.map(function (k) { return m[k]; }).filter(Boolean); }
  function currentClub() { var d = state.desk; return d.clubs.find(function (c) { return c.code === state.club; }) || d.clubs[0] || null; }
  function owedOf(dep) { return Math.max(0, dep.priceCents - dep.paidCents); }
  function selectionInfo() {
    // Ticks survive a change of club: the selection can span several archers and several clubs.
    var total = 0, owners = {}, clubs = {}, count = 0;
    state.desk.people.forEach(function (p) {
      p.departures.forEach(function (d) {
        if (!state.selected.has(d.entryId)) return;
        if (owedOf(d) <= 0) { state.selected.delete(d.entryId); return; } // paid meanwhile
        total += owedOf(d); owners[p.key] = true; clubs[p.club.code || '—'] = true; count++;
      });
    });
    return { total: total, count: count, owners: Object.keys(owners), clubs: Object.keys(clubs) };
  }
  function inSession(p) { return !state.session || p.departures.some(function (d) { return d.session === state.session; }); }
  function inScope(d) { return !state.session || d.session === state.session; }
  /** Still something to pay in the chosen départ (or any départ). */
  function hasOwed(p) { return p.departures.some(function (d) { return inScope(d) && owedOf(d) > 0; }); }
  /** Shown in the lists: in the chosen départ, and not settled when "Masquer les payés" is ticked. */
  function visible(p) { return inSession(p) && (!state.hideSettled || hasOwed(p)); }
  function matches(p, q) { return (p.name + ' ' + p.code + ' ' + p.club.name + ' ' + p.club.code).toLowerCase().indexOf(q) >= 0; }

  // ── Rendering ────────────────────────────────────────────────────────────
  function render() {
    try { draw(); } catch (e) { fail('Erreur d’affichage : ' + (e && e.message) + '. Navigateur : ' + navigator.userAgent, true); }
  }

  function draw() {
    var d = state.desk;
    if (!G.hasTournament) { root.innerHTML = '<p>Ouvrez d’abord une compétition dans Ianseo.</p>'; return; }
    if (!d) { root.innerHTML = '<p class="grf-muted">Chargement…</p>'; return; }
    if (state.wizard) { root.innerHTML = renderWizard(); return; }
    var r = d.report;
    root.innerHTML = '<div class="grf-top"><h2>Greffe</h2><div class="grf-tabs" role="tablist" aria-label="Sections">'
      + [['desk', 'Guichet'], ['settings', 'Tarifs et réglages'], ['report', 'Bilan']].map(function (x) {
        return '<button type="button" role="tab" data-tab="' + x[0] + '" aria-selected="' + (state.tab === x[0]) + '">' + x[1] + '</button>';
      }).join('') + '</div>'
      + (d.totals.unpriced ? '<button type="button" class="grf-flag bad" data-tab="settings" title="Départs qu’aucun tarif ne couvre">' + plural(d.totals.unpriced, 'archer sans prix', 'archers sans prix') + '</button>' : '')
      + (G.canWrite ? '' : '<span class="grf-flag" title="Droit « Accréditation » en lecture seule">Lecture seule</span>')
      + '<span class="grf-stats num">' + plural(d.totals.people, 'archer', 'archers') + ' · ' + plural(d.totals.checkedIn, 'présent', 'présents')
      + ' · encaissé ' + eur(r.collectedCents) + ' · reste ' + eur(r.outstandingCents) + '</span></div><div id="grf-view"></div>';
    var view = document.getElementById('grf-view');
    view.innerHTML = state.tab === 'settings' ? renderSettings() : state.tab === 'report' ? renderReport() : renderDesk();
    if (state.focusNew) {
      state.focusNew = false;
      var input = root.querySelector('[data-tf="0:label"]');
      if (input) { input.focus(); input.select(); input.scrollIntoView({ block: 'center' }); }
    }
  }

  function renderDesk() {
    var d = state.desk;
    if (!d.clubs.length) return '<div class="grf-card">Aucun archer inscrit dans cette compétition.</div>';
    var q = state.q.trim().toLowerCase();
    var sessions = d.sessions || [];
    var modes = '<div class="grf-seg" role="group" aria-label="Liste"><button type="button" data-mode="clubs" aria-pressed="' + (state.listMode === 'clubs') + '">Clubs</button>'
      + '<button type="button" data-mode="az" aria-pressed="' + (state.listMode === 'az') + '" title="Archers par ordre alphabétique ; un clic ajoute l’archer à la sélection">A–Z</button></div>';
    var sess = sessions.length > 1 ? '<select class="grf-input" id="grf-session" aria-label="Départ">'
      + '<option value="0">Tous les départs</option>' + sessions.map(function (x) { return '<option value="' + x.order + '"' + (state.session === x.order ? ' selected' : '') + '>' + esc(x.name || 'Départ ' + x.order) + '</option>'; }).join('') + '</select>' : '';
    var list;
    if (state.listMode === 'az') {
      var people = d.people.filter(function (p) { return visible(p) && (!q || matches(p, q)); });
      list = people.map(function (p) {
        var bal = Math.max(0, p.balanceCents);
        var pill = p.status === 'exempt' ? '<span class="grf-pill exempt">exo.</span>' : bal <= 0 ? '<span class="grf-pill paid">✓</span>' : '<span class="grf-pill due num">' + eur(bal) + '</span>';
        return '<button type="button" class="grf-club" data-pin="' + esc(p.key) + '" aria-pressed="' + state.pinned.has(p.key) + '" title="' + esc(p.name + ' · ' + p.club.name) + '"><b>' + esc(p.name) + '</b>'
          + '<small>' + esc(p.club.code) + (p.checkedIn ? ' · présent' : '') + '</small><span class="bal">' + pill + '</span></button>';
      }).join('') || '<p class="grf-muted">Aucun archer.</p>';
    } else {
      var clubs = d.clubs.filter(function (c) { return clubPeople(c).some(function (p) { return visible(p) && (!q || matches(p, q)); }); });
      if (!clubs.some(function (c) { return c.code === state.club; }) && clubs.length) state.club = clubs[0].code;
      list = clubs.map(function (c) {
        var bal = Math.max(0, c.balanceCents);
        var pill = c.dueCents === 0 ? '<span class="grf-pill exempt">—</span>' : bal <= 0 ? '<span class="grf-pill paid">Soldé</span>' : '<span class="grf-pill due num">' + eur(bal) + '</span>';
        var n = clubPeople(c).filter(visible).length;
        return '<button type="button" class="grf-club" data-club="' + esc(c.code) + '" aria-pressed="' + (c.code === state.club) + '" title="' + esc(c.name) + '"><b>' + esc(c.name) + '</b>'
          + '<small class="num">' + esc(c.code) + ' · ' + n + ' arch. · ' + c.checkedIn + ' prés.</small><span class="bal">' + pill + '</span></button>';
      }).join('') || '<p class="grf-muted">Aucun résultat.</p>';
    }
    var hide = '<label class="grf-hide" title="Cacher les archers qui n’ont plus rien à payer (dans le départ choisi)"><input type="checkbox" id="grf-hide"' + (state.hideSettled ? ' checked' : '') + '> Masquer les payés</label>';
    return '<div class="grf-desk"><aside class="grf-card"><div class="grf-listbar">' + modes + sess + hide + '</div>'
      + '<input id="grf-q" class="grf-search" placeholder="' + (state.listMode === 'az' ? 'Archer, licence, club…' : 'Club, archer, licence…') + '" aria-label="Rechercher" autocomplete="off" value="' + esc(state.q) + '">'
      + '<div class="grf-clubs">' + list + '</div></aside><div>' + (state.listMode === 'az' ? renderSelection(q) : renderClub(currentClub(), q)) + '</div></div>';
  }

  function personRow(p, q) {
    var d = state.desk;
    var docs = d.config.documents || [];
    var w = G.canWrite;
    var open = p.departures.filter(function (x) { return owedOf(x) > 0 && inScope(x); });
    var allSel = open.length > 0 && open.every(function (x) { return state.selected.has(x.entryId); });
    var first = p.departures[0] || {};
    var tariff = first.exempt ? 'exonéré' : first.tariffLabel || (first.unpriced ? 'sans prix' : 'grille Ianseo');
    var cats = p.departures.map(function (x) { return (x.division + ' ' + x.cls).trim(); }).filter(function (v, i, a) { return a.indexOf(v) === i; }).join(', ');
    var deps = p.departures.map(function (x) {
      var off = inScope(x) ? '' : ' off';
      var label = esc(x.sessionLabel || ('Départ ' + x.session));
      var tip = esc((x.sessionLabel || 'Départ ' + x.session) + (x.targetNo ? ' · cible ' + x.targetNo : '') + ' · ' + ordinal(x.rank) + ' départ' + (x.tariffLabel ? ' · ' + x.tariffLabel : '') + (x.paidCents > 0 && owedOf(x) > 0 ? ' · déjà réglé ' + eur(x.paidCents) : ''));
      if (x.exempt) return '<span class="grf-dep exempt' + off + '" title="' + tip + '">' + label + ' · exo.</span>';
      if (x.unpriced) return '<span class="grf-dep unpriced' + off + '" title="' + tip + '">' + label + ' · sans prix</span>';
      if (x.priceCents === 0) return '<span class="grf-dep free' + off + '" title="' + tip + '">' + label + ' · 0 €</span>';
      if (owedOf(x) === 0) return '<span class="grf-dep paid' + off + '" title="' + tip + ' · payé">✓ ' + label + ' <span class="num">' + eur(x.priceCents) + '</span></span>';
      var sel = state.selected.has(x.entryId);
      return '<label class="grf-dep' + (sel ? ' sel' : '') + off + '" title="' + tip + '"><input type="checkbox" data-dep="' + x.entryId + '"' + (sel ? ' checked' : '') + dis(w) + '>'
        + label + '<sup>' + ordinal(x.rank) + '</sup> <b class="num">' + eur(owedOf(x)) + '</b></label>';
    }).join('');
    var blocked = d.config.requireDocuments && !p.documentsOk;
    var tools = '<button type="button" class="grf-tog" data-checkin="' + esc(p.key) + '" aria-pressed="' + !!p.checkedIn + '"' + dis(w && !blocked) + (blocked ? ' title="Pièces obligatoires manquantes"' : '') + '>' + (p.checkedIn ? '✓ ' : '') + 'Présent</button>'
      + docs.map(function (doc) {
        var on = !!(p.documents && p.documents[doc.id]);
        var full = docLabel(doc);
        return '<button type="button" class="grf-tog' + (doc.required ? ' need' : '') + '" data-doc="' + esc(doc.id) + '" data-key="' + esc(p.key) + '" aria-pressed="' + on + '" title="' + esc(full + (doc.required ? ' (obligatoire)' : '')) + '"' + dis(w) + '>' + (on ? '✓ ' : '') + esc(full.split(' ')[0]) + '</button>';
      }).join('')
      + (w ? '<details class="grf-more"><summary title="Plus d’actions" aria-label="Plus d’actions pour ' + esc(p.name) + '">⋯</summary><div class="grf-menu">'
        + '<button type="button" data-exempt="' + esc(p.key) + '" data-on="' + (p.status === 'exempt' ? '0' : '1') + '">' + (p.status === 'exempt' ? 'Retirer l’exonération' : 'Exonérer (bénévole, arbitre…)') + '</button>'
        + (p.dueCents > 0 ? '<button type="button" data-invoice="person" data-key="' + esc(p.key) + '">Facture de l’archer</button>' : '')
        + '<button type="button" data-note="' + esc(p.key) + '">' + (p.note ? 'Modifier la note' : 'Ajouter une note') + '</button>'
        + (state.listMode === 'az' ? '<button type="button" data-unpin="' + esc(p.key) + '">Retirer de la sélection</button>' : '') + '</div></details>' : '');
    var sub = [p.code, state.listMode === 'az' ? p.club.name : '', cats, tariff].filter(Boolean).join(' · ');
    return '<div class="grf-archer' + (p.settled ? ' settled' : '') + (q && matches(p, q) ? ' hit' : '') + '">'
      + '<input type="checkbox" aria-label="Tous les départs de ' + esc(p.name) + '" data-person="' + esc(p.key) + '"' + (allSel ? ' checked' : '') + dis(open.length && w) + '>'
      + '<div class="grf-who" title="' + esc(p.name + ' · ' + sub + (p.note ? ' · Note : ' + p.note : '')) + '"><b>' + esc(p.name) + (p.note ? ' <span class="grf-muted">✎</span>' : '') + '</b><small>' + esc(sub) + '</small></div>'
      + '<div class="grf-deps">' + deps + '</div><div class="grf-tools">' + tools + '</div>'
      + '<div class="grf-amount num">' + eur(p.dueCents) + '<br><span class="grf-pill ' + p.status + '">' + (p.balanceCents < 0 ? 'Avoir ' + eur(-p.balanceCents) : (STATUS[p.status] || p.status)) + '</span></div></div>';
  }

  function panelActions(extra) {
    var w = G.canWrite;
    return '<span class="acts"><button type="button" class="grf-btn ghost" data-select="all" title="Cocher tout ce qui reste dû (dans le départ choisi)"' + dis(w) + '>Tout cocher</button>'
      + '<button type="button" class="grf-btn ghost" data-select="none" title="Décocher partout, tous clubs">Décocher</button>' + (extra || '') + '</span>';
  }

  function renderSelection(q) {
    // A–Z mode: the archers picked in the list on the left, from any club, plus anyone with a tick.
    var d = state.desk, s = selectionInfo();
    var keys = {}; state.pinned.forEach(function (k) { keys[k] = true; }); s.owners.forEach(function (k) { keys[k] = true; });
    var people = d.people.filter(function (p) { return keys[p.key]; });
    var due = people.reduce(function (t, p) { return t + Math.max(0, p.balanceCents); }, 0);
    return '<div class="grf-card"><div class="grf-club-head"><h3>Sélection</h3>' + help('selection')
      + '<span class="figs num">' + plural(people.length, 'archer', 'archers') + (people.length ? ' · reste ' + eur(due) : '') + '</span>'
      + panelActions(people.length ? '<button type="button" class="grf-btn ghost" data-unpin-all="1">Vider</button>' : '') + '</div>'
      + (people.length ? people.map(function (p) { return personRow(p, q); }).join('') : '<p class="grf-muted" style="margin:8px 4px">Cliquez sur des archers dans la liste de gauche (tous clubs confondus).</p>')
      + '</div>' + (G.canWrite ? renderPaybar() : '');
  }

  function renderClub(club, q) {
    if (!club) return '';
    var d = state.desk;
    var w = G.canWrite;
    var rows = clubPeople(club).filter(visible).map(function (p) { return personRow(p, q); }).join('');
    var keys = {}; club.people.forEach(function (k) { keys[k] = true; });
    var pays = d.payments.filter(function (pay) {
      return (pay.payer && pay.payer.kind === 'club' && pay.payer.key === club.code) || (pay.allocations || []).some(function (a) { return keys[a.person]; });
    });
    var payList = pays.length ? '<details class="grf-pays"><summary>' + plural(pays.length, 'paiement', 'paiements') + ' pour ce club</summary>' + pays.map(function (pay) {
      return '<div class="grf-pay' + (pay.cancelledAt ? ' cancelled' : '') + '"><span class="num">' + esc(String(pay.at || '').slice(5, 16).replace('T', ' ')) + '</span>'
        + '<span>' + esc(pay.payer && pay.payer.label || '') + '</span><span class="grf-muted">' + esc(pay.methodText) + (pay.reference ? ' · ' + esc(pay.reference) : '') + ' · ' + esc(pay.sourceText) + '</span>'
        + '<b class="num">' + eur(pay.amountCents) + '</b>'
        + (!pay.cancelledAt && w ? '<button type="button" class="grf-btn danger" data-cancel="' + esc(pay.id) + '">Annuler</button>' : '') + '</div>';
    }).join('') + '</details>' : '';
    var bal = Math.max(0, club.balanceCents);
    return '<div class="grf-card"><div class="grf-club-head"><h3>' + esc(club.name) + '</h3>' + help('desk')
      + '<span class="figs num">' + esc(club.code) + ' · dû ' + eur(club.dueCents) + ' · encaissé ' + eur(club.paidCents) + (club.creditCents ? ' · avoir ' + eur(club.creditCents) : '') + (bal ? ' · <b>reste ' + eur(bal) + '</b>' : '') + '</span>'
      + panelActions(club.dueCents > 0 && w ? '<button type="button" class="grf-btn ghost" data-invoice="club" data-key="' + esc(club.code) + '">Facture</button>' : '') + '</div>'
      + (rows || '<p class="grf-muted" style="margin:8px 4px">' + (state.hideSettled ? 'Plus rien à encaisser pour ce club.' : 'Aucun archer de ce club dans ce départ.') + '</p>') + payList + '</div>' + (w ? renderPaybar() : '');
  }

  function renderPaybar() {
    var s = selectionInfo();
    var amount = state.amount !== '' ? state.amount : (s.total / 100).toFixed(2).replace('.', ',');
    return '<div class="grf-paybar"><div class="grf-card">'
      + '<span class="grf-sum num">' + eur(s.total) + '<small>' + (s.count ? plural(s.count, 'départ', 'départs') + ' · ' + plural(s.owners.length, 'archer', 'archers') + (s.clubs.length > 1 ? ' · ' + s.clubs.length + ' clubs' : '') : 'rien de coché') + '</small></span>'
      + '<div class="grf-methods" role="group" aria-label="Moyen de paiement">' + METHODS.map(function (m) {
        return '<button type="button" data-method="' + m[0] + '" aria-pressed="' + (state.method === m[0]) + '">' + m[1] + '</button>';
      }).join('') + '</div>'
      + (state.method === 'other' ? '<input class="grf-input" id="grf-mlabel" placeholder="Lequel ?" aria-label="Autre moyen de paiement" value="' + esc(state.methodLabel) + '">' : '')
      + '<input class="grf-input" id="grf-ref" placeholder="Référence" aria-label="Référence (n° de chèque…)" value="' + esc(state.reference) + '">'
      + '<input class="grf-input num" id="grf-amount" inputmode="decimal" aria-label="Montant encaissé (€)" title="Montant encaissé, modifiable" value="' + esc(s.count ? amount : '') + '"' + dis(s.count) + '>'
      + '<span class="grf-grow"></span><button type="button" class="grf-btn ok" id="grf-pay"' + dis(s.count && !state.busy) + '>Encaisser</button></div></div>';
  }

  // ── Settings ─────────────────────────────────────────────────────────────
  function draft() {
    if (!state.draft) {
      var c = state.desk.config || {};
      state.draft = {
        tariffs: JSON.parse(JSON.stringify(c.tariffs || [])),
        documents: JSON.parse(JSON.stringify(c.documents || [])),
        requireDocuments: !!c.requireDocuments,
        checkInOnPayment: !!c.checkInOnPayment,
        organizer: Object.assign({ mention: 'TVA non applicable, art. 261-7-1° b du CGI' }, c.organizer || {}),
        invoicePrefix: c.invoicePrefix != null ? c.invoicePrefix : ((state.desk.tournament && state.desk.tournament.code) || 'F') + '-'
      };
    }
    return state.draft;
  }

  function renderSettings() {
    var dr = draft();
    var ro = dis(G.canWrite);
    var rows = dr.tariffs.map(function (t, i) {
      var ranks = (t.ranks || []).map(function (c, r) {
        var last = r === t.ranks.length - 1;
        return '<sup>' + ordinal(r + 1) + (last ? '+' : '') + '</sup><input class="grf-input num" data-rank="' + i + ':' + r + '" inputmode="decimal" aria-label="Prix du ' + ordinal(r + 1) + ' départ' + (last ? ' et suivants' : '') + '" value="' + ((Number(c) || 0) / 100).toFixed(2).replace('.', ',') + '"' + ro + '>';
      }).join('');
      var ex = [1, 2, 3].map(function (n) { var rk = t.ranks || [0]; return Number(rk[Math.min(n, rk.length) - 1]) || 0; });
      return '<tr' + (t._new ? ' class="new"' : '') + '><td class="name"><input class="grf-input" data-tf="' + i + ':label" aria-label="Nom du tarif" value="' + esc(t.label) + '"' + ro + '></td>'
        + '<td><input class="grf-input" data-tf="' + i + ':divisions" placeholder="toutes" aria-label="Armes" value="' + esc((t.divisions || []).join(', ')) + '"' + ro + '></td>'
        + '<td><span class="grf-ages"><input class="grf-input num" data-tf="' + i + ':ageMin" inputmode="numeric" placeholder="—" aria-label="Âge de début de classe minimal" value="' + (t.ageMin == null ? '' : t.ageMin) + '"' + ro + '> à '
        + '<input class="grf-input num" data-tf="' + i + ':ageMax" inputmode="numeric" placeholder="—" aria-label="Âge de début de classe maximal" value="' + (t.ageMax == null ? '' : t.ageMax) + '"' + ro + '></span></td>'
        + '<td id="grf-tf-classes-' + i + '">' + (hasBounds(t) ? classChips(tariffClasses(t)) : '<input class="grf-input" data-tf="' + i + ':classes" placeholder="toutes" aria-label="Classes" value="' + esc(tariffClasses(t).join(', ')) + '"' + ro + '>') + '</td>'
        + '<td><div class="grf-ranks" title="3 départs : ' + eur(ex[0] + ex[1] + ex[2]) + '">' + ranks
        + (G.canWrite ? '<button type="button" class="grf-btn icon" data-rank-add="' + i + '" title="Ajouter un prix">+</button>' + (t.ranks.length > 1 ? '<button type="button" class="grf-btn icon" data-rank-del="' + i + '" title="Retirer le dernier prix">−</button>' : '') : '') + '</div></td>'
        + '<td class="r">' + (G.canWrite ? '<button type="button" class="grf-btn icon" data-tf-del="' + i + '" title="Supprimer ce tarif" aria-label="Supprimer le tarif ' + esc(t.label) + '">✕</button>' : '') + '</td></tr>';
    }).join('');
    var acc = state.desk.accPrices || [];
    var docs = dr.documents.map(function (doc, i) {
      return '<div class="grf-docrow"><input class="grf-input" data-docl="' + i + '" aria-label="Nom de la pièce" value="' + esc(docLabel(doc)) + '"' + ro + '>'
        + '<label><input type="checkbox" data-docr="' + i + '"' + (doc.required ? ' checked' : '') + ro + '> obligatoire</label>'
        + (G.canWrite ? '<button type="button" class="grf-btn icon" data-doc-del="' + i + '" title="Retirer cette pièce">✕</button>' : '') + '</div>';
    }).join('');
    var o = dr.organizer;
    return '<div class="grf-card"><div class="grf-sec"><h3>Tarifs</h3>' + help('tariffs')
      + (acc.length ? '<small class="grf-muted">Sans tarif : grille Ianseo (' + acc.map(function (a) { return esc(a.divClass) + ' ' + eur(a.priceCents); }).join(', ') + ')</small>' : '')
      + (G.canWrite ? '<button type="button" class="grf-btn ghost" data-wz="open" style="margin-left:auto">Assistant</button><button type="button" class="grf-btn" data-tf-add="1" style="margin-left:0">+ Tarif</button>' : '') + '</div>'
      + '<div class="grf-tbl grf-tariffs"><table><thead><tr><th>Nom</th><th>Armes</th><th title="Âge de début de la classe (Ianseo › Divisions et classes). Vide = classes saisies à la main.">Classes débutant de … à … ans</th><th>Classes</th><th>Prix par départ (€)</th><th></th></tr></thead><tbody>'
      + (rows || '<tr><td colspan="6" class="grf-muted">Aucun tarif : chaque départ prend le prix de la grille Ianseo.</td></tr>') + '</tbody></table></div></div>'
      + '<div class="grf-settings"><div class="grf-card grf-form"><div class="grf-sec grf-label">Pièces à l’accueil ' + help('docs')
      + (G.canWrite ? '<button type="button" class="grf-btn ghost" data-doc-add="1">+ Pièce</button>' : '') + '</div>' + docs
      + '<label class="grf-docrow"><input type="checkbox" id="grf-reqdocs"' + (dr.requireDocuments ? ' checked' : '') + ro + '> Pas de « présent » sans les pièces obligatoires</label>'
      + '<label class="grf-docrow"><input type="checkbox" id="grf-checkinpay"' + (dr.checkInOnPayment ? ' checked' : '') + ro + '> Encaisser = présent ' + help('checkin') + '</label></div>'
      + '<div class="grf-card grf-form"><div class="grf-sec grf-label">Factures ' + help('invoices') + '</div>'
      + '<span>Organisateur</span><input class="grf-input" data-org="name" value="' + esc(o.name || '') + '"' + ro + '>'
      + '<span>Adresse</span><textarea class="grf-input" rows="2" data-org="address"' + ro + '>' + esc(o.address || '') + '</textarea>'
      + '<span>SIRET / RNA</span><input class="grf-input" data-org="legalId" value="' + esc(o.legalId || '') + '"' + ro + '>'
      + '<span>Mention légale</span><input class="grf-input" data-org="mention" value="' + esc(o.mention || '') + '"' + ro + '>'
      + '<span>Préfixe</span><input class="grf-input" id="grf-prefix" value="' + esc(dr.invoicePrefix) + '"' + ro + '></div></div>'
      + (G.canWrite && state.dirty ? '<div class="grf-savebar"><span>Modifications non enregistrées</span><button type="button" class="grf-btn ghost" data-settings="reset">Annuler</button>'
        + '<button type="button" class="grf-btn" data-settings="save">Enregistrer</button></div>' : '');
  }

  // ── Set-up wizard ────────────────────────────────────────────────────────
  // A tariff can cover the classes whose *start* age (Ianseo: Divisions × Classes, ClAgeFrom) lies
  // between two bounds. The start age, not the end: the season's age limits shift with the period
  // of the year (U21 ends at 19 or 20), while "starts at 18 or before" stays true. Proposed:
  // Jeune = classes starting at 18 or before (Découverte 1–127 included), Adulte = 19 and after.
  var AGE_MAX = 127; // Ianseo stores ages as a signed tinyint

  function hasBounds(t) { return t.ageMin != null || t.ageMax != null; }
  function classesBetween(min, max) {
    var lo = min == null ? 0 : min, hi = max == null ? AGE_MAX : max;
    return (state.desk.classes || []).filter(function (c) { return c.from >= lo && c.from <= hi; }).map(function (c) { return c.id; });
  }
  var NO_CLASS = '#AUCUNE'; // stored for a bounded tariff without any class: matches nobody (an empty list would match everyone)
  function tariffClasses(t) { return hasBounds(t) ? classesBetween(t.ageMin, t.ageMax) : (t.classes || []).filter(function (id) { return id !== NO_CLASS; }); }
  function parseAge(v) { var n = parseInt(String(v).trim(), 10); return isFinite(n) ? Math.max(0, Math.min(AGE_MAX, n)) : null; }
  function classChips(ids) {
    var byId = {}; (state.desk.classes || []).forEach(function (c) { byId[c.id] = c; });
    if (!ids.length) return '<span class="grf-muted">aucune classe</span>';
    return ids.map(function (id) {
      var c = byId[id] || { label: id, from: '?', to: '?', entries: 0 };
      return '<span class="grf-tag" title="' + esc(c.label + ' · ' + c.from + '–' + c.to + ' ans · ' + plural(c.entries, 'archer', 'archers')) + '">' + esc(id) + '</span>';
    }).join(' ');
  }

  function proposeTariffs(classes) {
    if (!classes.length) return [{ label: 'Tarif unique', classes: [], price: 1000 }];
    return [{ label: 'Jeune', ageMin: 0, ageMax: 18, classes: [], price: 800 }, { label: 'Adulte', ageMin: 19, ageMax: AGE_MAX, classes: [], price: 1000 }]
      .filter(function (t) { return classesBetween(t.ageMin, t.ageMax).length; });
  }

  function initWizard() {
    var d = state.desk, c = d.config || {};
    return {
      step: 1,
      tariffs: proposeTariffs(d.classes || []),
      reduction: { on: false, amount: 200 },
      documents: JSON.parse(JSON.stringify(c.documents && c.documents.length ? c.documents : [{ id: 'licence', label: '', required: true }, { id: 'medical', label: '', required: false }])),
      requireDocuments: !!c.requireDocuments,
      checkInOnPayment: c.checkInOnPayment == null ? true : !!c.checkInOnPayment,
      organizer: Object.assign({ name: d.organizerHint || '', mention: 'TVA non applicable, art. 261-7-1° b du CGI' }, c.organizer || {}),
      invoicePrefix: c.invoicePrefix || ((d.tournament && d.tournament.code) || 'F') + '-',
      replacing: (c.tariffs || []).length > 0
    };
  }

  function wizardRanks(t, wz) {
    return wz.reduction.on && wz.reduction.amount > 0 ? [t.price, Math.max(0, t.price - wz.reduction.amount)] : [t.price];
  }

  function renderWizard() {
    var wz = state.wizard, d = state.desk;
    var byId = {}; (d.classes || []).forEach(function (c) { byId[c.id] = c; });
    var steps = ['Tarifs', 'Accueil', 'Factures'].map(function (s, i) {
      return '<span class="grf-step' + (wz.step === i + 1 ? ' on' : wz.step > i + 1 ? ' done' : '') + '">' + (i + 1) + '. ' + s + '</span>';
    }).join('');
    var body = '';
    if (wz.step === 1) {
      var covered = {};
      wz.tariffs.forEach(function (t) { tariffClasses(t).forEach(function (id) { covered[id] = true; }); });
      var missing = (d.classes || []).filter(function (c) { return !covered[c.id]; });
      body = (wz.replacing ? '<p class="grf-flag bad" style="display:inline-block">Remplace les tarifs actuels</p>' : '')
        + '<div class="grf-tbl"><table class="grf-wz-tariffs"><thead><tr><th>Tarif</th><th title="Âge de début de la classe (Ianseo › Divisions et classes)">Classes débutant de … à … ans</th><th>1er départ (€)</th>' + (wz.reduction.on ? '<th>Départs suivants</th>' : '') + '<th>Classes</th><th></th></tr></thead><tbody>'
        + wz.tariffs.map(function (t, i) {
          var r = wizardRanks(t, wz);
          return '<tr><td><input class="grf-input" data-wz-label="' + i + '" aria-label="Nom du tarif" value="' + esc(t.label) + '"></td>'
            + '<td><span class="grf-ages"><input class="grf-input num" data-wz-agemin="' + i + '" inputmode="numeric" aria-label="Âge de début minimal" placeholder="0" value="' + (t.ageMin == null ? '' : t.ageMin) + '"> à '
            + '<input class="grf-input num" data-wz-agemax="' + i + '" inputmode="numeric" aria-label="Âge de début maximal" placeholder="' + AGE_MAX + '" value="' + (t.ageMax == null ? '' : t.ageMax) + '"></span></td>'
            + '<td><input class="grf-input num" data-wz-price="' + i + '" inputmode="decimal" aria-label="Prix du 1er départ" style="width:80px;text-align:right" value="' + (t.price / 100).toFixed(2).replace('.', ',') + '"></td>'
            + (wz.reduction.on ? '<td class="num grf-muted">' + eur(r[1]) + '</td>' : '')
            + '<td id="grf-wz-chips-' + i + '">' + classChips(tariffClasses(t)) + '</td>'
            + '<td class="r"><button type="button" class="grf-btn icon" data-wz-del="' + i + '" title="Retirer ce tarif">✕</button></td></tr>';
        }).join('') + '</tbody></table></div>'
        + (missing.length ? '<p class="grf-muted">Classes sans tarif : ' + missing.map(function (c) { return '<span class="grf-tag" title="' + esc(c.label) + '">' + esc(c.id) + '</span>'; }).join(' ') + '</p>' : '')
        + '<div class="grf-wz-row"><button type="button" class="grf-btn ghost" data-wz-add="1">+ Tarif</button>'
        + '<label class="grf-wz-check"><input type="checkbox" id="grf-wz-red"' + (wz.reduction.on ? ' checked' : '') + '> Réduction pour chaque départ supplémentaire</label>'
        + (wz.reduction.on ? '<label class="grf-wz-check">de <input class="grf-input num" id="grf-wz-redamt" inputmode="decimal" style="width:70px;text-align:right" value="' + (wz.reduction.amount / 100).toFixed(2).replace('.', ',') + '"> €</label>' : '')
        + help('wizard') + '</div>';
    } else if (wz.step === 2) {
      body = '<div class="grf-form" style="max-width:560px">' + wz.documents.map(function (doc, i) {
        return '<div class="grf-docrow"><input class="grf-input" data-wz-docl="' + i + '" aria-label="Pièce" value="' + esc(docLabel(doc)) + '">'
          + '<label><input type="checkbox" data-wz-docr="' + i + '"' + (doc.required ? ' checked' : '') + '> obligatoire</label>'
          + '<button type="button" class="grf-btn icon" data-wz-docdel="' + i + '" title="Retirer">✕</button></div>';
      }).join('') + '<div class="grf-docrow"><button type="button" class="grf-btn ghost" data-wz-docadd="1">+ Pièce</button></div>'
        + '<label class="grf-docrow"><input type="checkbox" id="grf-wz-reqdocs"' + (wz.requireDocuments ? ' checked' : '') + '> Pas de « présent » sans les pièces obligatoires</label>'
        + '<label class="grf-docrow"><input type="checkbox" id="grf-wz-checkinpay"' + (wz.checkInOnPayment ? ' checked' : '') + '> Encaisser = présent ' + help('checkin') + '</label></div>';
    } else {
      var o = wz.organizer;
      body = '<div class="grf-form" style="max-width:640px">'
        + '<span>Organisateur</span><input class="grf-input" data-wz-org="name" value="' + esc(o.name || '') + '">'
        + '<span>Adresse</span><textarea class="grf-input" rows="2" data-wz-org="address">' + esc(o.address || '') + '</textarea>'
        + '<span>SIRET / RNA</span><input class="grf-input" data-wz-org="legalId" value="' + esc(o.legalId || '') + '">'
        + '<span>Mention légale</span><input class="grf-input" data-wz-org="mention" value="' + esc(o.mention || '') + '">'
        + '<span>Préfixe des numéros</span><input class="grf-input" id="grf-wz-prefix" value="' + esc(wz.invoicePrefix) + '"></div>';
    }
    return '<div class="grf-top"><h2>Greffe</h2><span class="grf-steps">' + steps + '</span></div>'
      + '<div class="grf-card grf-wizard">' + body + '<div class="grf-wz-nav">'
      + '<button type="button" class="grf-btn icon" data-wz="skip" style="font-size:13px">' + (wz.replacing ? 'Annuler' : 'Plus tard') + '</button><span class="grf-grow"></span>'
      + (wz.step > 1 ? '<button type="button" class="grf-btn ghost" data-wz="prev">Précédent</button>' : '')
      + (wz.step < 3 ? '<button type="button" class="grf-btn" data-wz="next">Suivant</button>' : '<button type="button" class="grf-btn ok" data-wz="finish">Terminer</button>')
      + '</div></div>';
  }

  function finishWizard(skip) {
    var wz = state.wizard, c = state.desk.config || {};
    var cfg = skip
      ? { tariffs: c.tariffs || [], documents: c.documents || [], requireDocuments: !!c.requireDocuments, checkInOnPayment: !!c.checkInOnPayment, organizer: c.organizer || {}, invoicePrefix: c.invoicePrefix || '', setupDone: true }
      : {
        tariffs: wz.tariffs.filter(function (t) { return t.label.trim(); }).map(function (t) {
          var out = { label: t.label.trim(), divisions: [], classes: tariffClasses(t), ageClasses: [], ranks: wizardRanks(t, wz) };
          if (hasBounds(t)) { out.ageMin = t.ageMin; out.ageMax = t.ageMax; }
          return out;
        }),
        documents: wz.documents, requireDocuments: wz.requireDocuments, checkInOnPayment: wz.checkInOnPayment, organizer: wz.organizer, invoicePrefix: wz.invoicePrefix, setupDone: true
      };
    act('config', { cfg: b64(cfg) }, skip ? null : 'Greffe prête : ' + plural(cfg.tariffs.length, 'tarif', 'tarifs') + '.').then(function (res) {
      if (res) { state.wizard = null; state.draft = null; state.dirty = false; state.tab = skip && wz.replacing ? 'settings' : 'desk'; render(); }
    });
  }

  // ── Report ───────────────────────────────────────────────────────────────
  function renderReport() {
    var r = state.desk.report;
    var tiles = [['Attendu', r.dueCents, ''], ['Encaissé', r.collectedCents, 'ok'], ['Reste dû', r.outstandingCents, 'warn'], ['Avoirs', r.creditCents, ''], ['Exonérations', r.exemptCents, '']]
      .map(function (x) { return '<div class="grf-card grf-tile ' + x[2] + '"><span class="grf-label">' + x[0] + '</span><div class="v num">' + eur(x[1]) + '</div></div>'; }).join('');
    var tot = r.byMethod.reduce(function (s, m) { return s + m.amountCents; }, 0) || 1;
    var sources = Object.keys(r.bySource || {});
    var methods = '<table><thead><tr><th>Moyen</th><th class="r">Nb</th><th class="r">Montant</th><th></th></tr></thead><tbody>'
      + (r.byMethod.map(function (m) { return '<tr><td>' + esc(m.method) + '</td><td class="r num">' + m.count + '</td><td class="r num">' + eur(m.amountCents) + '</td><td style="width:30%"><div class="grf-bar"><span style="width:' + Math.round(m.amountCents * 100 / tot) + '%"></span></div></td></tr>'; }).join('') || '<tr><td colspan="4" class="grf-muted">Aucun paiement.</td></tr>')
      + '</tbody><tfoot><tr><td title="' + esc(sources.map(function (k) { return k + ' ' + eur(r.bySource[k]); }).join(' · ')) + '">Total</td><td></td><td class="r num">' + eur(r.collectedCents) + '</td><td></td></tr></tfoot></table>';
    var tariffs = '<table><thead><tr><th>Tarif</th><th>Rang</th><th class="r">Départs</th><th class="r">Dû</th><th class="r">Encaissé</th></tr></thead><tbody>'
      + r.byTariff.map(function (t) { return '<tr><td>' + esc(t.tariff) + '</td><td>' + ordinal(t.rank) + '</td><td class="r num">' + t.departures + '</td><td class="r num">' + eur(t.dueCents) + '</td><td class="r num">' + eur(t.paidCents) + '</td></tr>'; }).join('') + '</tbody></table>';
    var clubs = '<table><thead><tr><th>Club</th><th class="r">Archers</th><th class="r">Départs</th><th class="r">Dû</th><th class="r">Encaissé</th><th class="r">Reste</th><th></th></tr></thead><tbody>'
      + r.byClub.map(function (c) {
        var left = Math.max(0, c.balanceCents);
        var st = c.dueCents === 0 ? '' : left <= 0 ? '<span class="grf-pill paid">Soldé</span>' : c.paidCents ? '<span class="grf-pill partial">Partiel</span>' : '<span class="grf-pill due">À payer</span>';
        return '<tr><td>' + esc(c.name) + ' <span class="grf-tag">' + esc(c.code) + '</span></td><td class="r num">' + c.people + '</td><td class="r num">' + c.departures + '</td><td class="r num">' + eur(c.dueCents) + '</td><td class="r num">' + eur(c.paidCents) + '</td><td class="r num">' + eur(left) + '</td><td>' + st + '</td></tr>';
      }).join('') + '</tbody><tfoot><tr><td>Total</td><td class="r num">' + r.people + '</td><td class="r num">' + r.departures + '</td><td class="r num">' + eur(r.dueCents) + '</td><td class="r num">' + eur(r.collectedCents) + '</td><td class="r num">' + eur(r.outstandingCents) + '</td><td></td></tr></tfoot></table>';
    var log = '<table><thead><tr><th>Date (UTC)</th><th>Payeur</th><th>Moyen</th><th>Origine</th><th>Par</th><th class="r">Montant</th><th></th></tr></thead><tbody>'
      + (state.desk.payments.map(function (p) {
        return '<tr class="' + (p.cancelledAt ? 'cancelled' : '') + '"><td class="num">' + esc(String(p.at || '').slice(0, 16).replace('T', ' ')) + '</td><td>' + esc(p.payer && p.payer.label || '') + '</td><td>' + esc(p.methodText) + (p.reference ? ' · ' + esc(p.reference) : '') + '</td><td>' + esc(p.sourceText) + '</td><td>' + esc(p.by || '') + '</td><td class="r num">' + eur(p.amountCents) + '</td>'
          + '<td class="r">' + (!p.cancelledAt && G.canWrite ? '<button type="button" class="grf-btn danger" data-cancel="' + esc(p.id) + '">Annuler</button>' : '') + '</td></tr>';
      }).join('') || '<tr><td colspan="7" class="grf-muted">Aucun paiement.</td></tr>') + '</tbody></table>';
    var inv = state.desk.invoices.length ? '<div class="grf-card wide"><span class="grf-label">Factures</span><div class="grf-tbl"><table><tbody>'
      + state.desk.invoices.map(function (i) { return '<tr><td>' + esc(i.number) + '</td><td>' + esc(i.payer && i.payer.name || '') + '</td><td class="num">' + esc(String(i.issuedAt || '').slice(0, 10)) + '</td><td class="r num">' + eur(i.totalCents) + '</td><td class="r"><a class="grf-btn ghost" target="_blank" href="' + G['export'] + '?type=invoice&n=' + i.seq + '">PDF</a></td></tr>'; }).join('')
      + '</tbody></table></div></div>' : '';
    return '<div class="grf-sec"><h3>Bilan</h3>' + help('report') + '<small class="grf-muted">' + plural(r.departures, 'départ', 'départs') + (r.cancelled ? ' · ' + plural(r.cancelled, 'paiement annulé', 'paiements annulés') : '') + '</small>'
      + '<span style="margin-left:auto;display:flex;gap:6px"><a class="grf-btn ghost" href="' + G['export'] + '?type=report-csv">CSV</a><a class="grf-btn ghost" target="_blank" href="' + G['export'] + '?type=report-pdf">PDF</a></span></div>'
      + '<div class="grf-tiles">' + tiles + '</div><div class="grf-report">'
      + '<div class="grf-card"><span class="grf-label">Par moyen de paiement</span><div class="grf-tbl">' + methods + '</div></div>'
      + '<div class="grf-card"><span class="grf-label">Par tarif et rang</span><div class="grf-tbl">' + tariffs + '</div></div>'
      + '<div class="grf-card wide"><span class="grf-label">Par club</span><div class="grf-tbl">' + clubs + '</div></div>'
      + '<div class="grf-card wide"><span class="grf-label">Journal</span><div class="grf-tbl">' + log + '</div></div>' + inv + '</div>';
  }

  // ── Modal (invoice, note, confirmations) ─────────────────────────────────
  function modal(html, okLabel, onOk) {
    var m = document.createElement('div');
    m.className = 'grf-modal';
    m.innerHTML = '<div class="grf grf-modal-in"><div class="grf-card" role="dialog" aria-modal="true">' + html
      + '<div class="acts"><button type="button" class="grf-btn ghost" data-m="no">Annuler</button><button type="button" class="grf-btn" data-m="ok">' + esc(okLabel) + '</button></div></div></div>';
    function close() { m.remove(); document.removeEventListener('keydown', onKey); }
    function onKey(e) { if (e.key === 'Escape') close(); }
    m.addEventListener('click', function (e) {
      var b = e.target.closest('[data-m]');
      if (e.target === m || (b && b.dataset.m === 'no')) { close(); return; }
      if (b && b.dataset.m === 'ok') { onOk(m); close(); }
    });
    document.addEventListener('keydown', onKey);
    document.body.appendChild(m);
    var first = m.querySelector('input,textarea') || m.querySelector('[data-m="ok"]'); if (first) first.focus();
  }

  function openInvoice(kind, key) {
    var d = state.desk;
    var name = kind === 'club' ? ((d.clubs.find(function (c) { return c.code === key; }) || {}).name || '') : ((peopleByKey()[key] || {}).name || '');
    modal('<h3>Facture ' + (kind === 'club' ? 'du club' : 'de l’archer') + ' <span class="grf-help" tabindex="0" data-tip="Numéro suivant de la compétition, tous les départs payants. Une facture émise ne se modifie plus.">?</span></h3>'
      + '<label>Facturé à<input class="grf-input" id="grf-inv-name" value="' + esc(name) + '"></label>'
      + '<label>Adresse (facultatif)<textarea class="grf-input" id="grf-inv-addr" rows="2"></textarea></label>', 'Émettre', function (m) {
      act('invoice', { kind: kind, key: key, payerName: m.querySelector('#grf-inv-name').value, payerAddress: m.querySelector('#grf-inv-addr').value }, function (res) {
        window.open(G['export'] + '?type=invoice&n=' + res.invoice.seq, '_blank');
        return 'Facture ' + res.invoice.number + ' émise.';
      });
    });
  }

  function openNote(key) {
    var p = peopleByKey()[key] || {};
    modal('<h3>Note · ' + esc(p.name || '') + '</h3><label>Visible à la greffe (Compet+, Quiver+)<textarea class="grf-input" id="grf-note" rows="3">' + esc(p.note || '') + '</textarea></label>', 'Enregistrer', function (m) {
      act('note', { key: key, note: m.querySelector('#grf-note').value }, 'Note enregistrée.');
    });
  }

  // ── Events ───────────────────────────────────────────────────────────────
  function toggleEntries(ids, on) { ids.forEach(function (id) { if (on) state.selected.add(id); else state.selected.delete(id); }); state.amount = ''; }
  function closeMenus() { root.querySelectorAll('.grf-more[open]').forEach(function (el) { el.open = false; }); }

  root.addEventListener('click', function (e) {
    if (!e.target.closest('.grf-more')) closeMenus();
    var b = e.target.closest('button');
    if (!b || b.disabled) return;
    var ds = b.dataset;
    var wz = state.wizard;
    if (ds.wz === 'open') { if (state.dirty) { toast('Réglages non enregistrés : enregistrez ou annulez d’abord.', true); return; } state.wizard = initWizard(); render(); return; }
    if (wz) {
      if (ds.wz === 'next') { wz.step++; render(); return; }
      if (ds.wz === 'prev') { wz.step--; render(); return; }
      if (ds.wz === 'skip') { if (wz.replacing) { state.wizard = null; render(); } else finishWizard(true); return; }
      if (ds.wz === 'finish') { finishWizard(false); return; }
      if (ds.wzDel != null) { wz.tariffs.splice(+ds.wzDel, 1); render(); return; }
      if (ds.wzAdd) { wz.tariffs.push({ label: 'Nouveau tarif', ageMin: null, ageMax: null, classes: [], price: 800 }); render(); return; }
      if (ds.wzDocdel != null) { wz.documents.splice(+ds.wzDocdel, 1); render(); return; }
      if (ds.wzDocadd) { wz.documents.push({ id: '', label: 'Nouvelle pièce', required: false }); render(); return; }
      return;
    }
    if (ds.tab) {
      if (state.dirty && ds.tab !== 'settings') { toast('Réglages non enregistrés : enregistrez ou annulez d’abord.', true); return; }
      state.tab = ds.tab; try { sessionStorage.setItem('grf.tab', ds.tab); } catch (x) { /* ignore */ } render(); return;
    }
    if (ds.club) { state.club = ds.club; state.amount = ''; render(); return; } // ticks in other clubs stay
    if (ds.mode) { state.listMode = ds.mode; try { sessionStorage.setItem('grf.mode', ds.mode); } catch (x) { /* ignore */ } render(); return; }
    if (ds.pin) {
      var pp = peopleByKey()[ds.pin];
      if (state.pinned.has(ds.pin)) { state.pinned.delete(ds.pin); pp.departures.forEach(function (x) { state.selected.delete(x.entryId); }); }
      else { state.pinned.add(ds.pin); pp.departures.forEach(function (x) { if (owedOf(x) > 0 && inScope(x)) state.selected.add(x.entryId); }); }
      state.amount = ''; render(); return;
    }
    if (ds.unpin) { closeMenus(); state.pinned.delete(ds.unpin); peopleByKey()[ds.unpin].departures.forEach(function (x) { state.selected.delete(x.entryId); }); state.amount = ''; render(); return; }
    if (ds.unpinAll) { state.pinned.clear(); state.selected.clear(); state.amount = ''; render(); return; }
    if (ds.method) { state.method = ds.method; render(); return; }
    if (ds.select) {
      if (ds.select === 'none') state.selected.clear();
      else {
        var shown = state.listMode === 'az' ? state.desk.people.filter(function (p) { return state.pinned.has(p.key); }) : clubPeople(currentClub()).filter(visible);
        shown.forEach(function (p) { p.departures.forEach(function (x) { if (owedOf(x) > 0 && inScope(x)) state.selected.add(x.entryId); }); });
      }
      state.amount = ''; render(); return;
    }
    if (b.id === 'grf-pay') { pay(); return; }
    if (ds.cancel) {
      var pay0 = state.desk.payments.find(function (p) { return p.id === ds.cancel; }) || {};
      modal('<h3>Annuler ce paiement ?</h3><p style="margin:0">' + esc(pay0.payer && pay0.payer.label || '') + ' · ' + eur(pay0.amountCents) + ' · ' + esc(pay0.methodText || '') + '</p>', 'Annuler le paiement',
        function () { act('cancel', { id: ds.cancel }, 'Paiement annulé.'); });
      return;
    }
    if (ds.checkin) { act('checkin', { key: ds.checkin, on: b.getAttribute('aria-pressed') === 'true' ? '0' : '1' }); return; }
    if (ds.doc) { act('document', { key: ds.key, doc: ds.doc, on: b.getAttribute('aria-pressed') === 'true' ? '0' : '1' }); return; }
    if (ds.exempt) { act('exempt', { key: ds.exempt, on: ds.on }, ds.on === '1' ? 'Archer exonéré.' : 'Exonération retirée.'); return; }
    if (ds.invoice) { closeMenus(); openInvoice(ds.invoice, ds.key); return; }
    if (ds.note) { closeMenus(); openNote(ds.note); return; }
    // settings
    var dr = state.draft;
    if (ds.tfAdd) {
      // At the top, focused: a new row at the bottom of a long list looks like nothing happened.
      draft().tariffs.unshift({ id: '', label: 'Nouveau tarif', divisions: [], classes: [], ageClasses: [], ranks: [1000], _new: true });
      state.dirty = true; state.focusNew = true; render(); return;
    }
    if (ds.tfDel != null && dr) { dr.tariffs.splice(+ds.tfDel, 1); state.dirty = true; render(); return; }
    if (ds.rankAdd != null && dr) { var tr = dr.tariffs[+ds.rankAdd]; tr.ranks.push(tr.ranks[tr.ranks.length - 1] || 0); state.dirty = true; render(); return; }
    if (ds.rankDel != null && dr) { dr.tariffs[+ds.rankDel].ranks.pop(); state.dirty = true; render(); return; }
    if (ds.docAdd) { draft().documents.push({ id: '', label: 'Nouvelle pièce', required: false }); state.dirty = true; render(); return; }
    if (ds.docDel != null && dr) { dr.documents.splice(+ds.docDel, 1); state.dirty = true; render(); return; }
    if (ds.settings === 'reset') { state.draft = null; state.dirty = false; render(); return; }
    if (ds.settings === 'save') saveSettings();
  });

  root.addEventListener('change', function (e) {
    var el = e.target, ds = el.dataset, wz = state.wizard;
    if (el.id === 'grf-hide') { state.hideSettled = el.checked; try { sessionStorage.setItem('grf.hide', el.checked ? '1' : '0'); } catch (x) { /* ignore */ } render(); return; }
    if (el.id === 'grf-session') { state.session = +el.value || 0; try { sessionStorage.setItem('grf.session', String(state.session)); } catch (x) { /* ignore */ } render(); return; }
    if (wz) {
      if (el.id === 'grf-wz-red') { wz.reduction.on = el.checked; render(); }
      else if (ds.wzDocr != null) wz.documents[+ds.wzDocr].required = el.checked;
      else if (el.id === 'grf-wz-reqdocs') wz.requireDocuments = el.checked;
      else if (el.id === 'grf-wz-checkinpay') wz.checkInOnPayment = el.checked;
      return;
    }
    if (ds.dep) { toggleEntries([+ds.dep], el.checked); render(); return; }
    if (ds.person) {
      var p = peopleByKey()[ds.person];
      toggleEntries(p.departures.filter(function (x) { return owedOf(x) > 0 && inScope(x); }).map(function (x) { return x.entryId; }), el.checked); render(); return;
    }
    var dr = state.draft;
    if (!dr) return;
    if (ds.tf) {
      var parts = ds.tf.split(':'), t = dr.tariffs[+parts[0]];
      if (parts[1] === 'ageMin' || parts[1] === 'ageMax') {
        var had = hasBounds(t);
        t[parts[1]] = parseAge(el.value);
        // Bounds on / off switch the classes cell between computed chips and a typed list.
        if (had !== hasBounds(t)) { state.dirty = true; render(); return; }
        var cell = document.getElementById('grf-tf-classes-' + parts[0]);
        if (cell && hasBounds(t)) cell.innerHTML = classChips(tariffClasses(t));
      } else t[parts[1]] = parts[1] === 'label' ? el.value : el.value.split(',').map(function (s) { return s.trim().toUpperCase(); }).filter(Boolean);
    } else if (ds.rank) {
      var rp = ds.rank.split(':'); var v = Math.round(parseFloat(el.value.replace(',', '.')) * 100);
      if (!isFinite(v) || v < 0) { toast('Prix invalide.', true); render(); return; }
      dr.tariffs[+rp[0]].ranks[+rp[1]] = v;
    } else if (ds.docl != null) dr.documents[+ds.docl].label = el.value;
    else if (ds.docr != null) dr.documents[+ds.docr].required = el.checked;
    else if (ds.org) dr.organizer[ds.org] = el.value;
    else if (el.id === 'grf-reqdocs') dr.requireDocuments = el.checked;
    else if (el.id === 'grf-checkinpay') dr.checkInOnPayment = el.checked;
    else if (el.id === 'grf-prefix') dr.invoicePrefix = el.value;
    else return;
    var wasDirty = state.dirty;
    state.dirty = true;
    // A text field changes on blur: re-rendering then would swallow a click on "Enregistrer".
    // Only the first change has to show the save bar.
    if (el.type === 'checkbox' || !wasDirty) showSavebar();
  });

  function showSavebar() {
    if (root.querySelector('.grf-savebar')) return;
    var host = document.getElementById('grf-view');
    if (!host) return;
    var bar = document.createElement('div');
    bar.className = 'grf-savebar';
    bar.innerHTML = '<span>Modifications non enregistrées</span><button type="button" class="grf-btn ghost" data-settings="reset">Annuler</button><button type="button" class="grf-btn" data-settings="save">Enregistrer</button>';
    host.appendChild(bar);
  }

  root.addEventListener('input', function (e) {
    var el = e.target, wz = state.wizard;
    if (wz) {
      var dsw = el.dataset;
      var cents = Math.round(parseFloat(String(el.value).replace(',', '.')) * 100);
      var okCents = isFinite(cents) && cents >= 0;
      // Stored while typing, never re-rendered here: a re-render on blur would swallow a click on "Suivant".
      if (dsw.wzPrice != null) { if (okCents) wz.tariffs[+dsw.wzPrice].price = cents; }
      else if (el.id === 'grf-wz-redamt') { if (okCents) wz.reduction.amount = cents; }
      else if (dsw.wzLabel != null) wz.tariffs[+dsw.wzLabel].label = el.value;
      else if (dsw.wzAgemin != null || dsw.wzAgemax != null) {
        var ti = +(dsw.wzAgemin != null ? dsw.wzAgemin : dsw.wzAgemax), tw = wz.tariffs[ti];
        tw[dsw.wzAgemin != null ? 'ageMin' : 'ageMax'] = parseAge(el.value);
        if (tw.ageMin == null && tw.ageMax == null) { tw.ageMin = null; tw.ageMax = null; }
        var cell = document.getElementById('grf-wz-chips-' + ti);
        if (cell) cell.innerHTML = classChips(tariffClasses(tw)); // updated in place, no re-render while typing
      }
      else if (dsw.wzDocl != null) wz.documents[+dsw.wzDocl].label = el.value;
      else if (dsw.wzOrg) wz.organizer[dsw.wzOrg] = el.value;
      else if (el.id === 'grf-wz-prefix') wz.invoicePrefix = el.value;
      return;
    }
    if (el.id === 'grf-q') {
      state.q = el.value; var pos = el.selectionStart; render();
      var again = document.getElementById('grf-q'); if (again) { again.focus(); again.setSelectionRange(pos, pos); }
    } else if (el.id === 'grf-ref') state.reference = el.value;
    else if (el.id === 'grf-mlabel') state.methodLabel = el.value;
    else if (el.id === 'grf-amount') state.amount = el.value;
    else if (state.draft && !state.dirty && (el.dataset.tf || el.dataset.rank || el.dataset.docl != null || el.dataset.org || el.id === 'grf-prefix')) { state.dirty = true; showSavebar(); }
  });

  function pay() {
    var s = selectionInfo();
    if (!s.count) return;
    var byKey = peopleByKey();
    var person = s.owners.length === 1 ? s.owners[0] : null;
    var clubCode = !person && s.clubs.length === 1 ? s.clubs[0] : null;
    // One archer -> person; several archers of one club -> club; across clubs -> group (like Quiver+).
    var params = { kind: person ? 'person' : clubCode ? 'club' : 'group', key: person || clubCode || '', keys: person || clubCode ? '' : s.owners.join(','),
      entryIds: Array.from(state.selected).join(','), method: state.method, methodLabel: state.methodLabel, reference: state.reference };
    var typed = state.amount.trim();
    if (typed !== '') {
      var cents = Math.round(parseFloat(typed.replace(',', '.')) * 100);
      if (!isFinite(cents) || cents <= 0) { toast('Montant invalide.', true); return; }
      if (cents !== s.total) params.amount = typed;
    }
    var who = person ? byKey[person].name : clubCode ? (byKey[s.owners[0]].club.name || clubCode) : plural(s.owners.length, 'archer', 'archers') + ' de ' + s.clubs.length + ' clubs';
    var label = state.method === 'other' ? (state.methodLabel || 'autre') : METHODS.find(function (m) { return m[0] === state.method; })[1].toLowerCase();
    act('pay', params, function (res) {
      state.selected.clear(); state.pinned.clear(); state.amount = ''; state.reference = '';
      return eur(res.payment.amountCents) + ' encaissés (' + label + ') · ' + who;
    });
  }

  function saveSettings() {
    var dr = state.draft; if (!dr) return;
    // Read what is typed right now, even if the field still has the focus.
    var active = document.activeElement;
    if (active && root.contains(active) && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA')) active.dispatchEvent(new Event('change', { bubbles: true }));
    var clean = JSON.parse(JSON.stringify(dr));
    clean.tariffs.forEach(function (t) { delete t._new; });
    act('config', { cfg: b64(clean) }, 'Réglages enregistrés.').then(function (res) { if (res) { state.draft = null; state.dirty = false; render(); } });
  }

  window.addEventListener('beforeunload', function (e) { if (state.dirty) { e.preventDefault(); e.returnValue = ''; } });

  function load() {
    call('desk').then(function (res) {
      if (!res.ok) { fail(res.message || 'Erreur.', true); return; }
      state.desk = res.desk;
      var cfg = state.desk.config || {};
      if (G.canWrite && !(cfg.tariffs || []).length && !cfg.setupDone) state.wizard = initWizard();
      render();
    });
  }
  if (!G.hasTournament) render(); else load();
})();
