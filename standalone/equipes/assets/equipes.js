/* Équipes — team events, teams as Ianseo sees them, drag and drop composition, second shoots, prints.
   Every write goes through api.php, which answers with the whole new state and a message saying
   exactly what changed in Ianseo. */
(function () {
  'use strict';
  var CFG = window.EQUIPES || {};
  var root = document.getElementById('eq-app');
  var S = null;               // last state from the server
  var tab = 'events';
  var curEv = CFG.event || '';
  var msg = null;             // {k: ok|bad|warn, t: text}
  var wiz = null;             // wizard state
  var disableAsk = false, disableDelEv = true;
  var picked = null;          // archer picked with the keyboard / a click, waiting for "Ajouter ici"
  var busy = false;

  var FIELD = { 0: 'club 2 si renseigné, sinon club', 1: 'Club (champ 1)', 2: 'Clubs / Pays (2)', 3: 'Clubs / Pays (3)' };
  var STEPS = ['Épreuve', 'Mixte', 'Scores', 'Profils', 'Équipes formées avec', 'Vérifier'];

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function b64(obj) { var s = unescape(encodeURIComponent(JSON.stringify(obj))); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
  function entry(id) { for (var i = 0; i < S.entries.length; i++) if (S.entries[i].id === id) return S.entries[i]; return null; }
  function country(id) { for (var i = 0; i < S.countries.length; i++) if (S.countries[i].id === id) return S.countries[i]; return null; }
  function eventOf(code) { for (var i = 0; i < S.events.length; i++) if (S.events[i].code === code) return S.events[i]; return null; }
  function divName(id) { var d = S.profiles.divisions.filter(function (x) { return x.id === id; })[0]; return d ? d.name : id; }
  function flagName(ev) { return ev.mixed ? 'Épreuve Équipe Mixte' : 'Épreuve par Équipe'; }
  function profilesOf(ev) { var out = []; Object.keys(ev.groups).forEach(function (g) { out = out.concat(ev.groups[g].profiles); }); return out; }
  function admits(ev, e) {
    return profilesOf(ev).some(function (p) { var a = p.split('|'); return a[0] === e.div && a[1] === e.cls && (!a[2] || a[2] === e.sub); });
  }
  function seconds() { return S.entries.filter(function (e) { return e.second; }); }
  function secondsWithFlags() { return seconds().filter(function (e) { return e.cl || e.fe || e.mx; }); }
  function canWrite(kind) {
    if (kind === 'comp') return S.canComp && !S.lockComp;
    if (kind === 'both') return S.canComp && S.canPart && !S.lockComp && !S.lockPart;
    return S.canPart && !S.lockPart;
  }

  function api(action, params, payload) {
    var q = 'action=' + encodeURIComponent(action) + '&token=' + encodeURIComponent(CFG.token || '');
    Object.keys(params || {}).forEach(function (k) { q += '&' + k + '=' + encodeURIComponent(params[k]); });
    if (payload) q += '&p=' + b64(payload);
    busy = true;
    return fetch(CFG.api + '?' + q, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { return { ok: false, message: 'Réponse illisible d’Ianseo (HTTP ' + r.status + ').' }; } }); })
      .catch(function () { return { ok: false, message: 'Ianseo ne répond pas : vérifiez la connexion.' }; })
      .then(function (d) {
        busy = false;
        if (d.ok && d.events) { S = d; }
        if (d.message || !d.ok) msg = { k: d.ok ? 'ok' : 'bad', t: d.message || 'Erreur.' };
        if (d.select) curEv = d.select;
        draw();
        return d;
      });
  }

  // ---------- drawing ----------
  function draw() {
    if (!S) return;
    var enabled = S.events.length > 0;
    if (!eventOf(curEv) && S.events.length) curEv = S.events[0].code;
    var nSec = secondsWithFlags().length;
    var locks = [];
    if (S.lockPart) locks.push('les participants');
    if (S.lockComp) locks.push('les données de la compétition');
    var h = '<div class="eq-top"><h2>Équipes</h2><span class="eq-small">' + esc(S.tournament.code) + ' · ' + esc(S.tournament.name) + '</span>'
      + '<span class="eq-state' + (enabled ? '' : ' off') + '"><span class="dot"></span>' + (enabled ? 'Équipes activées · ' + S.events.length + ' épreuve(s)' : 'Équipes désactivées')
      + (enabled
        ? '<button type="button" class="eq-btn danger sm" data-toggle' + (canWrite('both') ? '' : ' disabled') + '>Désactiver</button>'
        : '<button type="button" class="eq-btn sm" data-toggle' + (canWrite('comp') ? '' : ' disabled') + '>Activer</button>')
      + '</span></div>';
    h += '<div class="eq-tabs" role="tablist" aria-label="Vues">'
      + [['events', 'Épreuves'], ['teams', 'Équipes'], ['seconds', 'Autres tirs'], ['print', 'Impressions']].map(function (t) {
        return '<button type="button" role="tab" data-tab="' + t[0] + '" aria-selected="' + (tab === t[0]) + '">' + t[1]
          + (t[0] === 'seconds' && nSec ? '<span class="eq-badge">' + nSec + '</span>' : '') + '</button>';
      }).join('') + '</div>';
    if (locks.length) h += '<div class="eq-note warn">Ianseo verrouille ' + locks.join(' et ') + ' : consultation seule tant qu’ils ne sont pas déverrouillés.</div>';
    if (!S.canPart) h += '<div class="eq-note warn">Votre compte Ianseo peut consulter les participants, pas les modifier.</div>';
    h += '<div id="eq-msg" role="status" aria-live="polite">' + (msg ? '<div class="eq-note ' + msg.k + '">' + esc(msg.t) + '</div>' : '') + '</div>';
    h += { events: viewEvents, teams: viewTeams, seconds: viewSeconds, print: viewPrint }[tab]();
    h += '<p class="eq-small eq-foot">Module Équipes ' + esc(CFG.version || '') + ' · les équipes automatiques par classe × arme d’Ianseo ne sont pas gérées ici.</p>';
    var focus = document.activeElement && document.activeElement.id;
    root.innerHTML = h;
    if (focus && document.getElementById(focus)) document.getElementById(focus).focus();
  }

  function profSummary(profiles) {
    var byDiv = {};
    profiles.forEach(function (p) { var a = p.split('|'); (byDiv[a[0]] = byDiv[a[0]] || []).push(a[1] + (a[2] ? '/' + a[2] : '')); });
    return S.profiles.divisions.filter(function (d) { return byDiv[d.id]; }).map(function (d) { return d.name + ' : ' + byDiv[d.id].join(', '); }).join(' · ');
  }
  function scoresText(ev) {
    var g = Object.keys(ev.groups);
    if (ev.mixed && g.length === 2) return ev.scores + ' <span class="eq-small">(' + ev.groups[g[0]].n + ' F + ' + ev.groups[g[1]].n + ' H)</span>';
    return String(ev.scores);
  }

  function viewEvents() {
    var h = '';
    if (disableAsk) h += viewDisable();
    if (wiz) h += viewWizard();
    var add = wiz || !canWrite('comp') ? '' : '<button type="button" class="eq-btn" data-wiz>Ajouter une épreuve équipe</button>';
    if (!S.events.length) {
      return h + '<div class="eq-card"><b>Aucune épreuve par équipe configurée.</b><p class="eq-small">Le tir par équipe est désactivé. « Ajouter une épreuve équipe » lance l’assistant qui crée l’épreuve dans Ianseo.</p>' + add + '</div>';
    }
    h += '<div class="eq-card"><div class="eq-ph"><b>Épreuves par équipe configurées</b>' + add + '</div><div class="eq-scroll"><table class="eq-table">'
      + '<thead><tr><th>Code</th><th>Épreuve</th><th>Type</th><th class="c">Scores comptés</th><th>Profils autorisés</th><th>Équipes formées avec</th><th class="c">Équipes vues</th><th></th></tr></thead><tbody>'
      + S.events.map(function (ev) {
        var t = ev.teams.filter(function (x) { return x.members.length; });
        var full = t.filter(function (x) { return x.complete; }).length;
        var notes = [];
        if (ev.partial) notes.push('équipes partielles admises');
        if (ev.multi) notes.push('plusieurs équipes par club');
        if (ev.started) notes.push('<span class="eq-pill bad">matchs commencés</span>');
        return '<tr><td><span class="eq-ev">' + esc(ev.code) + '</span></td><td><b>' + esc(ev.name) + '</b>' + (notes.length ? '<br><span class="eq-small">' + notes.join(' · ') + '</span>' : '') + '</td>'
          + '<td>' + (ev.mixed ? '<span class="eq-pill acc">mixte</span>' : 'non mixte') + '</td><td class="c num">' + scoresText(ev) + '</td>'
          + '<td class="eq-small">' + esc(profSummary(profilesOf(ev))) + '</td><td>' + esc(FIELD[ev.mode] || '') + '</td>'
          + '<td class="c"><span class="eq-pill ' + (full === t.length ? 'ok' : 'warn') + ' num">' + full + '/' + t.length + ' complètes</span>'
          + (ev.ianseoTeams !== full ? '<br><span class="eq-small">Ianseo en a ' + ev.ianseoTeams + ' — <button type="button" class="eq-btn link" data-recalc>recalculer</button></span>' : '') + '</td>'
          + '<td class="r"><button type="button" class="eq-btn ghost sm" data-see="' + esc(ev.code) + '">Voir les équipes</button>'
          + (canWrite('comp') && !ev.started ? ' <button type="button" class="eq-btn link" data-delev="' + esc(ev.code) + '">Supprimer</button>' : '') + '</td></tr>';
      }).join('') + '</tbody></table></div></div>';
    return h;
  }

  function viewDisable() {
    var f = S.flags;
    return '<div class="eq-note bad eq-grid"><b>Désactiver le tir par équipe ?</b>'
      + '<span>Ianseo n’a pas d’interrupteur « équipes » : le module remet à Non les cases de tous les archers de la compétition.</span>'
      + '<div class="eq-scroll"><table class="eq-table eq-plain"><tbody>'
      + '<tr><td>Tir par Équipe</td><td class="r num"><b>' + f.cl + '</b> archer(s) passent à Non</td></tr>'
      + '<tr><td>Épreuve par Équipe</td><td class="r num"><b>' + f.fe + '</b> archer(s) passent à Non</td></tr>'
      + '<tr><td>Épreuve Équipe Mixte</td><td class="r num"><b>' + f.mx + '</b> archer(s) passent à Non</td></tr></tbody></table></div>'
      + (S.events.length ? '<label><input type="checkbox" id="eq-delev" data-delevall' + (disableDelEv ? ' checked' : '') + '> Supprimer aussi les ' + S.events.length + ' épreuve(s) par équipe configurée(s) ('
        + esc(S.events.map(function (e) { return e.code; }).join(', ')) + ') et leurs équipes</label>' : '')
      + (S.started ? '<b>' + S.started + ' match(s) par équipe ont déjà un score : désactivation impossible.</b>' : '')
      + '<div class="eq-row"><button type="button" class="eq-btn" data-disable-go' + (S.started ? ' disabled' : '') + '>Désactiver</button>'
      + '<button type="button" class="eq-btn ghost" data-disable-no>Annuler</button></div></div>';
  }

  // ----- wizard -----
  function newWizard() { return { step: 0, code: '', name: '', mixed: false, n: 3, prof: [], field: 2, err: '' }; }
  function allowed(d, c) { return !c.divs.length || c.divs.indexOf(d.id) >= 0; }
  function sexOf(cls) { var c = S.profiles.classes.filter(function (x) { return x.id === cls; })[0]; return c ? c.sex : -1; }
  function viewWizard() {
    var w = wiz, body = '', P = S.profiles;
    if (w.step === 0) body = '<p class="eq-wq">Code et nom de l’épreuve par équipe</p><p class="eq-wh">Le code apparaît dans les listes et les cibles (court, sans espace) ; le nom sur les impressions.</p>'
      + '<div class="eq-fields"><label for="eq-wcode">Code</label><input class="eq-inp" id="eq-wcode" data-w="code" maxlength="10" value="' + esc(w.code) + '" placeholder="ex. EQCO">'
      + '<label for="eq-wname">Nom</label><input class="eq-inp" id="eq-wname" data-w="name" maxlength="64" value="' + esc(w.name) + '" placeholder="ex. Équipes de club Poulies"></div>';
    if (w.step === 1) body = '<p class="eq-wq">L’équipe est-elle mixte ?</p><div class="eq-choices" role="radiogroup">'
      + '<label class="eq-choice"><input type="radio" name="eq-wm" data-wmix="0"' + (!w.mixed ? ' checked' : '') + '><div><b>Non</b><span>Les archers ont « Épreuve par Équipe » à Oui.</span></div></label>'
      + '<label class="eq-choice"><input type="radio" name="eq-wm" data-wmix="1"' + (w.mixed ? ' checked' : '') + '><div><b>Oui, mixte</b><span>Autant de femmes que d’hommes ; les archers ont « Épreuve Équipe Mixte » à Oui.</span></div></label></div>';
    if (w.step === 2) body = '<p class="eq-wq">Combien de scores font le total de l’équipe ?</p>'
      + '<p class="eq-wh">Une équipe peut compter plus d’archers : seuls les ' + w.n + ' meilleurs scores' + (w.mixed ? ' (moitié femmes, moitié hommes)' : '') + ' entrent dans son total, les autres sont imprimés avec une *.</p>'
      + '<div class="eq-stepper"><button type="button" data-wn="-' + (w.mixed ? 2 : 1) + '" aria-label="Moins">−</button><output class="num">' + w.n + '</output><button type="button" data-wn="' + (w.mixed ? 2 : 1) + '" aria-label="Plus">+</button>'
      + '<span class="eq-small">' + (w.mixed ? (w.n / 2) + ' femme(s) + ' + (w.n / 2) + ' homme(s)' : 'scores') + '</span></div>';
    if (w.step === 3) {
      body = '<p class="eq-wq">Quels profils (arme × classe) peuvent entrer dans l’équipe ?</p><p class="eq-wh">Cochez une ligne entière ou des cases. '
        + (w.mixed ? 'Femmes et hommes sont séparés automatiquement d’après la classe ; une classe ni femme ni homme ne peut pas entrer dans une épreuve mixte.' : '') + '</p>'
        + '<div class="eq-scroll"><table class="eq-table eq-prof"><thead><tr><th>Arme</th>' + P.classes.map(function (c) { return '<th title="' + esc(c.name) + '">' + esc(c.id) + '</th>'; }).join('') + '<th></th></tr></thead><tbody>'
        + P.divisions.map(function (d) {
          return '<tr><td><b>' + esc(d.name) + '</b></td>' + P.classes.map(function (c) {
            var k = d.id + '|' + c.id;
            if (!allowed(d, c) || (w.mixed && c.sex !== 0 && c.sex !== 1)) return '<td class="eq-na">·</td>';
            return '<td><input type="checkbox" data-wp="' + esc(k) + '"' + (w.prof.indexOf(k) >= 0 ? ' checked' : '') + ' aria-label="' + esc(d.name + ' ' + c.id) + '"></td>';
          }).join('') + '<td><button type="button" class="eq-btn ghost sm" data-wrow="' + esc(d.id) + '">Toute la ligne</button></td></tr>';
        }).join('') + '</tbody></table></div>';
    }
    if (w.step === 4) body = '<p class="eq-wq">Quel champ de la fiche archer forme les équipes ?</p><div class="eq-choices" role="radiogroup">'
      + [[1, 'Club (champ 1)', 'Une équipe par club. On ne crée pas d’équipe : on choisit seulement les archers du club. Deux équipes d’un même club passent par le champ 2.'],
        [2, 'Clubs / Pays (2)', 'Équipes libres : vous créez un code/nom (comité, sélection…) et y glissez les archers.'],
        [3, 'Clubs / Pays (3)', 'Comme le champ 2, si celui-ci sert déjà à autre chose.']].map(function (o) {
        return '<label class="eq-choice"><input type="radio" name="eq-wf" data-wf="' + o[0] + '"' + (w.field === o[0] ? ' checked' : '') + '><div><b>' + o[1] + '</b><span>' + o[2] + '</span></div></label>';
      }).join('') + '</div>';
    if (w.step === 5) body = '<p class="eq-wq">Vérifier puis créer</p><dl class="eq-recap"><dt>Épreuve</dt><dd><span class="eq-ev">' + esc(w.code) + '</span> ' + esc(w.name) + '</dd>'
      + '<dt>Type</dt><dd>' + (w.mixed ? 'Mixte (case « Épreuve Équipe Mixte »)' : 'Non mixte (case « Épreuve par Équipe »)') + '</dd>'
      + '<dt>Scores comptés</dt><dd>' + w.n + (w.mixed ? ' (' + (w.n / 2) + ' F + ' + (w.n / 2) + ' H)' : '') + '</dd><dt>Profils</dt><dd>' + esc(profSummary(w.prof)) + '</dd>'
      + '<dt>Équipes formées avec</dt><dd>' + FIELD[w.field] + '</dd>'
      + '<dt>Dans Ianseo</dt><dd class="eq-small">Une épreuve par équipe (Gestion des Épreuves) sans phases finales, ses règles de composition (' + w.prof.length + ' profil(s)), le mode de création « Toujours ' + ['', '1ère', '2ème', '3ème'][w.field] + ' équipe ». Les phases finales se règlent ensuite dans Ianseo si besoin.</dd></dl>';
    return '<div class="eq-wiz"><div class="eq-row"><b class="eq-grow">Ajouter une épreuve équipe</b><button type="button" class="eq-btn ghost sm" data-wcancel>Annuler</button></div>'
      + '<ol class="eq-steps">' + STEPS.map(function (s, i) { return '<li class="' + (i === w.step ? 'on' : i < w.step ? 'done' : '') + '">' + (i + 1) + '. ' + s + '</li>'; }).join('') + '</ol>'
      + body + (w.err ? '<div class="eq-note bad">' + esc(w.err) + '</div>' : '')
      + '<div class="eq-row">' + (w.step ? '<button type="button" class="eq-btn ghost" data-wprev>Précédent</button>' : '')
      + '<button type="button" class="eq-btn" data-wnext' + (busy ? ' disabled' : '') + '>' + (w.step === STEPS.length - 1 ? 'Créer l’épreuve' : 'Suivant') + '</button></div></div>';
  }
  function wizardNext() {
    var w = wiz;
    w.err = '';
    if (w.step === 0) {
      w.code = w.code.trim().toUpperCase();
      if (!/^[A-Z0-9]{2,10}$/.test(w.code)) { w.err = 'Le code fait 2 à 10 lettres ou chiffres, sans espace.'; return draw(); }
      if (eventOf(w.code)) { w.err = 'Une épreuve ' + w.code + ' existe déjà.'; return draw(); }
      if (!w.name.trim()) { w.err = 'Donnez un nom à l’épreuve.'; return draw(); }
    }
    if (w.step === 1 && w.mixed) {
      if (w.n % 2) w.n = Math.max(2, w.n + 1);
      w.prof = w.prof.filter(function (p) { var s = sexOf(p.split('|')[1]); return s === 0 || s === 1; });
    }
    if (w.step === 3) {
      if (!w.prof.length) { w.err = 'Cochez au moins un profil.'; return draw(); }
      if (w.mixed && (!w.prof.some(function (p) { return sexOf(p.split('|')[1]) === 1; }) || !w.prof.some(function (p) { return sexOf(p.split('|')[1]) === 0; }))) {
        w.err = 'Une épreuve mixte demande au moins un profil femme et un profil homme.'; return draw();
      }
    }
    if (w.step === STEPS.length - 1) {
      api('createEvent', {}, { code: w.code, name: w.name.trim(), mixed: w.mixed, scores: w.n, field: w.field, profiles: w.prof }).then(function (d) {
        if (d.ok) { wiz = null; draw(); } else { w.err = d.message; msg = null; draw(); }
      });
      return;
    }
    w.step++;
    draw();
  }

  // ----- teams board -----
  function viewTeams() {
    if (!S.events.length) return '<div class="eq-note">Aucune épreuve par équipe : ajoutez-en une dans l’onglet Épreuves.</div>';
    var ev = eventOf(curEv);
    var rw = canWrite('part') && !ev.started;
    var inTeam = {};
    ev.teams.forEach(function (t) { t.members.forEach(function (m) { inTeam[m.id] = true; }); });
    var pool = S.entries.filter(function (e) { return admits(ev, e) && !inTeam[e.id]; })
      .sort(function (a, b) { return (!!a.second - !!b.second) || a.name.localeCompare(b.name); });
    var other = S.entries.filter(function (e) { return !admits(ev, e); }).length;
    var opts = S.events.map(function (e) { return '<option value="' + esc(e.code) + '"' + (e.code === ev.code ? ' selected' : '') + '>' + esc(e.code) + ' · ' + esc(e.name) + '</option>'; }).join('');
    var poolHtml = pool.map(function (e) {
      var club = country(e.c1);
      var why = e.second ? 'autre tir (1ᵉʳ départ : ' + e.second + '), ne peut pas entrer' : e.status > 1 ? 'ne tire pas (statut Ianseo)' : '';
      var drag = rw && !why;
      return '<li class="eq-arch' + (why ? ' off' : '') + (picked === e.id ? ' picked' : '') + '"' + (drag ? ' draggable="true" data-arch="' + e.id + '" tabindex="0" role="button" aria-pressed="' + (picked === e.id) + '"' : '') + '>'
        + '<div><b>' + esc(e.name) + '</b><small>' + esc(divName(e.div)) + ' ' + esc(e.cls) + ' · départ ' + (e.session || '–') + (club ? ' · ' + esc(club.name) : ' · sans club') + (why ? ' · ' + why : '') + '</small></div>'
        + '<span class="sc num">' + e.score + '</span></li>';
    }).join('');
    var teamHtml = ev.teams.map(function (t, i) {
      var lis = t.members.map(function (m) {
        var e = entry(m.id);
        return '<li><span class="nm">' + esc(e.name) + ' <span class="eq-small">' + esc(e.cls) + '</span>' + (e.second ? ' <span class="eq-pill bad" title="Autre tir">autre tir</span>' : '') + '</span>'
          + '<span class="sc num' + (m.counted ? '' : ' not') + '">' + e.score + (m.counted ? '' : '*') + '</span>'
          + (rw ? '<button type="button" data-remove="' + e.id + '" aria-label="Retirer ' + esc(e.name) + ' de l’équipe" title="Retirer (case ' + flagName(ev) + ' à Non)">×</button>' : '<span></span>') + '</li>';
      }).join('') || '<li class="drop">Glissez des archers ici</li>';
      var counted = t.members.filter(function (m) { return m.counted; }).length;
      return '<div class="eq-team c' + (i % 4) + '" data-team="' + t.co + '"><div class="tth"><b>' + esc(t.name) + '</b><span>' + esc(t.code) + (t.rank ? ' · ' + t.rank + (t.rank === 1 ? 'ᵉʳ' : 'ᵉ') : '') + '</span></div><ul>' + lis + '</ul>'
        + (picked && rw ? '<button type="button" class="eq-btn sm addhere" data-addhere="' + t.co + '">Ajouter ici</button>' : '')
        + (!t.members.length && t.created && rw ? '<button type="button" class="eq-btn link addhere" data-delteam="' + t.co + '">Retirer cette équipe vide</button>' : '')
        + '<div class="tfoot"><span>' + (t.complete ? '<span class="eq-pill ok">complète</span>' : '<span class="eq-pill warn">incomplète · manque ' + t.missing + '</span>')
        + (t.complete && !t.inIanseo ? ' <span class="eq-pill bad" title="Recalculez">pas encore dans Ianseo</span>' : '') + '</span><b class="num">' + (t.complete ? t.total : counted ? t.total : '–') + '</b></div></div>';
    }).join('');
    var canCreate = ev.mode === 2 || ev.mode === 3;
    return '<div class="eq-row"><label class="eq-small">Épreuve <select class="eq-sel" data-evsel>' + opts + '</select></label>'
      + '<span class="eq-small">' + (ev.mixed ? 'Mixte' : 'Non mixte') + ' · ' + ev.scores + ' scores comptés · équipes formées avec ' + esc(FIELD[ev.mode]) + '</span></div>'
      + (ev.started ? '<div class="eq-note warn">Les matchs de cette épreuve ont déjà des scores : composition en lecture seule.</div>' : '')
      + '<div class="eq-board"><div class="eq-card"><div class="eq-ph"><b>Archers de la compétition</b><span class="eq-small">' + pool.length + '</span></div>'
      + '<p class="eq-small eq-tight">Profils admis dans ' + esc(ev.code) + ', pas encore dans une équipe. ' + other + ' archer(s) d’autres profils masqués.'
      + (rw ? ' Glissez un archer sur une équipe, ou sélectionnez-le (clic, Entrée) puis « Ajouter ici ».' : '') + '</p>'
      + '<ul class="eq-pool">' + (poolHtml || '<li class="eq-small">Tous les archers admis sont dans une équipe.</li>') + '</ul></div>'
      + '<div class="eq-card"><div class="eq-ph"><b>Équipes vues par Ianseo</b><span class="eq-small">total = ' + ev.scores + ' meilleurs scores ; * = non compté</span></div>'
      + (canCreate ? (rw ? '<div class="eq-row eq-newteam"><input class="eq-inp" id="eq-ntcode" placeholder="Code (ex. CD06)" maxlength="10" aria-label="Code de la nouvelle équipe">'
          + '<input class="eq-inp grow" id="eq-ntname" placeholder="Nom (ex. Comité Alpes-Maritimes)" maxlength="64" aria-label="Nom de la nouvelle équipe">'
          + '<button type="button" class="eq-btn ghost" data-newteam>Créer l’équipe</button><span class="eq-small">enregistrée en ' + esc(FIELD[ev.mode]) + '</span></div>' : '')
        : '<p class="eq-small eq-tight">Équipes formées par club : une équipe par club, on ne peut glisser un archer que dans l’équipe de son club.</p>')
      + '<div class="eq-teams">' + (teamHtml || '<p class="eq-small">Aucune équipe' + (canCreate ? ' : créez-en une.' : ' : glissez un archer pour former l’équipe de son club.') + '</p>') + '</div>'
      + (!canCreate && rw && pool.length ? clubDrops(ev) : '')
      + '</div></div>';
  }
  /* Club teams: a club with no team yet still needs a place to drop its archers. */
  function clubDrops(ev) {
    var have = {};
    ev.teams.forEach(function (t) { have[t.co] = true; });
    var clubs = {};
    S.entries.forEach(function (e) {
      var co = ev.mode === 0 ? (e.c2 || e.c1) : e.c1;
      if (co && !have[co] && admits(ev, e) && !e.second) clubs[co] = true;
    });
    var list = Object.keys(clubs).map(Number).map(country).filter(Boolean);
    if (!list.length) return '';
    return '<p class="eq-small eq-tight">Clubs sans équipe dans cette épreuve :</p><div class="eq-teams">' + list.map(function (c) {
      return '<div class="eq-team ghost" data-team="' + c.id + '"><div class="tth"><b>' + esc(c.name) + '</b><span>' + esc(c.code) + '</span></div><ul><li class="drop">Glissez un archer de ce club ici</li></ul>'
        + (picked ? '<button type="button" class="eq-btn sm addhere" data-addhere="' + c.id + '">Ajouter ici</button>' : '') + '</div>';
    }).join('') + '</div>';
  }
  function addToTeam(id, co) {
    picked = null;
    api('add', { event: curEv, id: id, co: co });
  }
  function removeFromTeam(id) {
    var ev = eventOf(curEv), e = entry(id);
    var also = S.events.filter(function (o) {
      return o.code !== ev.code && o.mixed === ev.mixed && o.teams.some(function (t) { return t.members.some(function (m) { return m.id === id; }); });
    });
    if (also.length && !window.confirm(e.name + ' : la case « ' + flagName(ev) + ' » sert aussi à ' + also.map(function (o) { return o.code; }).join(', ')
      + '. La passer à Non le retire aussi de ' + (also.length > 1 ? 'ces épreuves' : 'cette épreuve') + '. Continuer ?')) return;
    api('remove', { event: ev.code, id: id });
  }

  // ----- second shoots -----
  function viewSeconds() {
    var list = seconds().sort(function (a, b) { return a.licence.localeCompare(b.licence) || a.session - b.session; });
    var bad = secondsWithFlags();
    var yn = function (v) { return v ? '<span class="eq-pill bad">Oui</span>' : '<span class="eq-pill">Non</span>'; };
    return '<div class="eq-card"><div class="eq-ph"><b>Autres tirs</b>' + (bad.length && canWrite('part') ? '<button type="button" class="eq-btn" data-fixsec>Enlever les cases équipe des ' + bad.length + ' autre(s) tir(s)</button>' : '') + '</div>'
      + '<p class="eq-small eq-tight">Même règle que la Vérification des Participants FFTA : pour une même licence dans une même arme × classe, seul le départ le plus bas compte. Les départs suivants sont des autres tirs : ils ne doivent avoir ni « Tir par Équipe », ni « Épreuve par Équipe », ni « Épreuve Équipe Mixte ». Une même licence dans une autre arme est un premier tir.</p>'
      + (list.length ? (bad.length ? '' : '<div class="eq-note ok">Aucun autre tir n’a de case équipe.</div>') : '<div class="eq-note ok">Aucun autre tir dans cette compétition.</div>')
      + (list.length ? '<div class="eq-scroll"><table class="eq-table"><thead><tr><th>Licence</th><th>Archer</th><th>Arme × classe</th><th class="c">Premier départ</th><th class="c">Ce départ</th><th class="c">Tir par Équipe</th><th class="c">Épreuve par Équipe</th><th class="c">Épreuve Équipe Mixte</th></tr></thead><tbody>'
        + list.map(function (e) {
          return '<tr><td class="num">' + esc(e.licence) + '</td><td><b>' + esc(e.name) + '</b></td><td>' + esc(divName(e.div)) + ' ' + esc(e.cls) + '</td><td class="c num">' + e.second + '</td><td class="c num">' + e.session + '</td>'
            + '<td class="c">' + yn(e.cl) + '</td><td class="c">' + yn(e.fe) + '</td><td class="c">' + yn(e.mx) + '</td></tr>';
        }).join('') + '</tbody></table></div>' : '') + '</div>';
  }

  // ----- prints -----
  function viewPrint() {
    if (!S.events.length) return '<div class="eq-note">Aucune épreuve par équipe à imprimer.</div>';
    var opts = '<option value="">Toutes les épreuves</option>' + S.events.map(function (e) { return '<option value="' + esc(e.code) + '">' + esc(e.code) + ' · ' + esc(e.name) + '</option>'; }).join('');
    return '<div class="eq-card"><div class="eq-ph"><b>Impressions</b></div>'
      + '<div class="eq-row"><label class="eq-small">Épreuve <select class="eq-sel" id="eq-prev">' + opts + '</select></label></div>'
      + '<div class="eq-row eq-print"><button type="button" class="eq-btn ghost" data-pdf="list">Liste des équipes (PDF)</button>'
      + '<button type="button" class="eq-btn ghost" data-pdf="ranking">Classement des équipes (PDF)</button></div>'
      + '<p class="eq-small">La liste donne tous les archers de chaque équipe ; le classement, le score de chaque archer avec une * sur ceux qui ne comptent pas dans le total. Les deux sont aussi dans le menu Impressions d’Ianseo. Mise en page d’Ianseo (en-tête de la compétition, logos).</p></div>';
  }

  // ---------- events ----------
  root.addEventListener('click', function (ev) {
    var b = ev.target.closest('button, [data-arch]');
    if (!b || b.disabled || busy) return;
    var d = b.dataset;
    if (d.tab) { tab = d.tab; msg = null; picked = null; return draw(); }
    if (b.hasAttribute('data-toggle')) {
      msg = null; tab = 'events';
      if (S.events.length) { disableAsk = true; wiz = null; } else { wiz = newWizard(); disableAsk = false; }
      return draw();
    }
    if (b.hasAttribute('data-wiz')) { wiz = newWizard(); disableAsk = false; msg = null; return draw(); }
    if (b.hasAttribute('data-wcancel')) { wiz = null; return draw(); }
    if (b.hasAttribute('data-wprev')) { wiz.step--; wiz.err = ''; return draw(); }
    if (b.hasAttribute('data-wnext')) return wizardNext();
    if (d.wn) { wiz.n = Math.max(wiz.mixed ? 2 : 1, Math.min(12, wiz.n + Number(d.wn))); return draw(); }
    if (d.wrow) {
      var keys = S.profiles.classes.filter(function (c) {
        return allowed({ id: d.wrow }, c) && (!wiz.mixed || c.sex === 0 || c.sex === 1);
      }).map(function (c) { return d.wrow + '|' + c.id; });
      var all = keys.every(function (k) { return wiz.prof.indexOf(k) >= 0; });
      wiz.prof = wiz.prof.filter(function (k) { return keys.indexOf(k) < 0; });
      if (!all) wiz.prof = wiz.prof.concat(keys);
      return draw();
    }
    if (b.hasAttribute('data-disable-no')) { disableAsk = false; return draw(); }
    if (b.hasAttribute('data-disable-go')) { disableAsk = false; return api('disable', {}, { deleteEvents: disableDelEv }); }
    if (d.see) { curEv = d.see; tab = 'teams'; msg = null; return draw(); }
    if (d.delev) {
      if (window.confirm('Supprimer l’épreuve ' + d.delev + ' de Ianseo, avec ses règles et ses équipes ? Les cases des archers ne changent pas.')) api('deleteEvent', { event: d.delev });
      return;
    }
    if (b.hasAttribute('data-recalc')) return api('recalc');
    if (d.arch) { var id = Number(d.arch); picked = picked === id ? null : id; return draw(); }
    if (d.addhere) return addToTeam(picked, Number(d.addhere));
    if (d.remove) return removeFromTeam(Number(d.remove));
    if (d.delteam) return api('deleteTeam', { event: curEv, co: d.delteam });
    if (b.hasAttribute('data-newteam')) {
      var code = document.getElementById('eq-ntcode').value, name = document.getElementById('eq-ntname').value;
      return api('createTeam', { event: curEv }, { code: code, name: name });
    }
    if (b.hasAttribute('data-fixsec')) return api('fixSeconds');
    if (d.pdf) {
      var e = document.getElementById('eq-prev');
      window.open(CFG.export + '?type=' + d.pdf + (e && e.value ? '&event=' + encodeURIComponent(e.value) : ''), '_blank');
    }
  });
  root.addEventListener('keydown', function (ev) {
    var a = ev.target.closest && ev.target.closest('[data-arch]');
    if (a && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); a.click(); }
  });
  root.addEventListener('input', function (ev) {
    var t = ev.target;
    if (t.dataset.w && wiz) wiz[t.dataset.w] = t.value;
  });
  root.addEventListener('change', function (ev) {
    var t = ev.target, d = t.dataset;
    if (d.wmix !== undefined) { wiz.mixed = d.wmix === '1'; if (wiz.mixed && wiz.n % 2) wiz.n++; return draw(); }
    if (d.wf) { wiz.field = Number(d.wf); return; }
    if (d.wp) { var i = wiz.prof.indexOf(d.wp); if (t.checked && i < 0) wiz.prof.push(d.wp); if (!t.checked && i >= 0) wiz.prof.splice(i, 1); return; }
    if (t.hasAttribute('data-delevall')) { disableDelEv = t.checked; return; }
    if (t.hasAttribute('data-evsel')) { curEv = t.value; picked = null; msg = null; return draw(); }
  });
  root.addEventListener('keyup', function (ev) {
    if (ev.key === 'Enter' && wiz && ev.target.dataset && ev.target.dataset.w) wizardNext();
  });

  // drag and drop
  root.addEventListener('dragstart', function (ev) {
    var a = ev.target.closest && ev.target.closest('[data-arch]');
    if (!a) return;
    ev.dataTransfer.setData('text/plain', a.dataset.arch);
    ev.dataTransfer.effectAllowed = 'move';
  });
  root.addEventListener('dragover', function (ev) {
    var t = ev.target.closest && ev.target.closest('[data-team]');
    if (!t) return;
    ev.preventDefault();
    t.classList.add('over');
  });
  root.addEventListener('dragleave', function (ev) {
    var t = ev.target.closest && ev.target.closest('[data-team]');
    if (t && !t.contains(ev.relatedTarget)) t.classList.remove('over');
  });
  root.addEventListener('drop', function (ev) {
    var t = ev.target.closest && ev.target.closest('[data-team]');
    if (!t) return;
    ev.preventDefault();
    t.classList.remove('over');
    var id = Number(ev.dataTransfer.getData('text/plain'));
    if (id && !busy) addToTeam(id, Number(t.dataset.team));
  });

  api('state').then(function (d) { if (d.ok) msg = null; draw(); });
})();
