/* Archers étrangers — register of archers without an FFTA licence, written into the lookup table
   of their country; archers of the open competition with a generic licence (999999) converted in
   one go. Every write goes through api.php, which answers with the whole new state. */
(function () {
  'use strict';
  var CFG = window.ETRANGERS || {};
  var root = document.getElementById('ae-app');
  var S = null;          // last state
  var msg = null;        // {k: ok|bad|warn, t}
  var form = null;       // archer being added / edited, null when the form is closed
  var conv = {};         // id -> {on, ioc, licence} for the competition list
  var filter = { q: '', ioc: '' };
  var busy = false;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function b64(obj) { var s = unescape(encodeURIComponent(JSON.stringify(obj))); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function key(a) { return a.ioc + '|' + a.licence; }
  function cname(ioc) { return (S.countries && S.countries[ioc]) || ioc; }
  function fmtDate(d) { if (!d) return ''; var p = d.split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : d; }
  function canWrite() { return S && S.canWrite; }

  function api(action, params, payload) {
    var q = 'action=' + encodeURIComponent(action) + '&token=' + encodeURIComponent(CFG.token || '');
    Object.keys(params || {}).forEach(function (k) { q += '&' + k + '=' + encodeURIComponent(params[k]); });
    if (payload) q += '&p=' + b64(payload);
    busy = true;
    draw();
    return fetch(CFG.api + '?' + q, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { return { ok: false, message: 'Réponse illisible d’Ianseo (HTTP ' + r.status + ').' }; } }); })
      .catch(function () { return { ok: false, message: 'Ianseo ne répond pas : vérifiez la connexion.' }; })
      .then(function (d) {
        busy = false;
        if (d.ok && d.archers) { S = d; }
        msg = d.message || !d.ok ? { k: d.ok ? 'ok' : 'bad', t: d.message || 'Erreur.' } : msg;
        draw();
        return d;
      });
  }

  // ---------- pieces ----------
  function countryOptions(sel, withEmpty) {
    var seen = {}, h = withEmpty ? '<option value="">Pays…</option>' : '';
    var used = Object.keys(S.used || {}).sort();
    if (used.length) {
      h += '<optgroup label="Déjà utilisés">';
      used.forEach(function (c) { seen[c] = 1; h += '<option value="' + c + '"' + (c === sel ? ' selected' : '') + '>' + esc(c + ' — ' + cname(c)) + '</option>'; });
      h += '</optgroup><optgroup label="Autres pays">';
    }
    Object.keys(S.countries).forEach(function (c) { if (!seen[c]) { seen[c] = 1; h += '<option value="' + c + '"' + (c === sel ? ' selected' : '') + '>' + esc(c + ' — ' + S.countries[c]) + '</option>'; } });
    if (used.length) h += '</optgroup>';
    if (sel && !seen[sel]) h += '<option value="' + esc(sel) + '" selected>' + esc(sel) + '</option>';
    h += '<option value="*">Autre code pays…</option>';
    return h;
  }
  function officialNote(ioc) {
    if (!ioc || (S.official || []).indexOf(ioc) < 0) return '';
    return '<p class="ae-note warn">Ianseo sait télécharger une table officielle pour ' + esc(ioc) + '. La mise à jour des tables de consultation remplace tout le pays : le module remet ses archers à la prochaine ouverture de cette page.</p>';
  }

  function drawMessage() {
    var h = '';
    if (msg) h += '<div class="ae-msg ' + msg.k + '" role="status"><span>' + esc(msg.t) + '</span><button type="button" class="ae-x" data-act="closemsg" aria-label="Fermer">×</button></div>';
    if (S.restored) h += '<div class="ae-msg warn" role="status"><span>' + S.restored + ' archer(s) avaient disparu des tables d’Ianseo (mise à jour des tables de consultation) : ils y sont de nouveau.</span></div>';
    if (!S.canWrite) h += '<div class="ae-msg warn"><span>Lecture seule : votre compte Ianseo ne peut pas modifier les participants.</span></div>';
    return h;
  }

  function drawCompetition() {
    if (!S.tournament) {
      return '<section class="ae-card"><h2>Dans une compétition</h2><p class="ae-muted">Ouvrez une compétition dans Ianseo pour retrouver ses archers inscrits avec une licence générique (999999 ou vide) et les mettre dans la table de leur pays en un clic.</p></section>';
    }
    var todo = S.entries.filter(function (e) { return e.todo; });
    var ok = S.entries.filter(function (e) { return !e.todo; });
    var h = '<section class="ae-card"><div class="ae-head"><h2>Dans la compétition <small>' + esc(S.tournament.code) + ' · ' + esc(S.tournament.name) + '</small></h2></div>';
    if (!S.entries.length) {
      h += '<p class="ae-muted">Aucun archer avec une licence générique (999999 ou vide) ni de table de consultation étrangère.</p></section>';
      return h;
    }
    todo.forEach(function (e) {
      if (!conv[e.id]) conv[e.id] = { on: !!e.guess, ioc: e.guess || '', licence: e.placeholder ? '' : e.licence };
    });
    if (todo.length) {
      var nOn = todo.filter(function (e) { return conv[e.id] && conv[e.id].on; }).length;
      h += '<p class="ae-tight">Ces archers ont une licence générique (999999 ou vide), ou aucune table de consultation. Pour chacun : son pays, et sa licence s’il en a une (sinon le module donne un numéro unique). Ianseo garde le reste de leur fiche.</p>';
      h += '<div class="ae-tools"><label>Pays des archers cochés <select data-act="convall">' + countryOptions('', true) + '</select></label>'
        + '<span class="ae-grow"></span><button type="button" class="ae-btn" data-act="convert"' + (!nOn || !canWrite() || S.lockPart || busy ? ' disabled' : '') + '>Mettre ' + nOn + ' archer(s) dans la table de leur pays</button></div>';
      if (S.lockPart) h += '<p class="ae-note warn">Ianseo verrouille les participants : déverrouillez-les pour modifier ces archers.</p>';
      h += '<div class="ae-scroll"><table class="ae-table"><thead><tr><th class="c"><input type="checkbox" data-act="convtoggle" aria-label="Tout cocher"' + (nOn === todo.length ? ' checked' : '') + '></th><th>Archer</th><th>Club</th><th>Arme · cat.</th><th>Licence actuelle</th><th>Pays</th><th>Licence dans son pays</th></tr></thead><tbody>';
      todo.forEach(function (e) {
        var c = conv[e.id];
        h += '<tr><td class="c"><input type="checkbox" data-act="convon" data-id="' + e.id + '"' + (c.on ? ' checked' : '') + ' aria-label="Cocher ' + esc(e.family + ' ' + e.given) + '"></td>'
          + '<td><b>' + esc(e.family) + '</b> ' + esc(e.given) + '</td><td>' + esc(e.clubName || e.clubCode) + '</td><td>' + esc(e.div + ' ' + e.cls) + '</td>'
          + '<td><code>' + esc(e.licence || '—') + '</code> <span class="ae-pill">' + esc(e.ioc || 'vide') + '</span></td>'
          + '<td><select data-act="convioc" data-id="' + e.id + '">' + countryOptions(c.ioc, true) + '</select></td>'
          + '<td><input type="text" data-act="convlic" data-id="' + e.id + '" value="' + esc(c.licence) + '" placeholder="vide = numéro unique" maxlength="20" size="16"></td></tr>';
      });
      h += '</tbody></table></div>';
    }
    if (ok.length) {
      h += '<details class="ae-ok"' + (todo.length ? '' : ' open') + '><summary>' + ok.length + ' archer(s) déjà dans la table de leur pays</summary><ul>';
      ok.forEach(function (e) { h += '<li><b>' + esc(e.family) + '</b> ' + esc(e.given) + ' — <code>' + esc(e.licence) + '</code> <span class="ae-pill ok">' + esc(e.ioc) + '</span></li>'; });
      h += '</ul><p class="ae-small ae-muted">L’export FFTA écrit 999999 dans leur colonne licence et garde chacun d’eux.</p></details>';
    }
    return h + '</section>';
  }

  function drawForm() {
    var f = form, P = S.profiles || { divisions: [], classes: [] };
    var other = f.ioc === '*' || (f.ioc && !S.countries[f.ioc] && !(S.used || {})[f.ioc]);
    var h = '<section class="ae-card ae-form" aria-label="' + (f.key ? 'Modifier un archer' : 'Ajouter un archer') + '"><h2>' + (f.key ? 'Modifier ' + esc(f.family + ' ' + f.given) : 'Ajouter un archer') + '</h2><div class="ae-grid">';
    h += '<label>Pays <select data-f="iocsel">' + countryOptions(other ? '*' : f.ioc, true) + '</select></label>';
    if (other) h += '<label>Code pays (3 lettres) <input data-f="ioc" value="' + esc(f.ioc === '*' ? '' : f.ioc) + '" maxlength="3" size="4" placeholder="BEL"></label>';
    h += '<fieldset class="ae-wide"><legend>Licence</legend>'
      + '<label class="ae-radio"><input type="radio" name="ae-lic" value="gen" data-f="licmode"' + (f.mode === 'gen' ? ' checked' : '') + '> Numéro unique proposé par le module' + (f.key && f.generated ? ' (garde <code>' + esc(f.oldLicence) + '</code>)' : ' (' + esc((f.ioc && f.ioc !== '*' ? f.ioc : 'LUX') + '0001') + ', ' + esc((f.ioc && f.ioc !== '*' ? f.ioc : 'LUX') + '0002') + '…)') + '</label>'
      + '<label class="ae-radio"><input type="radio" name="ae-lic" value="real" data-f="licmode"' + (f.mode === 'real' ? ' checked' : '') + '> Sa licence dans son pays</label>'
      + (f.mode === 'real' ? '<input data-f="licence" value="' + esc(f.licence) + '" maxlength="20" placeholder="numéro de licence" aria-label="Numéro de licence">' : '')
      + '</fieldset>';
    h += '<label>Nom <input data-f="family" value="' + esc(f.family) + '" maxlength="60" autocomplete="off"></label>';
    h += '<label>Prénom <input data-f="given" value="' + esc(f.given) + '" maxlength="30" autocomplete="off"></label>';
    h += '<label>Sexe <select data-f="sex"><option value="0"' + (f.sex == 0 ? ' selected' : '') + '>Homme</option><option value="1"' + (f.sex == 1 ? ' selected' : '') + '>Femme</option></select></label>';
    h += '<label>Naissance <input type="date" data-f="dob" value="' + esc(f.dob) + '"></label>';
    h += '<label class="ae-wide2">Club <input data-f="clubName" value="' + esc(f.clubName) + '" maxlength="80" list="ae-clubs" placeholder="nom du club"></label>';
    h += '<label>Code club <input data-f="clubCode" value="' + esc(f.clubCode) + '" maxlength="10" size="10" placeholder="auto"></label>';
    if (P.divisions.length) {
      h += '<label>Arme <select data-f="div"><option value="">—</option>' + P.divisions.map(function (d) { return '<option value="' + esc(d.id) + '"' + (d.id === f.div ? ' selected' : '') + '>' + esc(d.id + ' — ' + d.name) + '</option>'; }).join('') + '</select></label>';
      h += '<label>Catégorie <select data-f="cls"><option value="">—</option>' + P.classes.filter(function (c) { return c.sex < 0 || c.sex == f.sex || c.sex > 1; }).map(function (c) { return '<option value="' + esc(c.id) + '"' + (c.id === f.cls ? ' selected' : '') + '>' + esc(c.id + ' — ' + c.name) + '</option>'; }).join('') + '</select></label>';
    } else {
      h += '<label>Arme <input data-f="div" value="' + esc(f.div) + '" maxlength="4" size="5" placeholder="CL"></label>';
      h += '<label>Catégorie <input data-f="cls" value="' + esc(f.cls) + '" maxlength="6" size="6" placeholder="S1H"></label>';
    }
    h += '</div>' + officialNote(f.ioc);
    h += '<p class="ae-small ae-muted">Arme et catégorie servent à pré-remplir la fiche dans Ianseo ; vous pouvez les changer à l’inscription.</p>';
    h += '<div class="ae-tools"><button type="button" class="ae-btn" data-act="save"' + (busy ? ' disabled' : '') + '>' + (f.key ? 'Enregistrer' : 'Ajouter dans la table ' + esc(f.ioc && f.ioc !== '*' ? f.ioc : 'du pays')) + '</button><button type="button" class="ae-btn ghost" data-act="cancel">Annuler</button></div>';
    var clubs = {};
    S.archers.concat(S.entries || []).forEach(function (a) { if (a.clubName) clubs[a.clubName] = 1; });
    h += '<datalist id="ae-clubs">' + Object.keys(clubs).sort().map(function (c) { return '<option value="' + esc(c) + '">'; }).join('') + '</datalist>';
    return h + '</section>';
  }

  function drawRegister() {
    var list = S.archers.filter(function (a) {
      if (filter.ioc && a.ioc !== filter.ioc) return false;
      if (!filter.q) return true;
      var t = (a.family + ' ' + a.given + ' ' + a.licence + ' ' + a.clubName).toLowerCase();
      return t.indexOf(filter.q.toLowerCase()) >= 0;
    });
    var used = Object.keys(S.used || {}).sort();
    var h = '<section class="ae-card"><div class="ae-head"><h2>Archers dans les tables étrangères <small>' + S.archers.length + '</small></h2><span class="ae-grow"></span>'
      + (canWrite() && !form ? '<button type="button" class="ae-btn" data-act="add">Ajouter un archer</button>' : '') + '</div>';
    if (!S.archers.length) {
      return h + '<p class="ae-muted">Aucun archer pour l’instant. Ajoutez-en un, ou convertissez ceux d’une compétition ci-dessus.</p></section>';
    }
    h += '<div class="ae-tools"><input type="search" data-act="q" value="' + esc(filter.q) + '" placeholder="Rechercher un nom, une licence, un club" aria-label="Rechercher" class="ae-grow">'
      + '<select data-act="fioc" aria-label="Pays"><option value="">Tous les pays</option>' + used.map(function (c) { return '<option value="' + c + '"' + (c === filter.ioc ? ' selected' : '') + '>' + esc(c + ' — ' + cname(c) + ' (' + S.used[c] + ')') + '</option>'; }).join('') + '</select></div>';
    h += '<div class="ae-scroll"><table class="ae-table"><thead><tr><th>Pays</th><th>Licence</th><th>Nom</th><th>Prénom</th><th>Sexe</th><th>Naissance</th><th>Club</th><th>Arme · cat.</th><th></th></tr></thead><tbody>';
    list.forEach(function (a) {
      h += '<tr><td><span class="ae-pill acc">' + esc(a.ioc) + '</span></td><td><code>' + esc(a.licence) + '</code>' + (a.generated ? ' <span class="ae-pill">unique</span>' : '') + '</td>'
        + '<td><b>' + esc(a.family) + '</b></td><td>' + esc(a.given) + '</td><td>' + (a.sex ? 'F' : 'H') + '</td><td class="num">' + esc(fmtDate(a.dob)) + '</td>'
        + '<td>' + esc(a.clubName) + (a.clubCode && a.clubCode !== a.clubName ? ' <span class="ae-small ae-muted">' + esc(a.clubCode) + '</span>' : '') + '</td><td>' + esc((a.div + ' ' + a.cls).trim() || '—') + '</td>'
        + '<td class="r">' + (canWrite() ? '<button type="button" class="ae-btn ghost sm" data-act="edit" data-key="' + esc(key(a)) + '">Modifier</button> <button type="button" class="ae-btn danger sm" data-act="del" data-key="' + esc(key(a)) + '">Retirer</button>' : '') + '</td></tr>';
    });
    if (!list.length) h += '<tr><td colspan="9" class="ae-muted">Aucun archer ne correspond.</td></tr>';
    return h + '</tbody></table></div></section>';
  }

  function drawHelp() {
    return '<details class="ae-card ae-help"><summary><b>Inscrire un de ces archers dans une compétition</b></summary><ol>'
      + '<li>Dans Ianseo : <b>Participants ▸ Liste (Simple)</b>, puis ajoutez un archer.</li>'
      + '<li>Dans <b>Table de consultation</b>, choisissez son pays (par exemple LUX). Ianseo n’a pas de nom français pour ces pays : il les affiche entre crochets, du genre <code>[[LUE-LUX]…]</code>. C’est bien la bonne table.</li>'
      + '<li>Tapez sa <b>licence</b> (celle de la liste ci-dessous) : Ianseo remplit nom, prénom, club, arme et catégorie.</li></ol>'
      + '<p class="ae-small ae-muted">Pour l’export FFTA, Ianseo écrit 999999 dans la colonne licence de tout archer dont la table n’est pas France, et comme chacun a sa propre licence dans Ianseo, aucun n’est écarté.</p></details>';
  }

  function draw() {
    if (!S) return;
    var focus = document.activeElement && document.activeElement.getAttribute && (document.activeElement.getAttribute('data-f') || document.activeElement.getAttribute('data-act'));
    var focusId = document.activeElement && document.activeElement.getAttribute && document.activeElement.getAttribute('data-id');
    var caret = document.activeElement && typeof document.activeElement.selectionStart === 'number' ? document.activeElement.selectionStart : null;
    var h = '<header class="ae-top"><div><h1>Archers étrangers</h1><p class="ae-muted">Les archers sans licence FFTA, dans la table de consultation de leur pays : Ianseo remplit leur fiche, et l’export FFTA les garde tous.</p></div><span class="ae-small ae-muted">v' + esc(S.version) + '</span></header>';
    h += drawMessage() + drawCompetition() + (form ? drawForm() : '') + drawRegister() + drawHelp();
    root.innerHTML = h;
    if (focus) {
      var sel = '[data-' + (root.querySelector('[data-f="' + focus + '"]') ? 'f' : 'act') + '="' + focus + '"]' + (focusId ? '[data-id="' + focusId + '"]' : '');
      var el = root.querySelector(sel);
      if (el && el.type !== 'radio' && el.type !== 'checkbox') { el.focus(); if (caret !== null && el.setSelectionRange) try { el.setSelectionRange(caret, caret); } catch (e) { /* date inputs */ } }
    }
  }

  // ---------- events ----------
  function openForm(a) {
    form = a ? {
      key: key(a), ioc: a.ioc, mode: a.generated ? 'gen' : 'real', licence: a.generated ? '' : a.licence, oldLicence: a.licence, generated: !!a.generated,
      family: a.family, given: a.given, sex: a.sex, dob: a.dob, clubName: a.clubName, clubCode: a.clubCode, div: a.div, cls: a.cls,
    } : { key: '', ioc: filter.ioc || Object.keys(S.used || {})[0] || 'LUX', mode: 'gen', licence: '', family: '', given: '', sex: 0, dob: '', clubName: '', clubCode: '', div: '', cls: '' };
    msg = null;
    draw();
    var first = root.querySelector('[data-f="family"]');
    if (first) first.focus();
  }

  root.addEventListener('click', function (ev) {
    var t = ev.target.closest('[data-act]');
    if (!t || !S) return;
    var act = t.getAttribute('data-act');
    if (act === 'closemsg') { msg = null; S.restored = 0; draw(); }
    else if (act === 'add') openForm(null);
    else if (act === 'edit') { var a = S.archers.filter(function (x) { return key(x) === t.getAttribute('data-key'); })[0]; if (a) openForm(a); }
    else if (act === 'cancel') { form = null; draw(); }
    else if (act === 'save') {
      var f = form;
      if (f.ioc === '*' || !f.ioc) { msg = { k: 'bad', t: 'Choisissez le pays de l’archer.' }; draw(); return; }
      api('save', {}, {
        key: f.key, ioc: f.ioc, licence: f.mode === 'real' ? f.licence : '', family: f.family, given: f.given, sex: f.sex, dob: f.dob,
        clubName: f.clubName, clubCode: f.clubCode, div: f.div, cls: f.cls,
      }).then(function (d) { if (d.ok) form = null; draw(); });
    }
    else if (act === 'del') {
      var k = t.getAttribute('data-key');
      var b = S.archers.filter(function (x) { return key(x) === k; })[0];
      if (b && window.confirm('Retirer ' + b.family + ' ' + b.given + ' (' + b.licence + ') de la table ' + b.ioc + ' ?\nLes compétitions où il est déjà inscrit ne changent pas.')) api('delete', { key: k });
    }
    else if (act === 'convert') {
      var items = S.entries.filter(function (e) { return e.todo && conv[e.id] && conv[e.id].on; }).map(function (e) { return { id: e.id, ioc: conv[e.id].ioc, licence: conv[e.id].licence }; });
      var miss = items.filter(function (i) { return !i.ioc || i.ioc === '*'; });
      if (miss.length) { msg = { k: 'bad', t: 'Choisissez le pays de chaque archer coché (' + miss.length + ' sans pays).' }; draw(); return; }
      api('convert', {}, { items: items }).then(function (d) { if (d.ok) conv = {}; });
    }
  });

  root.addEventListener('change', function (ev) {
    var t = ev.target;
    var act = t.getAttribute('data-act'), f = t.getAttribute('data-f');
    var id = t.getAttribute('data-id');
    if (act === 'convon') { conv[id].on = t.checked; draw(); }
    else if (act === 'convtoggle') { S.entries.forEach(function (e) { if (e.todo && conv[e.id]) conv[e.id].on = t.checked; }); draw(); }
    else if (act === 'convioc') {
      var v = t.value === '*' ? (window.prompt('Code pays (3 lettres, par exemple BEL) :') || '').toUpperCase().trim() : t.value;
      conv[id].ioc = /^[A-Z]{3}$/.test(v) ? v : ''; if (conv[id].ioc) conv[id].on = true; draw();
    }
    else if (act === 'convall') {
      var w = t.value === '*' ? (window.prompt('Code pays (3 lettres, par exemple BEL) :') || '').toUpperCase().trim() : t.value;
      if (/^[A-Z]{3}$/.test(w)) S.entries.forEach(function (e) { if (e.todo && conv[e.id] && conv[e.id].on) conv[e.id].ioc = w; });
      draw();
    }
    else if (act === 'fioc') { filter.ioc = t.value; draw(); }
    else if (f === 'iocsel') { form.ioc = t.value === '*' ? '*' : t.value; draw(); }
    else if (f === 'licmode') { form.mode = t.value; draw(); var li = root.querySelector('[data-f="licence"]'); if (li) li.focus(); }
    else if (f === 'sex') { form.sex = Number(t.value); draw(); }
    else if (f === 'div' || f === 'cls' || f === 'dob') { form[f] = t.value; }
  });

  root.addEventListener('input', function (ev) {
    var t = ev.target;
    var act = t.getAttribute('data-act'), f = t.getAttribute('data-f');
    if (act === 'convlic') { conv[t.getAttribute('data-id')].licence = t.value; }
    else if (act === 'q') { filter.q = t.value; draw(); }
    else if (f === 'ioc') { form.ioc = t.value.toUpperCase().replace(/[^A-Z]/g, '').slice(0, 3) || '*'; if (form.ioc.length === 3) draw(); }
    else if (f && form && f !== 'iocsel' && f !== 'licmode') { form[f] = t.value; }
  });

  root.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' && form && ev.target.getAttribute('data-f') && ev.target.tagName === 'INPUT') {
      ev.preventDefault();
      var b = root.querySelector('[data-act="save"]'); if (b) b.click();
    }
    if (ev.key === 'Escape' && form) { form = null; draw(); }
  });

  api('state');
})();
