/* Records — simple UI over Ianseo's native records tables.
   Words shown to users: "liste de records", "record", "détenteur", "suivre
   pour ce concours", "records battus". Never RtTournament / RecAreas / snapshot. */
(function () {
  'use strict';
  var CFG = window.REC || {};
  var root = document.getElementById('rec-app');
  var st = { tab: CFG.tournament ? 'concours' : 'listes', d: null, loading: true, list: null, q: '', modal: null, toast: '', busy: false, broken: null, selected: null };

  // ── Helpers ─────────────────────────────────────────────────────────────
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>'"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[c]; }); }
  function api(action, params) {
    var q = new URLSearchParams(params || {}); q.set('action', action); q.set('token', CFG.token);
    return fetch(CFG.api + '?' + q.toString(), { credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, message: 'Ianseo ne répond pas. Vérifiez la connexion puis réessayez.' }; });
  }
  function norm(s) { return String(s || '').toLocaleLowerCase('fr').normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function fmtDate(s) {
    if (!s || /^0000/.test(s)) return '';
    var d = new Date(s + 'T12:00:00');
    return isNaN(d) ? s : d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });
  }
  function toast(msg) { st.toast = msg; render(); setTimeout(function () { if (st.toast === msg) { st.toast = ''; render(); } }, 3500); }
  function download(name, text, type) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + text], { type: (type || 'text/csv') + ';charset=utf-8' }));
    a.download = name; document.body.appendChild(a); a.click(); a.remove();
  }
  function nb(n, word) { n = +n || 0; return n + ' ' + word + (n > 1 ? 's' : ''); }
  function codeFrom(name) {
    return norm(name).toUpperCase().replace(/[^A-Z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 20) || 'LISTE';
  }
  function areaName(code) {
    var a = (st.d.areas || []).filter(function (x) { return x.code === code; })[0];
    return a ? a.name : code;
  }
  function recordsOf(code) { return (st.d.globalRecords || []).filter(function (r) { return r.recordCode === code; }); }

  function load() {
    return api('dashboard').then(function (res) {
      st.loading = false;
      if (!res.ok) { st.error = res.message; render(); return; }
      st.d = res.data;
      if (st.selected === null) st.selected = (st.d.areas || []).filter(function (a) { return +a.tournamentRecordsCount > 0; }).map(function (a) { return a.code; });
      if (st.broken === null && (st.d.brokenDetailed || []).length) st.broken = st.d.brokenDetailed;
      render();
    });
  }

  // ── Import format (same canonical fields as the former module) ───────────
  var FIELDS = ['recordCode', 'recordLabel', 'category', 'categoryName', 'total', 'maxScore', 'tieBreaker', 'holderName', 'holderClubOrCountry', 'place', 'date', 'isTeam', 'isMixed', 'isPara'];
  function splitCsvLine(line, sep) {
    var out = [], cur = '', q = false;
    for (var i = 0; i < line.length; i++) {
      var c = line[i];
      if (c === '"' && q && line[i + 1] === '"') { cur += '"'; i++; } else if (c === '"') q = !q;
      else if (c === sep && !q) { out.push(cur); cur = ''; } else cur += c;
    }
    out.push(cur);
    return out.map(function (v) { return v.trim(); });
  }
  function parseImport(text) {
    var raw = String(text || '').replace(/^﻿/, '').trim();
    if (!raw) return [];
    if (raw[0] === '[' || raw[0] === '{') {
      var j = JSON.parse(raw);
      return Array.isArray(j) ? j : (Array.isArray(j.records) ? j.records : [j]);
    }
    var lines = raw.split(/\r?\n/).filter(function (l) { return l.trim(); });
    var sep = [';', ',', '\t'].sort(function (a, b) { return splitCsvLine(lines[0], b).length - splitCsvLine(lines[0], a).length; })[0];
    var head = splitCsvLine(lines[0], sep);
    return lines.slice(1).map(function (l) {
      var v = splitCsvLine(l, sep), row = {};
      head.forEach(function (h, i) { row[h] = v[i] == null ? '' : v[i]; });
      return row;
    });
  }
  function pick(row, keys) { for (var i = 0; i < keys.length; i++) { if (row[keys[i]] != null && String(row[keys[i]]).trim() !== '') return String(row[keys[i]]).trim(); } return ''; }
  function num(v) { var n = parseInt(String(v == null ? '0' : v).replace(',', '.'), 10); return isFinite(n) ? n : 0; }
  function bool(v) { return ['1', 'true', 'yes', 'y', 'oui', 'o'].indexOf(String(v == null ? '' : v).trim().toLowerCase()) !== -1 ? 1 : 0; }
  function date(v) {
    var s = String(v || '').trim(), m;
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
    if ((m = s.match(/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/))) return m[3] + '-' + m[2].padStart(2, '0') + '-' + m[1].padStart(2, '0');
    return '0000-00-00';
  }
  /** Row ready for the server (same shape as the former normalizeRecordRow). */
  function normalize(row, defaultCode) {
    var category = pick(row, ['category', 'eventCode', 'class', 'event', 'recordCategory', 'RtRecCategory']).toUpperCase();
    var club = pick(row, ['holderClubOrCountry', 'noc', 'NOC', 'countryCode', 'clubCode']);
    return {
      recordCode: (pick(row, ['recordCode', 'code', 'areaCode', 'RtRecCode']) || defaultCode || '').toUpperCase(),
      category: category, categoryName: pick(row, ['categoryName', 'eventName']) || category,
      distance: pick(row, ['recordLabel', 'label', 'distance', 'RtRecDistance']),
      total: num(pick(row, ['total', 'score', 'record', 'RtRecTotal'])),
      xNine: num(pick(row, ['tieBreaker', 'xNine', 'x10', 'x'])), maxScore: num(row.maxScore),
      archer: pick(row, ['holderName', 'archer', 'athlete', 'name']), noc: club,
      eventNoc: pick(row, ['holderLabel', 'eventNoc', 'clubName', 'countryName']) || club,
      place: pick(row, ['place', 'location']), date: date(pick(row, ['date', 'recordDate'])),
      team: bool(row.isTeam != null ? row.isTeam : row.team), para: bool(row.isPara != null ? row.isPara : row.para),
      double: bool(row.isMixed != null ? row.isMixed : row.isDouble), phase: 1, subphase: 0, meters: 0, components: 1
    };
  }
  function toCsv(records) {
    var line = function (vals) { return vals.map(function (v) { v = String(v == null ? '' : v); return /[;"\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }).join(';'); };
    return [line(FIELDS)].concat(records.map(function (r) {
      return line([r.recordCode, r.recordLabel, r.category, r.categoryName, r.total, r.maxScore, r.tieBreaker, r.holderName, r.holderClubOrCountry, r.place, /^0000/.test(r.date) ? '' : r.date, r.isTeam, r.isMixed, r.isPara]);
    })).join('\r\n');
  }

  // ── Rendering ───────────────────────────────────────────────────────────
  function render() {
    var h = '<header class="rc-head"><div><h2>Records</h2><p>Vos listes de records, et les records battus pendant la compétition.</p></div>' +
      (CFG.tournament ? '<span class="rc-chip">' + esc(CFG.tournament.name) + '</span>' : '') + '</header>';
    h += '<nav class="rc-tabs" role="tablist">' +
      tab('concours', '🏆 Ce concours') + tab('listes', '📚 Mes listes de records') + '</nav>';
    if (!CFG.canWrite) h += '<div class="rc-note">Vous pouvez consulter les records, mais pas les modifier avec ce poste.</div>';
    if (st.error) h += '<div class="rc-note bad">' + esc(st.error) + '</div>';
    if (st.loading) h += '<div class="rc-empty">Chargement…</div>';
    else if (st.d) h += st.tab === 'concours' ? renderConcours() : (st.list ? renderList() : renderLists());
    h += '<p class="rc-foot">Records ' + esc(CFG.version) + ' · module Compet+ Store</p>';
    if (st.modal) h += renderModal();
    if (st.toast) h += '<div class="rc-toast" role="status">' + esc(st.toast) + '</div>';
    var focusQ = document.activeElement && document.activeElement.getAttribute('data-f') === 'q';
    root.innerHTML = h;
    if (focusQ) { var i = root.querySelector('[data-f="q"]'); if (i) { i.focus(); i.setSelectionRange(i.value.length, i.value.length); } }
  }
  function tab(id, label) {
    return '<button type="button" role="tab" aria-selected="' + (st.tab === id) + '" data-tab="' + id + '">' + label + '</button>';
  }

  // Tab 1 — this competition
  function renderConcours() {
    if (!CFG.tournament) {
      return '<div class="rc-empty big"><div class="rc-ic">🏹</div><b>Aucune compétition ouverte</b><p>Ouvrez une compétition dans Ianseo pour suivre ses records. Vous pouvez déjà préparer vos listes dans « Mes listes de records ».</p></div>';
    }
    var areas = (st.d.areas || []).filter(function (a) { return +a.globalRecordsCount > 0; });
    var h = '<section class="rc-card"><h3>1. Quels records suivre pour ce concours ?</h3>';
    if (!areas.length) {
      h += '<p class="rc-muted">Vous n’avez encore aucune liste de records. Créez-en une dans « Mes listes de records », ou importez un fichier.</p>' +
        '<button type="button" class="rc-btn" data-tab="listes">Préparer mes listes</button>';
    } else {
      h += '<p class="rc-muted">Cochez les listes à comparer aux scores. Ianseo les utilisera aussi dans ses impressions de records.</p><div class="rc-toggles">' +
        areas.map(function (a) {
          var on = st.selected.indexOf(a.code) !== -1;
          return '<label class="rc-toggle' + (on ? ' on' : '') + '"><input type="checkbox" data-sel="' + esc(a.code) + '"' + (on ? ' checked' : '') + (CFG.canWrite ? '' : ' disabled') + '>' +
            '<span><b>' + esc(a.name) + '</b><small>' + nb(a.globalRecordsCount, 'record') + (+a.tournamentRecordsCount ? ' · suivie' : '') + '</small></span></label>';
        }).join('') + '</div>' +
        (CFG.canWrite ? '<div class="rc-actions"><button type="button" class="rc-btn" data-a="sync"' + (st.busy ? ' disabled' : '') + '>Enregistrer ce choix</button>' +
          '<span class="rc-muted small">Vous avez modifié une liste depuis ? Enregistrez à nouveau pour reprendre ses derniers records.</span></div>' : '');
    }
    h += '</section>';

    var followed = (st.d.records || []).length;
    h += '<section class="rc-card"><h3>2. Records battus</h3>';
    if (!followed) {
      h += '<p class="rc-muted">Choisissez d’abord au moins une liste à suivre (étape 1).</p>';
    } else {
      h += '<p class="rc-muted">' + nb(followed, 'record') + ' suivi' + (followed > 1 ? 's' : '') + '. Lancez la recherche quand des scores ont été saisis : les scores de qualification sont comparés aux records.</p>' +
        (CFG.canWrite ? '<div class="rc-actions"><button type="button" class="rc-btn big" data-a="check"' + (st.busy ? ' disabled' : '') + '>Rechercher les records battus</button></div>' : '');
      if (st.broken) {
        if (!st.broken.length) h += '<div class="rc-empty">Aucun record battu pour l’instant.</div>';
        else {
          h += '<div class="rc-party">🎉 ' + st.broken.length + ' record' + (st.broken.length > 1 ? 's' : '') + ' battu' + (st.broken.length > 1 ? 's' : '') + ' !</div><div class="rc-broken">' +
            st.broken.map(function (b) {
              return '<article class="rc-trophy"><span class="rc-trophy-ic" aria-hidden="true">🏆</span><div><b>' + esc((b.firstName || '') + ' ' + (b.lastName || '')) + '</b>' +
                '<small>' + esc(b.club || '') + '</small><p>' + esc(b.categoryName || b.category) + (b.recordLabel ? ' · ' + esc(b.recordLabel) : '') + ' — ' + esc(b.areaName) + '</p></div>' +
                '<div class="rc-score"><b>' + esc(b.newTotal) + '</b><small>ancien record ' + esc(b.previousTotal) + '</small></div></article>';
            }).join('') + '</div>' +
            (CFG.canWrite ? '<div class="rc-actions"><button type="button" class="rc-btn ghost" data-a="askPromote">Mettre à jour mes listes avec ces nouveaux records</button></div>' : '');
        }
      }
    }
    return h + '</section>';
  }

  // Tab 2 — all lists
  function renderLists() {
    var areas = st.d.areas || [];
    var h = '<div class="rc-grid">' + areas.map(function (a) {
      return '<button type="button" class="rc-list-card" data-open="' + esc(a.code) + '"><span class="rc-ic">📚</span><b>' + esc(a.name) + '</b>' +
        '<small>' + nb(a.globalRecordsCount, 'record') + '</small>' + (+a.tournamentRecordsCount ? '<em>Suivie pour ce concours</em>' : '') + '</button>';
    }).join('');
    if (CFG.canWrite) h += '<button type="button" class="rc-list-card new" data-a="newList"><span class="rc-ic">＋</span><b>Nouvelle liste</b><small>Ex. : Records du club, Records régionaux…</small></button>';
    h += '</div>';
    if (!areas.length) h += '<p class="rc-muted center">Commencez par créer une liste, puis ajoutez des records à la main ou importez un fichier.</p>';
    return h;
  }

  // One list
  function renderList() {
    var code = st.list, recs = recordsOf(code), q = norm(st.q);
    var shown = recs.filter(function (r) { return !q || norm([r.category, r.categoryName, r.recordLabel, r.holderName, r.holderClubOrCountry, r.place].join(' ')).indexOf(q) !== -1; });
    var h = '<div class="rc-list-head"><button type="button" class="rc-link" data-a="back">← Mes listes</button>' +
      '<h3>' + esc(areaName(code)) + ' <small>' + nb(recs.length, 'record') + '</small></h3><div class="rc-actions tight">' +
      (CFG.canWrite ? '<button type="button" class="rc-btn" data-a="addRecord">Ajouter un record</button><button type="button" class="rc-btn ghost" data-a="import">Importer un fichier</button>' : '') +
      '<button type="button" class="rc-btn ghost" data-a="export"' + (recs.length ? '' : ' disabled') + '>Télécharger</button>' +
      (CFG.canWrite ? '<button type="button" class="rc-btn ghost" data-a="renameList">Renommer</button><button type="button" class="rc-btn danger" data-a="askDeleteList">Supprimer la liste</button>' : '') + '</div></div>';
    if (!recs.length) return h + '<div class="rc-empty big"><div class="rc-ic">📝</div><b>Cette liste est vide</b><p>Ajoutez un record à la main ou importez un fichier (modèle fourni).</p></div>';
    h += '<input class="rc-search" type="search" data-f="q" placeholder="Chercher une catégorie, un archer, un club…" value="' + esc(st.q) + '">';
    h += '<div class="rc-table"><table><thead><tr><th>Catégorie</th><th>Épreuve</th><th class="num">Score</th><th>Détenteur</th><th>Date et lieu</th><th></th></tr></thead><tbody>' +
      shown.map(function (r) {
        var i = recs.indexOf(r);
        return '<tr><td><b>' + esc(r.categoryName || r.category) + '</b>' + (r.categoryName && r.categoryName !== r.category ? '<small>' + esc(r.category) + '</small>' : '') +
          (+r.isTeam ? '<small>Équipe</small>' : '') + (+r.isPara ? '<small>Para</small>' : '') + '</td>' +
          '<td>' + esc(r.recordLabel) + '</td><td class="num"><b>' + esc(r.total) + '</b>' + (+r.maxScore ? '<small>/ ' + esc(r.maxScore) + '</small>' : '') + '</td>' +
          '<td>' + esc(r.holderName || '—') + '<small>' + esc(r.holderClubOrCountry || '') + '</small></td>' +
          '<td>' + esc(fmtDate(r.date)) + '<small>' + esc(r.place || '') + '</small></td>' +
          '<td class="row-actions">' + (CFG.canWrite ? '<button type="button" class="rc-icon" data-edit="' + i + '" title="Modifier" aria-label="Modifier">✏️</button><button type="button" class="rc-icon" data-del="' + i + '" title="Supprimer" aria-label="Supprimer">🗑️</button>' : '') + '</td></tr>';
      }).join('') + '</tbody></table></div>' +
      (shown.length ? '' : '<p class="rc-muted center">Aucun record ne correspond.</p>');
    return h;
  }

  // ── Modals ──────────────────────────────────────────────────────────────
  function renderModal() {
    var m = st.modal, b = '';
    if (m.type === 'list') {
      b = '<h3>' + (m.code ? 'Renommer la liste' : 'Nouvelle liste de records') + '</h3>' +
        field('Nom de la liste', '<input data-m="name" maxlength="50" placeholder="Ex. : Records du club" value="' + esc(m.name || '') + '">') +
        (m.code ? '' : field('Code court', '<input data-m="code" maxlength="20" value="' + esc(m.codeDraft || '') + '">', 'Utilisé par Ianseo dans les impressions. Proposé à partir du nom.')) +
        actions('saveList', m.code ? 'Enregistrer' : 'Créer la liste');
    } else if (m.type === 'record') {
      var r = m.record;
      b = '<h3>' + (m.original ? 'Modifier le record' : 'Ajouter un record') + '</h3><div class="rc-form">' +
        field('Code de la catégorie', '<input data-r="category" maxlength="8" placeholder="Ex. : S1HCL" value="' + esc(r.category) + '">', 'Le même code que l’épreuve dans Ianseo.') +
        field('Nom de la catégorie', '<input data-r="categoryName" maxlength="50" placeholder="Ex. : Senior 1 Homme Classique" value="' + esc(r.categoryName) + '">') +
        field('Épreuve', '<input data-r="recordLabel" maxlength="50" placeholder="Ex. : 2×18 m" value="' + esc(r.recordLabel) + '">') +
        field('Score', '<input data-r="total" type="number" min="1" value="' + esc(r.total || '') + '">') +
        field('Nombre de 10 (départage)', '<input data-r="tieBreaker" type="number" min="0" value="' + esc(r.tieBreaker || '') + '">', 'Facultatif.') +
        field('Score maximum', '<input data-r="maxScore" type="number" min="0" value="' + esc(r.maxScore || '') + '">', 'Facultatif, ex. 600.') +
        field('Détenteur', '<input data-r="holderName" maxlength="120" placeholder="Prénom NOM" value="' + esc(r.holderName) + '">') +
        field('Club', '<input data-r="holderClubOrCountry" maxlength="20" value="' + esc(r.holderClubOrCountry) + '">') +
        field('Lieu', '<input data-r="place" maxlength="60" value="' + esc(r.place) + '">') +
        field('Date', '<input data-r="date" type="date" value="' + esc(/^0000/.test(r.date || '') ? '' : (r.date || '')) + '">') +
        '</div><div class="rc-checks"><label><input type="checkbox" data-r="isTeam"' + (+r.isTeam ? ' checked' : '') + '> Record par équipe</label>' +
        '<label><input type="checkbox" data-r="isPara"' + (+r.isPara ? ' checked' : '') + '> Para-tir à l’arc</label></div>' + actions('saveRecord', 'Enregistrer');
    } else if (m.type === 'import') {
      b = '<h3>Importer des records dans « ' + esc(areaName(st.list)) + ' »</h3>' +
        '<p class="rc-muted">Fichier CSV (Excel : « Enregistrer sous ▸ CSV ») ou JSON. <button type="button" class="rc-link" data-a="template">Télécharger le modèle</button></p>' +
        '<input type="file" accept=".csv,.json,text/csv,application/json" data-m="file" class="rc-file">';
      if (m.preview) {
        var p = m.preview;
        b += '<div class="rc-preview"><b>' + p.valid.length + ' record' + (p.valid.length > 1 ? 's' : '') + ' prêt' + (p.valid.length > 1 ? 's' : '') + ' à importer</b>' +
          (p.other ? '<p>' + p.other + ' d’entre eux vont dans d’autres listes (colonne recordCode du fichier).</p>' : '') +
          (p.invalid.length ? '<p class="rc-warn">' + p.invalid.length + ' ligne' + (p.invalid.length > 1 ? 's' : '') + ' ignorée' + (p.invalid.length > 1 ? 's' : '') + ' (catégorie, épreuve ou score manquant) : lignes ' + esc(p.invalid.slice(0, 12).join(', ')) + (p.invalid.length > 12 ? '…' : '') + '</p>' : '') +
          (p.valid.length ? '<ul>' + p.valid.slice(0, 4).map(function (v) { return '<li>' + esc(v.categoryName) + ' · ' + esc(v.distance) + ' · <b>' + v.total + '</b> · ' + esc(v.archer) + '</li>'; }).join('') + (p.valid.length > 4 ? '<li>…</li>' : '') + '</ul>' : '') + '</div>';
        if (m.progress != null) b += '<div class="rc-track"><span style="width:' + m.progress + '%"></span></div>';
      }
      b += actions('doImport', 'Importer', !(m.preview && m.preview.valid.length) || m.progress != null);
    } else if (m.type === 'confirm') {
      b = '<h3>' + esc(m.title) + '</h3><p>' + esc(m.text) + '</p>' + actions(m.action, m.ok, false, true);
    }
    return '<div class="rc-overlay" data-close="1"><div class="rc-modal" role="dialog" aria-modal="true">' +
      '<button type="button" class="rc-x" data-close="1" aria-label="Fermer">×</button>' + b +
      (m.error ? '<p class="rc-error">' + esc(m.error) + '</p>' : '') + '</div></div>';
  }
  function field(label, input, hint) { return '<label class="rc-field"><span>' + label + '</span>' + input + (hint ? '<small>' + hint + '</small>' : '') + '</label>'; }
  function actions(action, label, disabled, danger) {
    return '<div class="rc-actions end"><button type="button" class="rc-btn ghost" data-close="1">Annuler</button>' +
      '<button type="button" class="rc-btn' + (danger ? ' danger' : '') + '" data-a="' + action + '"' + (disabled || st.busy ? ' disabled' : '') + '>' + label + '</button></div>';
  }

  // ── Actions ─────────────────────────────────────────────────────────────
  function run(action, params, done) {
    st.busy = true; render();
    return api(action, params).then(function (res) {
      st.busy = false;
      if (!res.ok) { if (st.modal) st.modal.error = res.message; else st.error = res.message; render(); return null; }
      st.error = '';
      return load().then(function () { if (done) done(res.data); return res.data; });
    });
  }
  function emptyRecord() { return { category: '', categoryName: '', recordLabel: '', total: '', tieBreaker: '', maxScore: '', holderName: '', holderClubOrCountry: '', place: '', date: '', isTeam: 0, isPara: 0 }; }
  function readRecordForm() {
    var r = Object.assign({}, st.modal.record);
    root.querySelectorAll('[data-r]').forEach(function (i) { r[i.getAttribute('data-r')] = i.type === 'checkbox' ? (i.checked ? 1 : 0) : i.value; });
    return r;
  }

  var handlers = {
    sync: function () {
      run('syncAreas', { codes: JSON.stringify(st.selected) }, function (d) {
        toast(st.selected.length ? nb(d.copiedRecords, 'record') + ' suivi' + (d.copiedRecords > 1 ? 's' : '') + ' pour ce concours.' : 'Plus aucun record suivi pour ce concours.');
      });
    },
    check: function () { run('checkBroken', {}, function () { st.broken = st.d.brokenDetailed || []; }); },
    askPromote: function () {
      st.modal = { type: 'confirm', title: 'Mettre à jour mes listes ?', action: 'promote', ok: 'Mettre à jour',
        text: 'Les nouveaux records remplaceront les anciens dans vos listes (détenteur, score, date). Les prochains concours partiront de ces nouveaux records.' };
      render();
    },
    promote: function () { run('promote', {}, function (d) { st.modal = null; toast(d.updatedRecords + ' record' + (d.updatedRecords > 1 ? 's' : '') + ' mis à jour dans vos listes.'); }); },
    newList: function () { st.modal = { type: 'list', name: '', codeDraft: '' }; render(); },
    renameList: function () { st.modal = { type: 'list', code: st.list, name: areaName(st.list) }; render(); },
    saveList: function () {
      var m = st.modal, name = (m.name || '').trim(), code = m.code || (m.codeDraft || codeFrom(name)).toUpperCase();
      if (name.length < 2) { m.error = 'Donnez un nom à la liste.'; render(); return; }
      if (!m.code && (st.d.areas || []).some(function (a) { return a.code === code; })) { m.error = 'Ce code est déjà utilisé par une autre liste.'; render(); return; }
      run('saveArea', { code: code, name: name }, function () { st.modal = null; st.list = code; st.tab = 'listes'; toast('Liste enregistrée.'); });
    },
    askDeleteList: function () {
      var n = recordsOf(st.list).length;
      st.modal = { type: 'confirm', title: 'Supprimer « ' + areaName(st.list) + ' » ?', action: 'deleteList', ok: 'Supprimer définitivement',
        text: 'La liste et ' + (n > 1 ? 'ses ' : 'son ') + nb(n, 'record') + (n > 1 ? ' seront supprimés' : ' sera supprimé') + ', y compris pour les concours qui la suivent. Pensez à la télécharger avant si vous voulez la garder.' };
      render();
    },
    deleteList: function () { run('deleteArea', { code: st.list }, function () { st.modal = null; st.list = null; toast('Liste supprimée.'); }); },
    back: function () { st.list = null; st.q = ''; render(); },
    addRecord: function () { st.modal = { type: 'record', record: emptyRecord() }; render(); },
    saveRecord: function () {
      var r = readRecordForm();
      if (!r.category.trim() || !r.recordLabel.trim() || !(+r.total > 0)) { st.modal.record = r; st.modal.error = 'Renseignez au moins la catégorie, l’épreuve et le score.'; render(); return; }
      var row = normalize({ recordCode: st.list, category: r.category, categoryName: r.categoryName, recordLabel: r.recordLabel, total: r.total, tieBreaker: r.tieBreaker,
        maxScore: r.maxScore, holderName: r.holderName, holderClubOrCountry: r.holderClubOrCountry, place: r.place, date: r.date, isTeam: r.isTeam, isPara: r.isPara }, st.list);
      run('saveRecord', { original: JSON.stringify(st.modal.original || {}), record: JSON.stringify(row) }, function () { st.modal = null; toast('Record enregistré.'); });
    },
    import: function () { st.modal = { type: 'import' }; render(); },
    template: function () {
      download('modele-records.csv', FIELDS.join(';') + '\r\n' + [st.list, '2x18m', 'S1HCL', 'Senior 1 Homme Classique', '578', '600', '32', 'DUPONT Jean', '1300001', 'Aix-en-Provence', '2026-01-18', '0', '0', '0'].join(';') + '\r\n');
    },
    doImport: function () {
      var rows = st.modal.preview.valid.slice(), total = rows.length, sent = 0, batch = 10;
      st.modal.progress = 0; render();
      (function next() {
        if (!rows.length) { st.modal = null; load().then(function () { toast(nb(total, 'record') + ' importé' + (total > 1 ? 's' : '') + '.'); }); return; }
        var chunk = rows.splice(0, batch);
        api('import', { code: st.list, name: areaName(st.list), rows: JSON.stringify(chunk) }).then(function (res) {
          if (!res.ok) { st.modal.error = res.message; st.modal.progress = null; render(); return; }
          sent += chunk.length; st.modal.progress = Math.round(sent * 100 / total); render(); next();
        });
      })();
    },
    export: function () { download(st.list.toLowerCase() + '-records.csv', toCsv(recordsOf(st.list))); },
    deleteRecord: function () {
      var r = st.modal.record;
      run('deleteRecord', { record: JSON.stringify(r) }, function () { st.modal = null; toast('Record supprimé.'); });
    }
  };

  root.addEventListener('click', function (e) {
    var t;
    if ((t = e.target.closest('[data-tab]'))) { st.tab = t.getAttribute('data-tab'); st.list = null; render(); return; }
    if ((t = e.target.closest('[data-open]'))) { st.list = t.getAttribute('data-open'); st.q = ''; render(); return; }
    if ((t = e.target.closest('[data-edit]'))) {
      var r = recordsOf(st.list)[+t.getAttribute('data-edit')];
      st.modal = { type: 'record', original: r, record: Object.assign({}, r) }; render(); return;
    }
    if ((t = e.target.closest('[data-del]'))) {
      var d = recordsOf(st.list)[+t.getAttribute('data-del')];
      st.modal = { type: 'confirm', title: 'Supprimer ce record ?', action: 'deleteRecord', ok: 'Supprimer', record: d,
        text: (d.categoryName || d.category) + ' · ' + d.recordLabel + ' · ' + d.total + (d.holderName ? ' (' + d.holderName + ')' : '') };
      render(); return;
    }
    if ((t = e.target.closest('[data-a]')) && handlers[t.getAttribute('data-a')]) { handlers[t.getAttribute('data-a')](); return; }
    if ((t = e.target.closest('[data-close]')) && (t === e.target || t.tagName === 'BUTTON')) { st.modal = null; render(); }
  });
  root.addEventListener('change', function (e) {
    var sel = e.target.getAttribute('data-sel');
    if (sel) {
      st.selected = e.target.checked ? st.selected.concat([sel]) : st.selected.filter(function (c) { return c !== sel; });
      render(); return;
    }
    if (e.target.getAttribute('data-m') === 'file' && e.target.files[0]) {
      e.target.files[0].text().then(function (text) {
        try {
          var rows = parseImport(text), valid = [], invalid = [], other = 0;
          rows.forEach(function (row, i) {
            var n = normalize(row, st.list);
            if (!n.recordCode || !n.category || !n.distance || !(n.total > 0)) invalid.push(i + 2);
            else { valid.push(n); if (n.recordCode !== st.list) other++; }
          });
          st.modal.preview = { valid: valid, invalid: invalid, other: other }; st.modal.error = '';
        } catch (err) { st.modal.error = 'Fichier illisible : vérifiez qu’il s’agit bien d’un CSV ou d’un JSON.'; }
        render();
      });
    }
  });
  root.addEventListener('input', function (e) {
    var f = e.target.getAttribute('data-f'), m = e.target.getAttribute('data-m');
    if (f === 'q') { st.q = e.target.value; render(); }
    if (m === 'name' && st.modal) {
      st.modal.name = e.target.value;
      if (!st.modal.code && !st.modal.codeTouched) { st.modal.codeDraft = codeFrom(e.target.value); var c = root.querySelector('[data-m="code"]'); if (c) c.value = st.modal.codeDraft; }
    }
    if (m === 'code' && st.modal) { st.modal.codeDraft = e.target.value.toUpperCase(); st.modal.codeTouched = true; }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && st.modal) { st.modal = null; render(); } });

  render();
  load();
})();
