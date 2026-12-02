/* Result'Anseo — screen. Same organisation as the old French results software (left menu by stage of the
   competition, large tiles, dense tables, F4 / F5 / F6 / F10 and double-click), over Ianseo: every
   read and write goes through api.php, which uses Ianseo's own tables and functions. */
(function () {
  'use strict';
  const R = window.RA || {};
  const root = document.getElementById('ra-app');
  if (!root) return;
  root.innerHTML = '<p class="ra-muted">Chargement des données…</p>';

  function fail(message, retry) {
    root.innerHTML = '<div class="ra-card" role="alert"><b>Result’Anseo n’a pas pu s’afficher.</b><p style="margin:6px 0">' + esc(message) + '</p>'
      + (retry ? '<button type="button" class="ra-btn" id="ra-retry">Réessayer</button>' : '') + '</div>';
    const r = document.getElementById('ra-retry');
    if (r) r.onclick = () => { root.innerHTML = '<p class="ra-muted">Chargement des données…</p>'; load(); };
  }
  window.addEventListener('error', (e) => {
    if (!e.filename || e.filename.indexOf('resultanseo.js') < 0) return;
    fail('Erreur du script : ' + e.message + ' (ligne ' + e.lineno + ').', true);
  });

  // ── Helpers ──────────────────────────────────────────────────────────────
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
  const b64 = (obj) => btoa(unescape(encodeURIComponent(JSON.stringify(obj)))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const ianseo = (path) => (R.root || '/') + path;
  const fmtDate = (d) => (d && d !== '0000-00-00' ? d.split('-').reverse().join('/') : '');
  const money = (c) => (c / 100).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
  const SEX = ['H', 'F'];

  async function call(action, params, opts) {
    const qs = new URLSearchParams(Object.assign({ action }, params || {}));
    if (!opts || !opts.read) qs.set('token', R.token || '');
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), 30000);
    let res;
    try {
      res = await fetch((R.api || './api.php') + '?' + qs.toString(), { credentials: 'same-origin', signal: ctrl.signal, headers: { Accept: 'application/json' } });
    } catch (e) {
      throw new Error(e.name === 'AbortError' ? 'Le serveur ne répond pas (30 s).' : 'Réseau indisponible : ' + e.message);
    } finally { clearTimeout(timer); }
    let data = null;
    try { data = await res.json(); } catch (e) { throw new Error('Réponse illisible du serveur (HTTP ' + res.status + ').'); }
    if (!data.ok) { const err = new Error(data.message || ('Erreur HTTP ' + res.status)); err.data = data; throw err; }
    if (data.state) S.data = data.state;
    return data;
  }

  // ── State ────────────────────────────────────────────────────────────────
  const S = {
    data: null, view: 'home', open: { pre: true, comp: true, post: false, tools: false },
    q: '', session: 0, sel: null, modal: null, toast: null, busy: false,
    place: { session: 0, pick: null }, score: { session: 1, target: 0 }, rank: null, rankOpt: null, ties: null, tours: null,
  };
  try {
    S.view = sessionStorage.getItem('ra.view') || 'home';
    const o = JSON.parse(sessionStorage.getItem('ra.open') || 'null');
    if (o) S.open = o;
  } catch (e) { /* private mode */ }
  // A screen asked by the address (Ianseo's Result'Anseo menu: index.php?v=entries) wins.
  const VIEWS = ['home', 'concours', 'jury', 'entries', 'generate', 'place', 'score', 'ties', 'ranking', 'lists'];
  const asked = new URLSearchParams(location.search).get('v');
  if (VIEWS.indexOf(asked) >= 0) S.view = asked;
  const save = () => {
    try { sessionStorage.setItem('ra.view', S.view); sessionStorage.setItem('ra.open', JSON.stringify(S.open)); } catch (e) { /* ignore */ }
    try { const u = new URL(location.href); u.searchParams.set('v', S.view); history.replaceState(null, '', u.pathname + u.search); } catch (e) { /* ignore */ }
  };
  /** Opens a competition with Ianseo's own TourOn.php (its checks), then comes back here. */
  const openTour = (id) => ianseo('Common/TourOn.php?ToId=' + id + '&BackTo=' + encodeURIComponent(location.pathname + '?v=' + (R.hasTournament ? 'concours' : 'home')));

  const can = (area) => !!(S.data && S.data.levels && S.data.levels[area] >= 2 && !(S.data.blocked && S.data.blocked[area === 'targets' ? 'entries' : area]));
  const sessions = () => (S.data ? S.data.sessions : []);
  const sesLabel = (n) => { const s = sessions().find((x) => x.order === n); return n ? (s && s.name ? n + ' · ' + s.name : 'Départ ' + n) : '—'; };
  const entry = (id) => S.data.entries.find((e) => e.id === id);
  const tgt = (e) => (e.target ? String(e.target).padStart(2, '0') + e.letter : '');
  const catLabel = (div, cls) => { const c = S.data.classes.find((x) => x.id === cls); return div + ' ' + (c ? c.label : cls); };
  const faceName = (e) => { const list = S.data.faces[e.division + '|' + e.cls] || []; const f = list.find((x) => x.id === e.face); return f ? f.name : ''; };

  function toast(msg, kind) {
    S.toast = { msg, kind: kind || 'ok' };
    drawToast();
    clearTimeout(toast.t);
    toast.t = setTimeout(() => { S.toast = null; drawToast(); }, kind === 'bad' ? 8000 : 3500);
  }
  function drawToast() {
    let el = document.getElementById('ra-toast');
    if (!el) { el = document.createElement('div'); el.id = 'ra-toast'; root.appendChild(el); }
    el.className = 'ra-toast' + (S.toast ? ' on ' + S.toast.kind : '');
    el.textContent = S.toast ? S.toast.msg : '';
    el.setAttribute('role', 'status');
  }
  async function act(fn, okMsg) {
    if (S.busy) return null;
    S.busy = true;
    try {
      const r = await fn();
      if (okMsg) toast(typeof okMsg === 'function' ? okMsg(r) : okMsg);
      return r;
    } catch (e) {
      toast(e.message, 'bad');
      return null;
    } finally { S.busy = false; draw(); }
  }

  // ── Menu ─────────────────────────────────────────────────────────────────
  const MENU = [
    ['pre', 'Pré-compétition', '#2563eb', [
      ['home', 'Accueil'], ['concours', 'Concours'], ['jury', 'Jury – Arbitres – Entraîneurs'], ['entries', 'Engagements'],
      ['generate', 'Gén. cibles'], ['place', 'Affect. cibles'], ['tariff', 'Tarif', 'greffe'], ['lists', 'Listes'], ['sheets', 'Fiches de marque', 'link'],
    ]],
    ['comp', 'Compétition', '#0f766e', [['score', 'Saisie résultat'], ['ties', 'Tireurs à égalité'], ['ranking', 'Édition classement'], ['finals', 'Phases finales', 'link']]],
    ['post', 'Post-compétition', '#7c3aed', [['ffta', 'Fichier FFTA', 'link'], ['backup', 'Sauvegarde', 'link']]],
    ['tools', 'Outils', '#6b7280', [['lookup', 'MAJ base licences', 'link'], ['clubs', 'Clubs', 'link'], ['divcls', 'Disciplines / catégories', 'link'], ['distances', 'Distances et blasons', 'link'], ['restore', 'Restauration', 'link'], ['delete', 'Suppression compétition', 'link']]],
  ];
  const LINKS = {
    sheets: 'Qualification/PrintScore.php', finals: 'Final/Individual/AbsIndividual.php', ffta: 'Modules/Sets/FR/exports/index.php',
    backup: 'Tournament/TournamentExport.php', lookup: 'Partecipants/LookupTableLoad.php', clubs: 'Tournament/Countries.php',
    divcls: 'Tournament/ManDivClass.php', distances: 'Tournament/ManDistances.php', restore: 'Tournament/TournamentImport.php', delete: 'Tournament/TourDelete.php',
  };
  const TITLES = {};
  MENU.forEach((m) => m[3].forEach((i) => { TITLES[i[0]] = i[1]; }));

  function menuHtml() {
    return `<nav class="ra-side${S.menuOpen ? ' open' : ''}" aria-label="Menu Result’Anseo"><button type="button" class="ra-mtoggle" data-act="menu" aria-expanded="${!!S.menuOpen}">☰ Menu<span>${esc(TITLES[S.view] || '')}</span></button>` + MENU.map(([key, label, color, items]) => {
      const open = !!S.open[key];
      return `<button type="button" class="ra-sec" data-sec="${key}" aria-expanded="${open}"><span class="dot" style="background:${color}"></span>${esc(label)}<span class="chev">${open ? '▾' : '▸'}</span></button>`
        + (open ? '<div class="ra-items">' + items.map(([id, lab, kind]) => {
          if (kind === 'greffe' && !(S.data && S.data.greffe)) return '';
          if (kind === 'link' || kind === 'greffe') {
            const href = kind === 'greffe' ? S.data.greffe.url : ianseo(LINKS[id]);
            return `<a class="ra-it" href="${esc(href)}" ${kind === 'link' ? 'target="_blank" rel="noopener"' : ''}>${esc(lab)}<small>${kind === 'greffe' ? 'Greffe' : '↗'}</small></a>`;
          }
          return `<button type="button" class="ra-it" data-view="${id}" aria-current="${S.view === id}">${esc(lab)}</button>`;
        }).join('') + '</div>' : '');
    }).join('') + '</nav>';
  }

  // ── Drawing ──────────────────────────────────────────────────────────────
  function draw() {
    if (!S.data) return;
    const t = S.data.tournament;
    const focus = document.activeElement && document.activeElement.id;
    root.innerHTML = `<div class="ra-head"><h2>Result’Anseo</h2><span class="ra-muted">${esc(TITLES[S.view] || '')}</span>
      <span class="ra-comp">${esc(t.ToName)}<small>${esc([t.ToWhere, fmtDate(t.ToWhenFrom) + (t.ToWhenTo !== t.ToWhenFrom ? ' – ' + fmtDate(t.ToWhenTo) : '')].filter(Boolean).join(' · '))}</small></span></div>
      <div class="ra-shell">${menuHtml()}<main class="ra-main">${viewHtml()}</main></div>${S.modal ? modalHtml() : ''}`;
    drawToast();
    if (focus) { const el = document.getElementById(focus); if (el) el.focus(); }
    after();
  }
  function viewHtml() {
    switch (S.view) {
      case 'concours': return concoursHtml();
      case 'jury': return juryHtml();
      case 'entries': return entriesHtml();
      case 'generate': return generateHtml();
      case 'place': return placeHtml();
      case 'score': return scoreHtml();
      case 'ties': return tiesHtml();
      case 'ranking': return rankingHtml();
      case 'lists': return listsHtml();
      default: return homeHtml();
    }
  }
  // Hooks run after drawing (focus, autoload).
  function after() {
    if (S.view === 'score') { const el = document.getElementById(S.score.focus || 'ra-sc-target'); if (el && !S.modal) { el.focus(); if (el.select) el.select(); } S.score.focus = null; }
    if (S.view === 'ties' && !S.ties) loadTies();
    if (S.view === 'concours' && !S.tours) call('tournaments', {}, { read: true }).then((r) => { S.tours = r.tournaments; draw(); }).catch(() => {});
    if (S.modal && S.modal.focus) { const el = document.getElementById(S.modal.focus); if (el) { el.focus(); if (el.select) el.select(); } S.modal.focus = null; }
  }

  // ── Accueil ─────────────────────────────────────────────────────────────
  const ICONS = {
    concours: '<path d="M4 20V5h11l-1.5 3L15 11H6"/>', jury: '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 11l2 2 4-4"/>',
    entries: '<circle cx="9" cy="7" r="3"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M18 8v6M15 11h6"/>', generate: '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="4"/><circle cx="12" cy="12" r="1"/>',
    place: '<rect x="3" y="4" width="7" height="7" rx="1"/><rect x="14" y="4" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 17.5h7M17.5 14v7"/>',
    score: '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/>', ties: '<path d="M5 9h14M5 15h14"/>',
    ranking: '<path d="M4 20h4v-7H4zM10 20h4V5h-4zM16 20h4v-10h-4z"/>', lists: '<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
  };
  const icon = (k) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[k] || ''}</svg>`;
  function homeHtml() {
    const E = S.data.entries;
    const placed = E.filter((e) => e.target).length;
    const scored = E.filter((e) => e.score > 0).length;
    const per = sessions().map((s) => {
      const list = E.filter((e) => e.session === s.order);
      const cap = s.targets * s.perTarget;
      return `<tr><td>${esc(sesLabel(s.order))}</td><td class="num">${list.length} / ${cap}</td><td class="num">${list.filter((e) => e.target).length}</td><td class="num">${list.filter((e) => e.score > 0).length}</td></tr>`;
    }).join('');
    const noSes = E.filter((e) => !e.session).length;
    const tiles = [['concours', 'Concours'], ['entries', 'Engagements'], ['jury', 'Jury – Arbitres'], ['generate', 'Gén. cibles'], ['place', 'Affect. cibles'], ['score', 'Saisie résultat'], ['ties', 'Égalités'], ['ranking', 'Classement'], ['lists', 'Listes']];
    return `<div class="ra-tiles">${tiles.map(([v, l]) => `<button type="button" class="ra-tile" data-view="${v}">${icon(v)}<span>${esc(l)}</span></button>`).join('')}</div>
      <div class="ra-grid2"><div class="ra-card"><div class="ra-label">Situation</div>
        <p class="ra-figs"><b class="num">${E.length}</b> engagements · <b class="num">${placed}</b> placés · <b class="num">${scored}</b> avec score${noSes ? ` · <span class="ra-pill due">${noSes} sans départ</span>` : ''}</p>
        <table class="ra-table"><thead><tr><th>Départ</th><th>Engagés / places</th><th>Placés</th><th>Scores</th></tr></thead><tbody>${per || '<tr><td colspan="4">Aucun départ</td></tr>'}</tbody></table></div>
      <div class="ra-card"><div class="ra-label">Raccourcis</div><p class="ra-keys"><kbd>F4</kbd> nouveau <kbd>F5</kbd> modifier <kbd>F6</kbd> supprimer <kbd>F10</kbd> / <kbd>Échap</kbd> fermer · double-clic : ouvrir la fiche · <kbd>Entrée</kbd> : champ suivant en saisie</p>
      <p class="ra-muted" style="margin:6px 0 0;font-size:12.5px">Tout ce que vous saisissez ici est écrit dans Ianseo : vous pouvez passer d’un écran à l’autre librement.</p></div></div>`;
  }

  // ── Concours ────────────────────────────────────────────────────────────
  function concoursHtml() {
    const t = S.data.tournament;
    const d = S.concours || (S.concours = { name: t.ToName, where: t.ToWhere, from: t.ToWhenFrom, to: t.ToWhenTo, clubCode: t.ToCommitee, club: t.ToComDescr, sessions: sessions().map((s) => Object.assign({}, s)) });
    const ro = can('competition') ? '' : ' disabled';
    const tours = (S.tours || []).map((x) => `<tr class="${x.id === +t.ToId ? 'sel' : ''}" data-tour="${x.id}"><td class="mono">${esc(x.code)}</td><td>${esc(x.name)}</td><td>${esc(x.where)}</td><td class="num">${fmtDate(x.from)}</td><td>${esc(String(x.type || '').replace(/^Type_/, '').replace(/_/g, ' '))}</td>
      <td>${x.id === +t.ToId ? '<span class="ra-pill ok">ouverte</span>' : `<a class="ra-btn ghost sm" href="${esc(openTour(x.id))}">Ouvrir</a>`}</td></tr>`).join('');
    return `<div class="ra-grid2"><div class="ra-card"><div class="ra-label">Fiche de la compétition <span class="ra-muted mono">${esc(t.ToCode)}</span></div>
      <div class="ra-form">
        <label for="c-name">Titre</label><input id="c-name" class="ra-input" data-c="name" value="${esc(d.name)}"${ro}>
        <label for="c-where">Lieu</label><input id="c-where" class="ra-input" data-c="where" value="${esc(d.where)}"${ro}>
        <label for="c-from">Du</label><div class="ra-inline"><input id="c-from" type="date" class="ra-input" data-c="from" value="${esc(d.from)}"${ro}><span>au</span><input id="c-to" type="date" class="ra-input" data-c="to" value="${esc(d.to)}"${ro} aria-label="au"></div>
        <label for="c-clubcode">Club organisateur</label><div class="ra-inline"><input id="c-clubcode" class="ra-input mono" style="max-width:110px" data-c="clubCode" value="${esc(d.clubCode)}" placeholder="code"${ro} aria-label="Code club organisateur"><input class="ra-input" data-c="club" value="${esc(d.club)}" placeholder="nom"${ro} aria-label="Nom du club organisateur"></div>
        <span class="ra-flabel">Discipline</span><span>${esc(String(t.ToTypeName || '').replace(/^Type_/, '').replace(/_/g, ' '))} <span class="ra-muted">· ${esc(t.ToNumDist)} distance(s) · ${esc(t.ToLocRule)}</span></span>
      </div>
      <table class="ra-table" style="margin-top:10px"><thead><tr><th>Départ</th><th>Nom</th><th>Cibles</th><th>Archers / cible</th><th>1re cible</th></tr></thead><tbody>
      ${d.sessions.map((s, i) => `<tr><td class="num">${s.order}</td><td><input class="ra-input" data-cs="${i}" data-k="name" value="${esc(s.name)}"${ro} aria-label="Nom du départ ${s.order}"></td>
        <td><input class="ra-input num w60" type="number" min="1" data-cs="${i}" data-k="targets" value="${s.targets}"${ro} aria-label="Cibles"></td>
        <td><input class="ra-input num w60" type="number" min="1" max="26" data-cs="${i}" data-k="perTarget" value="${s.perTarget}"${ro} aria-label="Archers par cible"></td>
        <td><input class="ra-input num w60" type="number" min="1" data-cs="${i}" data-k="first" value="${s.first}"${ro} aria-label="Première cible"></td></tr>`).join('')}</tbody></table>
      <div class="ra-bar" style="margin-top:8px">${can('competition') ? '<button type="button" class="ra-btn" data-act="saveTour">Enregistrer</button>' : '<span class="ra-muted">Lecture seule (droit « Compétition » ou compétition verrouillée).</span>'}
        <a class="ra-btn ghost" href="${esc(ianseo('Tournament/ManSessions.php'))}" target="_blank" rel="noopener">Ajouter / supprimer un départ ↗</a>
        <a class="ra-btn ghost" href="${esc(ianseo('Tournament/index.php'))}" target="_blank" rel="noopener">Toutes les informations ↗</a></div></div>
      <div class="ra-card"><div class="ra-bar"><div class="ra-label" style="margin-right:auto">Concours</div><a class="ra-btn" href="${esc(ianseo('Tournament/index.php?New='))}">Nouveau</a></div>
      <div class="ra-scroll"><table class="ra-table"><thead><tr><th>Code</th><th>Titre</th><th>Lieu</th><th>Date</th><th>Type</th><th></th></tr></thead><tbody>${tours || '<tr><td colspan="6" class="ra-muted">Chargement…</td></tr>'}</tbody></table></div>
      <p class="ra-muted" style="font-size:12px;margin:6px 0 0">Une nouvelle compétition se crée avec les règles FR d’Ianseo (discipline, catégories, distances, blasons).</p></div></div>`;
  }

  // ── Jury – arbitres – entraîneurs ───────────────────────────────────────
  function juryHtml() {
    const types = Object.fromEntries(S.data.staffTypes.map((t) => [t.id, t.label]));
    const rows = S.data.staff.map((p) => `<tr data-staff="${p.id}" class="${S.sel === 'st' + p.id ? 'sel' : ''}" tabindex="0"><td>${esc(types[p.type] || p.type)}</td><td class="mono">${esc(p.code)}</td><td>${esc(p.name)}</td><td>${esc(p.firstName)}</td><td>${esc(p.club)}</td></tr>`).join('');
    return `<div class="ra-bar">${can('competition') ? '<button type="button" class="ra-btn" data-act="newStaff">Nouveau <kbd>F4</kbd></button><button type="button" class="ra-btn ghost" data-act="editSel">Modifier <kbd>F5</kbd></button><button type="button" class="ra-btn ghost" data-act="delSel">Supprimer <kbd>F6</kbd></button>' : '<span class="ra-muted">Lecture seule.</span>'}
      <a class="ra-btn ghost" href="${esc(ianseo('Tournament/PrnStaffField.php'))}" target="_blank" rel="noopener">Imprimer ↗</a></div>
      <div class="ra-card flush"><table class="ra-table grid"><thead><tr><th>Fonction</th><th>Licence</th><th>Nom</th><th>Prénom</th><th>Club</th></tr></thead><tbody>${rows || '<tr><td colspan="5" class="ra-muted">Personne pour l’instant. <kbd>F4</kbd> pour ajouter.</td></tr>'}</tbody></table></div>`;
  }
  function staffModal(p) {
    S.modal = { kind: 'staff', d: Object.assign({ id: 0, type: 1, code: '', name: '', firstName: '', sex: 0, clubCode: '', club: '' }, p || {}), results: [], focus: 'm-lookup' };
    draw();
  }

  // ── Engagements ────────────────────────────────────────────────────────
  function filteredEntries() {
    const q = S.q.trim().toLowerCase();
    return S.data.entries.filter((e) => (!S.session || e.session === S.session)
      && (!q || (e.name + ' ' + e.firstName + ' ' + e.code + ' ' + e.club + ' ' + e.clubCode + ' ' + e.division + e.cls).toLowerCase().indexOf(q) >= 0));
  }
  /** The Greffe column shows only when the desk prices something (tariffs or Ianseo's price grid). */
  const greffeOn = () => { const g = S.data.greffe; return !!g && Object.keys(g.entries).some((k) => !g.entries[k].unpriced); };
  function payCell(e) {
    const g = S.data.greffe;
    if (!greffeOn()) return '';
    const p = g.entries[e.id];
    if (!p) return '<td></td>';
    if (p.exempt) return '<td><span class="ra-pill">exonéré</span></td>';
    if (p.unpriced) return '<td><span class="ra-pill">sans tarif</span></td>';
    return `<td title="${esc(p.tariff)}"><span class="ra-pill ${p.settled ? 'ok' : 'due'}">${p.settled ? 'payé' : money(p.priceCents - p.paidCents)}</span></td>`;
  }
  function sessionSelect(id, value, all) {
    return `<select id="${id}" class="ra-input" style="width:auto">${all ? `<option value="0">${esc(all)}</option>` : ''}${sessions().map((s) => `<option value="${s.order}"${s.order === value ? ' selected' : ''}>${esc(sesLabel(s.order))}</option>`).join('')}</select>`;
  }
  function entriesHtml() {
    const list = filteredEntries();
    const g = greffeOn();
    const rows = list.slice(0, 1500).map((e) => `<tr data-entry="${e.id}" class="${S.sel === 'en' + e.id ? 'sel' : ''}" tabindex="0">
      <td class="mono">${esc(e.code)}</td><td><b>${esc(e.name)}</b></td><td>${esc(e.firstName)}</td><td title="${esc(e.clubCode)}">${esc(e.club)}</td>
      <td>${esc(e.division)}</td><td>${esc(e.cls) || '<span class="ra-pill due">?</span>'}</td><td class="num">${e.session || ''}</td><td class="mono">${esc(tgt(e))}</td><td class="ra-muted">${esc(faceName(e))}</td>${payCell(e)}</tr>`).join('');
    return `<div class="ra-bar">${can('entries') ? '<button type="button" class="ra-btn" data-act="newEntry">Nouveau <kbd>F4</kbd></button><button type="button" class="ra-btn ghost" data-act="editSel">Modifier <kbd>F5</kbd></button><button type="button" class="ra-btn ghost" data-act="delSel">Supprimer <kbd>F6</kbd></button>' : '<span class="ra-muted">Lecture seule (droit « Participants » ou inscriptions verrouillées).</span>'}
      <input id="ra-q" class="ra-search" type="search" placeholder="Rechercher : nom, licence, club, catégorie" value="${esc(S.q)}" aria-label="Rechercher un engagement">
      ${sessionSelect('ra-ses', S.session, 'Tous les départs')}<span class="ra-muted num">${list.length} / ${S.data.entries.length}</span></div>
      <div class="ra-card flush ra-scroll tall"><table class="ra-table grid"><thead><tr><th>Licence</th><th>Nom</th><th>Prénom</th><th>Club</th><th>Arme</th><th>Cat.</th><th>Dép.</th><th>Cible</th><th>Blason</th>${g ? '<th>Greffe</th>' : ''}</tr></thead>
      <tbody>${rows || `<tr><td colspan="${g ? 10 : 9}" class="ra-muted">Aucun engagement${S.q ? ' pour cette recherche' : ''}. <kbd>F4</kbd> pour engager un archer.</td></tr>`}</tbody></table></div>`;
  }
  function entryModal(e) {
    const def = { id: 0, code: '', name: '', firstName: '', sex: 0, dob: '', clubCode: '', club: '', division: (S.data.divisions[0] || {}).id || '', cls: '', session: S.session || (sessions()[0] || {}).order || 0, targetNo: '', face: 0 };
    const d = Object.assign(def, e ? { id: e.id, code: e.code, name: e.name, firstName: e.firstName, sex: e.sex, dob: e.dob, clubCode: e.clubCode, club: e.club, division: e.division, cls: e.cls, session: e.session, targetNo: tgt(e), face: e.face } : {});
    S.modal = { kind: 'entry', d, results: [], focus: e ? 'm-name' : 'm-lookup', notice: '' };
    draw();
  }
  function classesFor(d) {
    return S.data.classes.filter((c) => (c.sex === -1 || c.sex === +d.sex) && (!c.divisions.length || c.divisions.indexOf(d.division) >= 0));
  }
  /** Class from the age (year of the competition's end − year of birth), as Ianseo computes it. */
  function classByAge(d) {
    if (!d.dob) return '';
    const age = (+S.data.tournament.ToWhenTo.slice(0, 4)) - (+d.dob.slice(0, 4));
    const list = classesFor(d).filter((c) => age >= c.from && age <= c.to);
    list.sort((a, b) => (a.to - a.from) - (b.to - b.from)); // narrowest first: a real category before "Découverte"
    return list.length ? list[0].id : '';
  }

  // ── Génération des cibles ───────────────────────────────────────────────
  function generateHtml() {
    const E = S.data.entries;
    const cards = sessions().map((s) => {
      const list = E.filter((e) => e.session === s.order);
      const placed = list.filter((e) => e.target).length;
      const scored = list.filter((e) => e.score > 0).length;
      const cap = s.targets * s.perTarget;
      return `<div class="ra-card"><div class="ra-bar"><b>${esc(sesLabel(s.order))}</b><span class="ra-muted">cibles ${s.first} à ${s.first + s.targets - 1} · ${s.perTarget} par cible</span></div>
        <p class="ra-figs"><b class="num">${list.length}</b> engagés / ${cap} places · <b class="num">${placed}</b> placés · <b class="num">${list.length - placed}</b> sans cible${scored ? ` · <span class="ra-pill due">${scored} scores saisis</span>` : ''}</p>
        ${can('targets') ? `<div class="ra-bar"><button type="button" class="ra-btn" data-gen="${s.order}" data-mode="missing"${list.length - placed ? '' : ' disabled'}>Réaffectation : placer les ${list.length - placed} sans cible</button>
        <button type="button" class="ra-btn ghost" data-gen="${s.order}" data-mode="all"${list.length ? '' : ' disabled'}>Génération : tout replacer</button></div>` : ''}</div>`;
    }).join('');
    const noSes = E.filter((e) => !e.session).length;
    return `<p class="ra-muted ra-intro">Par départ. Les archers qui tirent la même distance sur le même blason partagent une cible, et les clubs sont mélangés sur chaque cible. <b>Réaffectation</b> garde les places existantes ; <b>génération</b> replace tout le monde.</p>
      ${noSes ? `<p><span class="ra-pill due">${noSes} engagement(s) sans départ</span> : à compléter dans Engagements.</p>` : ''}<div class="ra-grid2">${cards}</div>`;
  }

  // ── Affectation des cibles (V2 : arbre + grille) ───────────────────────
  function placeHtml() {
    const P = S.place;
    if (!P.session || !sessions().some((s) => s.order === P.session)) P.session = (sessions()[0] || {}).order || 0;
    const ses = sessions().find((s) => s.order === P.session);
    if (!ses) return '<p class="ra-muted">Aucun départ dans cette compétition.</p>';
    const list = S.data.entries.filter((e) => e.session === P.session);
    const bySlot = {};
    list.forEach((e) => { if (e.target) bySlot[e.target + e.letter] = e; });
    const groups = {};
    list.slice().sort((a, b) => (a.division + a.cls).localeCompare(b.division + b.cls) || a.name.localeCompare(b.name)).forEach((e) => {
      const k = e.target ? catLabel(e.division, e.cls) : '0';
      (groups[k] = groups[k] || []).push(e);
    });
    const keys = Object.keys(groups).sort((a, b) => (a === '0' ? -1 : b === '0' ? 1 : a.localeCompare(b)));
    const tree = keys.map((k) => `<div class="t">${k === '0' ? 'Sans cible (' + groups[k].length + ')' : esc(k)}</div>` + groups[k].map((e) =>
      `<button type="button" class="ra-tn" data-pick="${e.id}" aria-pressed="${P.pick === e.id}"><span>${esc(e.name)} ${esc(e.firstName)}</span><small class="mono">${esc(tgt(e)) || '—'}</small></button>`).join('')).join('');
    const letters = []; for (let i = 0; i < ses.perTarget; i++) letters.push(String.fromCharCode(65 + i));
    let grid = '';
    for (let t = ses.first; t < ses.first + ses.targets; t++) {
      grid += `<div class="ra-trow"><span class="ra-tno mono">${String(t).padStart(2, '0')}</span>` + letters.map((l) => {
        const e = bySlot[t + l];
        const picked = e && P.pick === e.id;
        return `<button type="button" class="ra-slot ${e ? 'busy' : 'free'}${picked ? ' picked' : ''}" data-slot="${t}" data-l="${l}" title="${e ? esc(e.name + ' ' + e.firstName + ' · ' + e.club + ' · ' + faceName(e)) : 'Libre'}">
          <b>${String(t).padStart(2, '0')}${l}</b>${e ? `<span>${esc(e.name)}</span><small>${esc(e.division + ' ' + e.cls)} · ${esc(e.clubCode)}</small>` : '<small>libre</small>'}</button>`;
      }).join('') + '</div>';
    }
    const picked = P.pick ? entry(P.pick) : null;
    return `<div class="ra-bar">${sessionSelect('ra-pses', P.session)}
      <span class="ra-muted">${picked ? `Sélection : <b>${esc(picked.name + ' ' + picked.firstName)}</b> — cliquez une place (échange si elle est prise).` : 'Cliquez un archer (liste ou grille), puis sa nouvelle place.'}</span>
      ${picked && picked.target && can('targets') ? '<button type="button" class="ra-btn ghost sm" data-act="unplace">Retirer de sa cible</button>' : ''}</div>
      <div class="ra-cols"><div class="ra-tree">${tree || '<p class="ra-muted">Aucun archer dans ce départ.</p>'}</div><div class="ra-tgrid" style="--per:${ses.perTarget}">${grid}</div></div>`;
  }

  // ── Saisie résultat ─────────────────────────────────────────────────────
  function scoreHtml() {
    const C = S.score;
    if (!sessions().some((s) => s.order === C.session)) C.session = (sessions()[0] || {}).order || 0;
    const ses = sessions().find((s) => s.order === C.session);
    if (!ses) return '<p class="ra-muted">Aucun départ.</p>';
    if (!C.target) C.target = ses.first;
    const t = S.data.tournament;
    const n = S.data.numDist;
    const onTarget = S.data.entries.filter((e) => e.session === C.session && e.target === C.target).sort((a, b) => a.letter.localeCompare(b.letter));
    const ro = can('scores') ? '' : ' disabled';
    const head = [];
    for (let i = 1; i <= n; i++) head.push(`<th colspan="3" class="c">Distance ${i}</th>`);
    const sub = [];
    for (let i = 1; i <= n; i++) sub.push(`<th class="num">Score</th><th class="num">${esc(t.ToGolds || '10')}</th><th class="num">${esc(t.ToXNine || '9')}</th>`);
    const rows = onTarget.map((e, r) => {
      const dl = (S.data.distances[e.division + '|' + e.cls] || []);
      const cells = [];
      for (let i = 0; i < n; i++) {
        const d = e.dist[i] || { s: 0, g: 0, x: 0 };
        ['s', 'g', 'x'].forEach((k, j) => {
          const id = `sc-${r}-${i}-${k}`;
          cells.push(`<td><input id="${id}" class="ra-input num sc" inputmode="numeric" data-en="${e.id}" data-d="${i}" data-k="${k}" value="${d[k] || ''}"${ro} aria-label="${esc(e.name)} distance ${i + 1} ${k === 's' ? 'score' : k === 'g' ? 'nombre de 10' : 'nombre de 9'}"${j === 0 && dl[i] ? ` title="${esc(dl[i])}"` : ''}></td>`);
        });
      }
      return `<tr><td class="mono"><b>${esc(e.letter)}</b></td><td><b>${esc(e.name)}</b> ${esc(e.firstName)}<br><small class="ra-muted">${esc(e.division + ' ' + e.cls)} · ${esc(e.club)}</small></td>${cells.join('')}<td class="num"><b data-total="${e.id}">${e.score}</b></td><td class="num ra-muted">${e.rank || ''}</td></tr>`;
    }).join('');
    const filled = S.data.entries.filter((e) => e.session === C.session && e.target && e.score > 0).length;
    const all = S.data.entries.filter((e) => e.session === C.session && e.target).length;
    return `<div class="ra-score"><div class="ra-big" aria-live="polite"><small>Cible</small>${String(C.target).padStart(2, '0')}</div>
      <div><div class="ra-bar">${sessionSelect('ra-sses', C.session)}
        <label class="ra-inline">Cible <input id="ra-sc-target" class="ra-input num w60" type="number" min="${ses.first}" max="${ses.first + ses.targets - 1}" value="${C.target}"></label>
        <button type="button" class="ra-btn ghost sm" data-tstep="-1" aria-label="Cible précédente">◀</button><button type="button" class="ra-btn ghost sm" data-tstep="1" aria-label="Cible suivante">▶</button>
        <span class="ra-muted num">${filled} / ${all} archers avec score dans ce départ</span></div>
      ${onTarget.length ? `<div class="ra-card flush ra-scroll"><table class="ra-table ra-sct"><thead><tr><th rowspan="2"></th><th rowspan="2">Archer</th>${head.join('')}<th rowspan="2" class="num">Total</th><th rowspan="2" class="num">Rang</th></tr><tr>${sub.join('')}</tr></thead><tbody>${rows}</tbody></table></div>
        ${can('scores') ? '<div class="ra-bar" style="margin-top:8px"><button type="button" class="ra-btn" data-act="saveScores">Enregistrer et cible suivante <kbd>Entrée</kbd></button><span class="ra-muted" style="font-size:12px">Entrée passe au champ suivant ; sur le dernier champ, elle enregistre la cible. Les classements d’Ianseo sont recalculés à chaque enregistrement.</span></div>' : '<p class="ra-muted">Lecture seule (droit « Qualifications » ou qualifications verrouillées).</p>'}`
        : '<p class="ra-muted">Personne sur cette cible.</p>'}</div></div>`;
  }
  function collectScores() {
    const rows = {};
    root.querySelectorAll('input.sc').forEach((inp) => {
      const id = +inp.dataset.en;
      const r = rows[id] || (rows[id] = { id, dist: [] });
      const i = +inp.dataset.d;
      r.dist[i] = r.dist[i] || { s: 0, g: 0, x: 0 };
      r.dist[i][inp.dataset.k] = parseInt(inp.value, 10) || 0;
    });
    return Object.values(rows);
  }
  async function saveScores() {
    const rows = collectScores();
    const r = await act(() => call('saveScores', { p: b64({ rows }) }), (x) => (x.scores.saved ? 'Cible ' + String(S.score.target).padStart(2, '0') + ' enregistrée.' : 'Rien de changé.'));
    if (r) { stepTarget(1); S.ties = null; draw(); }
  }
  function stepTarget(step) {
    const ses = sessions().find((s) => s.order === S.score.session);
    if (!ses) return;
    let t = S.score.target + step;
    if (t > ses.first + ses.targets - 1) t = ses.first;
    if (t < ses.first) t = ses.first + ses.targets - 1;
    S.score.target = t;
    S.score.focus = 'sc-0-0-s';
  }

  // ── Égalités ────────────────────────────────────────────────────────────
  async function loadTies() {
    S.ties = [];
    try { S.ties = (await call('ties', {}, { read: true })).ties; } catch (e) { toast(e.message, 'bad'); }
    draw();
  }
  function tiesHtml() {
    const t = S.data.tournament;
    const list = S.ties || [];
    return `<div class="ra-bar"><span class="ra-muted">Archers d’une même épreuve à égalité de score, de ${esc(t.ToGolds || '10')} et de ${esc(t.ToXNine || '9')}.</span><button type="button" class="ra-btn ghost sm" data-act="reloadTies">Actualiser</button></div>
      ${list.length ? list.map((g) => `<div class="ra-card" style="margin-bottom:8px"><div class="ra-bar"><b>${esc(g.label)}</b><span class="ra-pill due num">${g.score} · ${g.gold} × ${esc(t.ToGolds || '10')} · ${g.xnine} × ${esc(t.ToXNine || '9')}</span><span class="ra-muted">rang ${g.rank < 9999 ? g.rank : '—'}</span></div>
        <table class="ra-table"><tbody>${g.archers.map((a) => `<tr><td><b>${esc(a.name)}</b> ${esc(a.firstName)}</td><td class="ra-muted">${esc(a.category)}</td><td>${esc(a.club)}</td><td class="mono">${esc(sesLabel(a.session).split(' ')[0])} · ${esc(a.target)}</td><td class="num">rang Ianseo ${a.rank || '—'}</td>
          <td><button type="button" class="ra-btn ghost sm" data-fix="${a.id}">Corriger la saisie</button></td></tr>`).join('')}</tbody></table></div>`).join('')
        : `<div class="ra-card"><p style="margin:0">${S.ties ? 'Aucune égalité.' : 'Chargement…'}</p></div>`}
      <a class="ra-btn ghost sm" href="${esc(ianseo('Final/Individual/AbsIndividual.php'))}" target="_blank" rel="noopener">Barrages Ianseo ↗</a>`;
  }

  // ── Édition classement ─────────────────────────────────────────────────
  function rankingHtml() {
    const o = S.rankOpt || (S.rankOpt = { scope: 'general', code: String(S.data.tournament.ToCommitee || '').replace(/\D/g, '').slice(0, 4), sessions: [], categories: [], top: '', withZero: false, offEvent: true });
    // Ianseo's individual events (an event may group several classes), only those with archers.
    const cats = (S.data.events || []).filter((ev) => ev.count > 0 || ev.offCount > 0).map((ev) => [ev.code, ev.name]);
    const r = S.rank;
    const n = S.data.numDist;
    const t = S.data.tournament;
    const res = r ? (r.groups.length ? r.groups.map((g) => `<div class="ra-card flush" style="margin-bottom:8px"><div class="ra-ghead${g.offEvent ? ' off' : ''}">${esc(g.label)} <span class="ra-muted">(${g.count})</span>${g.offEvent ? ' <span class="ra-pill">hors épreuve</span>' : ''}</div><table class="ra-table ra-rk"><colgroup><col style="width:56px"><col><col style="width:70px"><col><col style="width:72px">${'<col style="width:62px">'.repeat(n)}<col style="width:70px"><col style="width:50px"><col style="width:50px"></colgroup><thead><tr><th class="num">Rang</th><th>Archer</th><th>Cat.</th><th>Club</th><th>Cible</th>${Array.from({ length: n }, (_, i) => `<th class="num">D${i + 1}</th>`).join('')}<th class="num">Total</th><th class="num">${esc(t.ToGolds || '10')}</th><th class="num">${esc(t.ToXNine || '9')}</th></tr></thead>
      <tbody>${g.rows.map((e) => `<tr><td class="num"><b>${e.rank || ''}</b></td><td><b>${esc(e.name)}</b> ${esc(e.firstName)}</td><td class="ra-muted">${esc(e.category)}</td><td>${esc(e.club)}</td><td class="mono">${e.target ? e.session + '-' + esc(e.target) : ''}</td>${e.dist.slice(0, n).map((s) => `<td class="num">${s}</td>`).join('')}<td class="num"><b>${e.score}</b></td><td class="num">${e.gold}</td><td class="num">${e.xnine}</td></tr>`).join('')}</tbody></table></div>`).join('')
      : '<div class="ra-card">Aucun archer classé pour cette sélection.</div>')
      + (r.withoutEvent ? `<p class="ra-note">${r.withoutEvent} engagement(s) ne correspondent à aucune épreuve d’Ianseo (arme et classe) et n’apparaissent pas : voir Compétition › Épreuves dans Ianseo.</p>` : '') : '';
    return `<div class="ra-card ra-ropts"><div class="ra-form">
      <span class="ra-flabel">Classement</span><div class="ra-inline" role="radiogroup" aria-label="Portée">${[['general', 'Général'], ['regional', 'Régional'], ['departmental', 'Départemental']].map(([v, l]) => `<label class="ra-radio"><input type="radio" name="ra-scope" value="${v}"${o.scope === v ? ' checked' : ''}> ${l}</label>`).join('')}
        ${o.scope !== 'general' ? `<input id="ra-rcode" class="ra-input mono w110" value="${esc(o.code)}" placeholder="${o.scope === 'regional' ? 'n° région' : 'n° région+dép.'}" aria-label="Code région ou département"><span class="ra-help" tabindex="0" data-tip="Code club FFTA : 2 chiffres de région, puis 2 de département. Régional : les 2 premiers chiffres ; départemental : les 4 premiers.">?</span>` : ''}</div>
      <span class="ra-flabel">Départs</span><div class="ra-inline">${sessions().map((s) => `<label class="ra-radio"><input type="checkbox" data-rses="${s.order}"${o.sessions.indexOf(s.order) >= 0 ? ' checked' : ''}> ${esc(sesLabel(s.order))}</label>`).join('')}<span class="ra-muted" style="font-size:12px">aucun coché = tous</span></div>
      <label class="ra-flabel" for="ra-rtop">N premiers</label><div class="ra-inline"><input id="ra-rtop" class="ra-input num w60" type="number" min="0" value="${esc(o.top)}" placeholder="tous"><label class="ra-radio"><input type="checkbox" id="ra-rzero"${o.withZero ? ' checked' : ''}> avec les archers sans score</label>
        <label class="ra-radio"><input type="checkbox" id="ra-roff"${o.offEvent ? ' checked' : ''}> avec les tirs hors épreuve (en fin de liste)</label><span class="ra-help" tabindex="0" data-tip="Archers dont la participation aux épreuves individuelles est à « non » dans Ianseo (Participants › Participation aux épreuves) : ils tirent mais ne sont pas classés dans l’épreuve. Ils sont listés après toutes les épreuves, sous le nom de l’épreuve de leur arme et de leur classe, classés entre eux.">?</span></div>
      <span class="ra-flabel">Épreuves</span><div><div class="ra-cats">${cats.map(([v, l]) => `<label class="ra-radio"><input type="checkbox" data-rcat="${esc(v)}"${o.categories.indexOf(v) >= 0 ? ' checked' : ''}> ${esc(l)}</label>`).join('')}</div>
        <button type="button" class="ra-btn ghost sm" data-act="catsAll">Toutes</button> <button type="button" class="ra-btn ghost sm" data-act="catsNone">Aucune (= toutes)</button>${cats.length ? '' : ' <span class="ra-muted">Aucune épreuve individuelle dans Ianseo.</span>'}</div></div>
      <div class="ra-bar" style="margin-top:8px"><button type="button" class="ra-btn" data-act="rankShow">Afficher</button><button type="button" class="ra-btn ghost" data-act="rankPdf">PDF</button><button type="button" class="ra-btn ghost" data-act="rankCsv">Tableur (CSV)</button>
        <a class="ra-btn ghost" href="${esc(ianseo('Qualification/PrnIndividualAbs.php'))}" target="_blank" rel="noopener">Classement Ianseo ↗</a></div></div>
      ${r ? `<h3 class="ra-h3">${esc(r.title)}</h3>` : ''}${res}`;
  }
  const rankParams = () => {
    const o = S.rankOpt;
    return { scope: o.scope, code: o.code, sessions: o.sessions, categories: o.categories, top: +o.top || 0, withZero: o.withZero, offEvent: o.offEvent };
  };

  // ── Listes ──────────────────────────────────────────────────────────────
  function listsHtml() {
    const L = [
      ['Participants', [['Liste alphabétique', 'Partecipants/PrnAlphabetical.php'], ['Liste par départ et cible', 'Partecipants/PrnSession.php'], ['Liste par club', 'Partecipants/PrnCountry.php'], ['Liste par catégorie', 'Partecipants/PrnCategory.php'], ['Statistiques par catégorie', 'Partecipants/PrnStatClasses.php']]],
      ['Compétition', [['Jury – arbitres', 'Tournament/PrnStaffField.php'], ['Fiches de marque', 'Qualification/PrintScore.php'], ['Classement par épreuve', 'Qualification/PrnIndividualAbs.php'], ['Classement par catégorie', 'Qualification/PrnIndividual.php'], ['Classement par équipe', 'Qualification/PrnTeam.php']]],
    ];
    const g = S.data.greffe;
    return L.map(([title, items]) => `<div class="ra-label" style="margin:6px 0">${esc(title)}</div><div class="ra-tiles small">${items.map(([l, p]) => `<a class="ra-tile" href="${esc(ianseo(p))}" target="_blank" rel="noopener">${icon('lists')}<span>${esc(l)}</span></a>`).join('')}</div>`).join('')
      + (g ? `<div class="ra-label" style="margin:6px 0">Greffe</div><div class="ra-tiles small"><a class="ra-tile" href="${esc(g.url)}">${icon('entries')}<span>Accueil et paiements</span></a><a class="ra-tile" href="${esc(g.url.replace(/\/?$/, '/') + 'export.php?type=report-pdf')}" target="_blank" rel="noopener">${icon('lists')}<span>Bilan financier (PDF)</span></a><a class="ra-tile" href="${esc(g.url.replace(/\/?$/, '/') + 'export.php?type=report-csv')}">${icon('lists')}<span>Bilan et inscriptions non réglées (CSV)</span></a></div>` : '');
  }

  // ── Modals (fiches) ─────────────────────────────────────────────────────
  function lookupBlock() {
    const M = S.modal;
    return `<div class="ra-lookup"><input id="m-lookup" class="ra-search" type="search" placeholder="Licence ou nom (base des licences d’Ianseo)" value="${esc(M.lq || '')}" aria-label="Rechercher dans la base des licences" autocomplete="off">
      ${M.results.length ? `<div class="ra-results" role="listbox">${M.results.map((x, i) => `<button type="button" class="ra-res" data-res="${i}"><b>${esc(x.name)} ${esc(x.firstName)}</b> <span class="mono">${esc(x.code)}</span><small>${esc(x.division)} ${esc(x.cls)} · ${esc(x.club)}${x.status ? ' · <span class="bad">licence non valide</span>' : ''}</small></button>`).join('')}</div>` : (M.lq && M.lq.length >= 2 && !M.searching ? '<p class="ra-muted" style="margin:4px 0;font-size:12px">Aucune licence trouvée : saisissez la fiche à la main.</p>' : '')}</div>`;
  }
  function modalHtml() {
    const M = S.modal;
    if (M.kind === 'confirm') {
      return `<div class="ra-modal" role="dialog" aria-modal="true" aria-labelledby="m-title"><div class="ra-dialog sm"><h3 id="m-title">${esc(M.title)}</h3><p>${M.html}</p>
        <div class="ra-bar"><button type="button" class="ra-btn ${M.danger ? 'danger' : ''}" data-act="confirmYes" id="m-yes">${esc(M.yes || 'Confirmer')}</button><button type="button" class="ra-btn ghost" data-act="close">Annuler</button></div></div></div>`;
    }
    const d = M.d;
    if (M.kind === 'staff') {
      return `<div class="ra-modal" role="dialog" aria-modal="true" aria-labelledby="m-title"><div class="ra-dialog"><div class="ra-bar"><h3 id="m-title">${d.id ? 'Modifier' : 'Nouvelle personne'}</h3><button type="button" class="ra-btn icon" data-act="close" aria-label="Fermer (F10)" style="margin-left:auto">✕</button></div>
        ${lookupBlock()}<div class="ra-form">
        <label for="m-type">Fonction</label><select id="m-type" class="ra-input" data-f="type">${S.data.staffTypes.map((t) => `<option value="${t.id}"${t.id === +d.type ? ' selected' : ''}>${esc(t.label)}</option>`).join('')}</select>
        <label for="m-code">Licence</label><input id="m-code" class="ra-input mono" data-f="code" value="${esc(d.code)}">
        <label for="m-name">Nom</label><input id="m-name" class="ra-input" data-f="name" value="${esc(d.name)}">
        <label for="m-first">Prénom</label><input id="m-first" class="ra-input" data-f="firstName" value="${esc(d.firstName)}">
        <span class="ra-flabel">Sexe</span><div class="ra-inline">${SEX.map((s, i) => `<label class="ra-radio"><input type="radio" name="m-sex" value="${i}"${+d.sex === i ? ' checked' : ''}> ${s}</label>`).join('')}</div>
        <label for="m-cc">Club</label><div class="ra-inline"><input id="m-cc" class="ra-input mono w110" data-f="clubCode" value="${esc(d.clubCode)}" placeholder="code"><input class="ra-input" data-f="club" value="${esc(d.club)}" placeholder="nom" aria-label="Nom du club"></div>
        </div><div class="ra-bar" style="margin-top:10px"><button type="button" class="ra-btn" data-act="saveStaff">Enregistrer</button><button type="button" class="ra-btn ghost" data-act="close">Fermer <kbd>F10</kbd></button></div></div></div>`;
    }
    // Engagement
    const cls = classesFor(d);
    const faces = S.data.faces[d.division + '|' + d.cls] || [];
    const g = S.data.greffe;
    const pay = g && d.id ? g.entries[d.id] : null;
    const ro = can('entries') ? '' : ' disabled';
    const dist = (S.data.distances[d.division + '|' + d.cls] || []).filter(Boolean).join(' / ');
    return `<div class="ra-modal" role="dialog" aria-modal="true" aria-labelledby="m-title"><div class="ra-dialog"><div class="ra-bar"><h3 id="m-title">${d.id ? 'Engagement' : 'Nouvel engagement'}</h3><button type="button" class="ra-btn icon" data-act="close" aria-label="Fermer (F10)" style="margin-left:auto">✕</button></div>
      ${can('entries') ? lookupBlock() : ''}
      ${M.notice ? `<p class="ra-note">${esc(M.notice)}</p>` : ''}
      <div class="ra-form">
      <label for="m-code">Licence</label><input id="m-code" class="ra-input mono" data-f="code" value="${esc(d.code)}"${ro}>
      <label for="m-name">Nom</label><input id="m-name" class="ra-input" data-f="name" value="${esc(d.name)}"${ro}>
      <label for="m-first">Prénom</label><input id="m-first" class="ra-input" data-f="firstName" value="${esc(d.firstName)}"${ro}>
      <span class="ra-flabel">Sexe</span><div class="ra-inline">${SEX.map((s, i) => `<label class="ra-radio"><input type="radio" name="m-sex" value="${i}"${+d.sex === i ? ' checked' : ''}${ro}> ${s}</label>`).join('')}
        <label class="ra-inline" style="margin-left:12px">Né(e) le <input type="date" class="ra-input" data-f="dob" value="${esc(d.dob)}"${ro} aria-label="Date de naissance"></label></div>
      <label for="m-cc">Club</label><div class="ra-inline"><input id="m-cc" class="ra-input mono w110" data-f="clubCode" value="${esc(d.clubCode)}" placeholder="code" list="ra-clubs"${ro}><input class="ra-input" data-f="club" value="${esc(d.club)}" placeholder="nom" aria-label="Nom du club"${ro}></div>
      <label for="m-div">Arme</label><select id="m-div" class="ra-input" data-f="division"${ro}>${S.data.divisions.map((x) => `<option value="${esc(x.id)}"${x.id === d.division ? ' selected' : ''}>${esc(x.id)} — ${esc(x.label)}</option>`).join('')}</select>
      <label for="m-cls">Catégorie</label><div class="ra-inline"><select id="m-cls" class="ra-input" data-f="cls"${ro}><option value="">—</option>${cls.map((x) => `<option value="${esc(x.id)}"${x.id === d.cls ? ' selected' : ''}>${esc(x.id)} — ${esc(x.label)} (${x.from}–${x.to} ans)</option>`).join('')}</select>${dist ? `<span class="ra-muted nowrap">${esc(dist)}</span>` : ''}</div>
      <label for="m-ses">Départ</label><div class="ra-inline"><select id="m-ses" class="ra-input" data-f="session"${ro}><option value="0">—</option>${sessions().map((s) => `<option value="${s.order}"${s.order === +d.session ? ' selected' : ''}>${esc(sesLabel(s.order))}</option>`).join('')}</select>
        <label class="ra-inline">Cible <input class="ra-input mono w60" data-f="targetNo" value="${esc(d.targetNo)}" placeholder="12B"${ro} aria-label="Cible"></label></div>
      <label for="m-face">Blason</label><select id="m-face" class="ra-input" data-f="face"${ro}>${faces.length ? faces.map((f, i) => `<option value="${f.id}"${f.id === +d.face || (!d.face && i === 0) ? ' selected' : ''}>${esc(f.name)}${i === 0 ? ' (par défaut)' : ''}</option>`).join('') : '<option value="0">—</option>'}</select>
      ${g ? `<span class="ra-flabel">Greffe</span><div class="ra-inline">${pay ? `${esc(pay.tariff || 'Tarif Ianseo')} · ${money(pay.priceCents)} · ${pay.exempt ? '<span class="ra-pill">exonéré</span>' : pay.settled ? '<span class="ra-pill ok">payé</span>' : `<span class="ra-pill due">reste ${money(pay.priceCents - pay.paidCents)}</span>`}` : '<span class="ra-muted">calculé après enregistrement</span>'} <a class="ra-btn ghost sm" href="${esc(g.url)}">Encaisser ↗</a></div>` : ''}
      </div><datalist id="ra-clubs">${S.data.clubs.map((c) => `<option value="${esc(c.code)}">${esc(c.name)}</option>`).join('')}</datalist>
      <div class="ra-bar" style="margin-top:10px">${can('entries') ? `<button type="button" class="ra-btn" data-act="saveEntry">Enregistrer</button>${d.id ? '' : '<button type="button" class="ra-btn ghost" data-act="saveEntryNew">Enregistrer et nouveau</button>'}` : ''}<button type="button" class="ra-btn ghost" data-act="close">Fermer <kbd>F10</kbd></button></div></div></div>`;
  }
  function readModal() {
    const M = S.modal;
    if (!M || !M.d) return;
    root.querySelectorAll('.ra-dialog [data-f]').forEach((el) => { M.d[el.dataset.f] = el.value; });
    const sex = root.querySelector('.ra-dialog input[name="m-sex"]:checked');
    if (sex) M.d.sex = +sex.value;
  }
  function fillFromLicence(x) {
    const M = S.modal;
    readModal();
    const d = M.d;
    Object.assign(d, { code: x.code, name: x.name, firstName: x.firstName, sex: x.sex, dob: x.dob, clubCode: x.clubCode, club: x.club });
    if (M.kind === 'entry') {
      if (S.data.divisions.some((v) => v.id === x.division)) d.division = x.division;
      d.cls = classesFor(d).some((c) => c.id === x.cls) ? x.cls : classByAge(d);
      d.face = 0;
      M.notice = x.status ? 'Attention : la base des licences signale cette licence comme non valide.' : '';
    }
    M.results = []; M.lq = '';
    M.focus = M.kind === 'entry' ? 'm-ses' : 'm-type';
    draw();
  }
  let lookupTimer = 0;
  function lookup(q) {
    const M = S.modal;
    M.lq = q;
    clearTimeout(lookupTimer);
    if (q.trim().length < 2) { M.results = []; redrawModalResults(); return; }
    M.searching = true;
    lookupTimer = setTimeout(async () => {
      try {
        const r = await call('lookup', { q }, { read: true });
        if (S.modal === M) { M.results = r.results; M.searching = false; redrawModalResults(); }
      } catch (e) { toast(e.message, 'bad'); }
    }, 250);
  }
  function redrawModalResults() {
    const box = root.querySelector('.ra-lookup');
    if (!box) return;
    const inp = document.getElementById('m-lookup');
    const pos = inp ? inp.selectionStart : null;
    box.outerHTML = lookupBlock();
    const n = document.getElementById('m-lookup');
    if (n) { n.focus(); if (pos != null) n.setSelectionRange(pos, pos); }
  }
  async function saveEntry(andNew) {
    readModal();
    const d = Object.assign({}, S.modal.d, { session: +S.modal.d.session, face: +S.modal.d.face });
    const r = await act(() => call('saveEntry', { p: b64(d) }), (x) => (x.entry.created ? 'Archer engagé.' : 'Engagement enregistré.'));
    if (!r) return;
    S.sel = 'en' + r.entry.id;
    if (r.entry.notice) { toast(r.entry.notice, 'bad'); }
    if (andNew) {
      const keep = { session: d.session, clubCode: d.clubCode, club: d.club };
      entryModal(null);
      Object.assign(S.modal.d, keep);
      draw();
    } else if (r.entry.notice) {
      entryModal(entry(r.entry.id));
      S.modal.notice = r.entry.notice;
      draw();
    } else {
      S.modal = null; draw();
    }
  }
  function confirmBox(title, html, yes, onYes, danger) {
    S.modal = { kind: 'confirm', title, html, yes, onYes, danger, focus: 'm-yes' };
    draw();
  }

  // ── Selection / keyboard actions ───────────────────────────────────────
  function editSelected() {
    if (!S.sel) return toast('Sélectionnez d’abord une ligne.', 'bad');
    if (S.sel.indexOf('en') === 0) { const e = entry(+S.sel.slice(2)); if (e) entryModal(e); }
    if (S.sel.indexOf('st') === 0) { const p = S.data.staff.find((x) => x.id === +S.sel.slice(2)); if (p) staffModal(p); }
  }
  function deleteSelected() {
    if (!S.sel) return toast('Sélectionnez d’abord une ligne.', 'bad');
    if (S.sel.indexOf('en') === 0) {
      const e = entry(+S.sel.slice(2));
      if (!e || !can('entries')) return;
      confirmBox('Supprimer l’engagement ?', `<b>${esc(e.name + ' ' + e.firstName)}</b> — ${esc(e.division + ' ' + e.cls)}, départ ${e.session || '—'}.${e.score ? ' <b>Son score sera perdu.</b>' : ''}`, 'Supprimer', async () => {
        S.modal = null;
        if (await act(() => call('deleteEntry', { id: e.id }), 'Engagement supprimé.')) S.sel = null;
      }, true);
    }
    if (S.sel.indexOf('st') === 0) {
      const p = S.data.staff.find((x) => x.id === +S.sel.slice(2));
      if (!p || !can('competition')) return;
      confirmBox('Supprimer ?', esc(p.name + ' ' + p.firstName), 'Supprimer', async () => {
        S.modal = null;
        if (await act(() => call('deleteStaff', { id: p.id }), 'Supprimé.')) S.sel = null;
      }, true);
    }
  }
  function newItem() {
    if (S.view === 'entries' && can('entries')) entryModal(null);
    if (S.view === 'jury' && can('competition')) staffModal(null);
  }

  // ── Events ──────────────────────────────────────────────────────────────
  root.addEventListener('click', async (ev) => {
    const el = ev.target.closest('[data-sec],[data-view],[data-act],[data-entry],[data-staff],[data-gen],[data-pick],[data-slot],[data-res],[data-fix],[data-tstep]');
    if (!el) { if (S.modal && ev.target.classList.contains('ra-modal')) { S.modal = null; draw(); } return; }
    const ds = el.dataset;
    if (ds.sec) { S.open[ds.sec] = !S.open[ds.sec]; save(); draw(); return; }
    if (ds.view) { S.menuOpen = false; S.view = ds.view; S.sel = null; S.modal = null; if (ds.view === 'ties') S.ties = null; if (ds.view === 'concours') S.concours = null; save(); draw(); window.scrollTo(0, 0); return; }
    if (ds.entry) { S.sel = 'en' + ds.entry; root.querySelectorAll('tr.sel').forEach((r) => r.classList.remove('sel')); el.classList.add('sel'); return; }
    if (ds.staff) { S.sel = 'st' + ds.staff; root.querySelectorAll('tr.sel').forEach((r) => r.classList.remove('sel')); el.classList.add('sel'); return; }
    if (ds.res) { fillFromLicence(S.modal.results[+ds.res]); return; }
    if (ds.fix) {
      const e = entry(+ds.fix);
      if (e) { S.view = 'score'; S.score.session = e.session; S.score.target = e.target; save(); draw(); }
      return;
    }
    if (ds.tstep) { stepTarget(+ds.tstep); S.score.focus = 'ra-sc-target'; draw(); return; }
    if (ds.gen) {
      const ses = +ds.gen;
      const mode = ds.mode;
      const run = async (confirm) => {
        const r = await act(() => call('generate', { session: ses, mode, confirm: confirm ? 1 : 0 }));
        if (!r) return;
        const g = r.generate;
        if (g.needsConfirm) {
          confirmBox('Tout replacer ?', `<b>${g.scored} archer(s)</b> de ce départ ont déjà un score. Les scores restent attachés aux archers, mais leurs cibles vont changer : les fiches de marque déjà imprimées ne correspondront plus.`, 'Tout replacer', () => { S.modal = null; run(true); }, true);
          return;
        }
        toast(`${g.placed} archer(s) placé(s)` + (g.unplaced.length ? ` — ${g.unplaced.length} sans place (départ complet).` : '.') + (g.mixed ? ` ${g.mixed} sur une cible d’une autre distance ou d’un autre blason.` : ''), g.unplaced.length ? 'bad' : 'ok');
      };
      if (mode === 'all') confirmBox('Générer toutes les cibles ?', `Toutes les places du ${esc(sesLabel(ses))} sont effacées puis recalculées.`, 'Générer', () => { S.modal = null; run(false); });
      else run(false);
      return;
    }
    if (ds.pick) { const id = +ds.pick; S.place.pick = S.place.pick === id ? null : id; draw(); return; }
    if (ds.slot) {
      const t = +ds.slot; const l = ds.l;
      const occupant = S.data.entries.find((e) => e.session === S.place.session && e.target === t && e.letter === l);
      if (!S.place.pick) { if (occupant) { S.place.pick = occupant.id; draw(); } return; }
      if (occupant && occupant.id === S.place.pick) { S.place.pick = null; draw(); return; }
      if (!can('targets')) return toast('Lecture seule (droit « Participants (cibles) »).', 'bad');
      const id = S.place.pick;
      const r = await act(() => call('place', { id, session: S.place.session, target: t, letter: l }));
      if (r) { S.place.pick = null; draw(); const e = entry(id); toast(`${e.name} ${e.firstName} → ${String(t).padStart(2, '0')}${l}` + (r.place.swapped ? ' (échange)' : '')); }
      return;
    }
    switch (ds.act) {
      case 'close': S.modal = null; draw(); break;
      case 'menu': S.menuOpen = !S.menuOpen; draw(); break;
      case 'confirmYes': if (S.modal && S.modal.onYes) S.modal.onYes(); break;
      case 'newEntry': entryModal(null); break;
      case 'newStaff': staffModal(null); break;
      case 'editSel': editSelected(); break;
      case 'delSel': deleteSelected(); break;
      case 'saveEntry': saveEntry(false); break;
      case 'saveEntryNew': saveEntry(true); break;
      case 'saveStaff': {
        readModal();
        const r = await act(() => call('saveStaff', { p: b64(S.modal.d) }), 'Enregistré.');
        if (r) { S.modal = null; S.sel = 'st' + r.staffId; draw(); }
        break;
      }
      case 'saveTour': {
        const r = await act(() => call('saveTournament', { p: b64(S.concours) }), 'Compétition enregistrée.');
        if (r) { S.concours = null; S.tours = null; draw(); }
        break;
      }
      case 'unplace': {
        const id = S.place.pick;
        const r = await act(() => call('place', { id, session: S.place.session, target: 0, letter: '' }), 'Archer retiré de sa cible.');
        if (r) { S.place.pick = null; draw(); }
        break;
      }
      case 'saveScores': saveScores(); break;
      case 'reloadTies': S.ties = null; draw(); break;
      case 'catsAll': S.rankOpt.categories = Array.from(root.querySelectorAll('[data-rcat]')).map((x) => x.dataset.rcat); draw(); break;
      case 'catsNone': S.rankOpt.categories = []; draw(); break;
      case 'rankShow': {
        const r = await act(() => call('ranking', { p: b64(rankParams()) }, { read: true }));
        if (r) { S.rank = r.ranking; draw(); }
        break;
      }
      case 'rankPdf': case 'rankCsv': {
        if (S.rankOpt.scope !== 'general' && !String(S.rankOpt.code).trim()) { toast('Indiquez le code de région ou de département.', 'bad'); break; }
        const url = (R.export || './export.php') + '?type=' + (ds.act === 'rankPdf' ? 'ranking-pdf' : 'ranking-csv') + '&p=' + b64(rankParams());
        window.open(url, '_blank', 'noopener');
        break;
      }
      default: break;
    }
  });
  root.addEventListener('dblclick', (ev) => {
    const tr = ev.target.closest('[data-entry],[data-staff]');
    if (!tr) return;
    if (tr.dataset.entry) { S.sel = 'en' + tr.dataset.entry; editSelected(); }
    if (tr.dataset.staff) { S.sel = 'st' + tr.dataset.staff; editSelected(); }
  });
  root.addEventListener('input', (ev) => {
    const el = ev.target;
    if (el.id === 'ra-q') { S.q = el.value; const pos = el.selectionStart; draw(); const n = document.getElementById('ra-q'); if (n) { n.focus(); n.setSelectionRange(pos, pos); } return; }
    if (el.id === 'm-lookup') { lookup(el.value); return; }
    if (el.dataset.c && S.concours) { S.concours[el.dataset.c] = el.value; return; }
    if (el.dataset.cs && S.concours) { const s = S.concours.sessions[+el.dataset.cs]; s[el.dataset.k] = el.dataset.k === 'name' ? el.value : +el.value; return; }
    if (el.id === 'ra-rcode') { S.rankOpt.code = el.value; return; }
    if (el.id === 'ra-rtop') { S.rankOpt.top = el.value; return; }
    if (el.classList.contains('sc')) {
      // live total of the archer
      const id = el.dataset.en;
      let tot = 0;
      root.querySelectorAll(`input.sc[data-en="${id}"][data-k="s"]`).forEach((x) => { tot += parseInt(x.value, 10) || 0; });
      const b = root.querySelector(`[data-total="${id}"]`);
      if (b) b.textContent = tot;
    }
  });
  root.addEventListener('change', (ev) => {
    const el = ev.target;
    if (el.id === 'ra-ses') { S.session = +el.value; draw(); return; }
    if (el.id === 'ra-pses') { S.place.session = +el.value; S.place.pick = null; draw(); return; }
    if (el.id === 'ra-sses') { S.score.session = +el.value; S.score.target = 0; draw(); return; }
    if (el.id === 'ra-sc-target') { goTarget(el.value); return; }
    if (el.name === 'ra-scope') { S.rankOpt.scope = el.value; draw(); return; }
    if (el.dataset.rses) { const n = +el.dataset.rses; const a = S.rankOpt.sessions; el.checked ? a.push(n) : a.splice(a.indexOf(n), 1); return; }
    if (el.dataset.rcat) { const v = el.dataset.rcat; const a = S.rankOpt.categories; el.checked ? a.push(v) : a.splice(a.indexOf(v), 1); return; }
    if (el.id === 'ra-rzero') { S.rankOpt.withZero = el.checked; return; }
    if (el.id === 'ra-roff') { S.rankOpt.offEvent = el.checked; return; }
    if (S.modal && S.modal.kind === 'entry' && (el.dataset.f === 'division' || el.dataset.f === 'cls' || el.name === 'm-sex' || el.dataset.f === 'dob')) {
      readModal();
      const d = S.modal.d;
      if (el.dataset.f !== 'cls' && !classesFor(d).some((c) => c.id === d.cls)) d.cls = classByAge(d);
      if (el.dataset.f === 'dob' && !d.cls) d.cls = classByAge(d);
      d.face = 0;
      S.modal.focus = el.id || null;
      draw();
    }
  });
  function goTarget(v) {
    const ses = sessions().find((s) => s.order === S.score.session);
    const t = parseInt(v, 10);
    if (!ses || !t || t < ses.first || t > ses.first + ses.targets - 1) { toast('Cible hors du départ.', 'bad'); return; }
    S.score.target = t;
    S.score.focus = 'sc-0-0-s';
    draw();
  }
  root.addEventListener('keydown', (ev) => {
    const el = ev.target;
    if (ev.key === 'Enter' && el.id === 'ra-sc-target') { ev.preventDefault(); goTarget(el.value); return; }
    if (ev.key === 'Enter' && el.classList && el.classList.contains('sc')) {
      ev.preventDefault();
      const all = Array.from(root.querySelectorAll('input.sc'));
      const i = all.indexOf(el);
      if (i < all.length - 1) { all[i + 1].focus(); all[i + 1].select(); } else saveScores();
      return;
    }
    if (ev.key === 'Enter' && el.id === 'm-lookup' && S.modal && S.modal.results.length) { ev.preventDefault(); fillFromLicence(S.modal.results[0]); return; }
    if (ev.key === 'Enter' && (el.dataset.entry || el.dataset.staff)) { ev.preventDefault(); S.sel = (el.dataset.entry ? 'en' + el.dataset.entry : 'st' + el.dataset.staff); editSelected(); }
  });
  document.addEventListener('keydown', (ev) => {
    if (!S.data) return;
    if (ev.key === 'F10' || (ev.key === 'Escape' && S.modal)) { if (S.modal) { ev.preventDefault(); S.modal = null; draw(); } return; }
    if (S.modal) return;
    if (ev.key === 'F4') { ev.preventDefault(); newItem(); }
    else if (ev.key === 'F5' && (S.view === 'entries' || S.view === 'jury')) { ev.preventDefault(); editSelected(); }
    else if (ev.key === 'F6' && (S.view === 'entries' || S.view === 'jury')) { ev.preventDefault(); deleteSelected(); }
  });

  // ── Start ───────────────────────────────────────────────────────────────
  async function noTournament() {
    let list = [];
    try { list = (await call('tournaments', {}, { read: true })).tournaments; } catch (e) { /* shown empty */ }
    root.innerHTML = `<div class="ra-head"><h2>Result’Anseo</h2><span class="ra-muted">Concours</span></div>
      <div class="ra-card"><div class="ra-bar"><b style="margin-right:auto">Ouvrez une compétition</b><a class="ra-btn" href="${esc(ianseo('Tournament/index.php?New='))}">Nouveau</a></div>
      <div class="ra-scroll"><table class="ra-table"><thead><tr><th>Code</th><th>Titre</th><th>Lieu</th><th>Date</th><th>Type</th><th></th></tr></thead><tbody>
      ${list.map((x) => `<tr><td class="mono">${esc(x.code)}</td><td>${esc(x.name)}</td><td>${esc(x.where)}</td><td class="num">${fmtDate(x.from)}</td><td>${esc(String(x.type || '').replace(/^Type_/, '').replace(/_/g, ' '))}</td><td><a class="ra-btn ghost sm" href="${esc(openTour(x.id))}">Ouvrir</a></td></tr>`).join('') || '<tr><td colspan="6" class="ra-muted">Aucune compétition.</td></tr>'}</tbody></table></div></div>`;
  }
  async function load() {
    if (!R.hasTournament) { noTournament(); return; }
    try { await call('state', {}, { read: true }); draw(); } catch (e) {
      if (e.data && e.data.noTournament) noTournament(); else fail(e.message, true);
    }
  }
  load();
})();
