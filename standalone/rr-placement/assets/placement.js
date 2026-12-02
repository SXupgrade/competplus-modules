/* Placement des poules — screen. Plain JS, no build step. */
(function () {
  'use strict';
  var C = window.RRPLACE || {};
  var app = document.getElementById('rrp-app');
  var S = { data: null, ev: null, order: [], view: 'mine', pick: null, dirty: false, msg: null, paste: false, pasteInfo: null, busy: false };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function b64(obj) {
    var s = unescape(encodeURIComponent(JSON.stringify(obj)));
    return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  function api(action, params, body) {
    var q = ['action=' + encodeURIComponent(action), 't=' + Date.now()];
    Object.keys(params || {}).forEach(function (k) { q.push(k + '=' + encodeURIComponent(params[k])); });
    if (body) q.push('p=' + b64(body));
    if (action !== 'state') q.push('token=' + encodeURIComponent(C.token || ''));
    return fetch(C.api + '?' + q.join('&'), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) {
        return r.json().catch(function () { return { ok: false, message: 'Réponse illisible du serveur (' + r.status + ').' }; });
      })
      .catch(function () { return { ok: false, message: 'Le serveur Ianseo ne répond pas.' }; });
  }

  function load(team, code) {
    var p = {};
    if (code) { p.event = code; p.team = team; }
    return api('state', p).then(function (d) {
      if (!d.ok) { app.innerHTML = '<div class="rrp-card" role="alert">' + esc(d.message) + '</div>'; return; }
      S.data = d;
      setEvent(d.event || null);
      if (S.ev) {
        try { history.replaceState(null, '', '?team=' + S.ev.team + '&event=' + encodeURIComponent(S.ev.code)); } catch (e) { /* ignore */ }
      }
      draw();
    });
  }
  function setEvent(ev) {
    S.ev = ev;
    S.order = ev ? ev.order.slice() : [];
    S.dirty = false;
    S.pick = null;
    S.pasteInfo = null;
    S.pasteText = '';
    S.paste = false;
  }

  function poolMap() {
    var m = {};
    (S.ev ? S.ev.pool : []).forEach(function (p) { m[p.key] = p; });
    return m;
  }
  function orderFor(view) { return view === 'ianseo' ? S.ev.ianseo : S.order; }
  function nameOf(pool, key) { return key && pool[key] ? pool[key].name : ''; }

  function sameAsCurrent() {
    var ev = S.ev;
    return ev.slots.every(function (s) { return (S.order[s.rank - 1] || '') === s.current; });
  }

  /* ---------- drawing ---------- */
  function draw() {
    var d = S.data;
    if (!d) return;
    var h = '<div class="rrp-top"><h2>Placement des poules</h2>';
    if (d.events.length) {
      h += '<label class="rrp-small">Épreuve <select class="rrp-sel" data-ev aria-label="Épreuve">' + d.events.map(function (e) {
        var v = e.team + '|' + e.code;
        var on = S.ev && S.ev.team === e.team && S.ev.code === e.code;
        return '<option value="' + esc(v) + '"' + (on ? ' selected' : '') + '>' + esc(e.name) + (e.team ? ' (équipes)' : ' (individuel)') + '</option>';
      }).join('') + '</select></label>';
    }
    h += '<span class="rrp-status">' + esc(d.tournament.code) + ' · ' + esc(d.tournament.name) + '</span></div>';
    if (S.msg) h += '<p class="rrp-msg ' + (S.msg.ok ? 'ok' : 'bad') + '" role="status">' + esc(S.msg.text) + '</p>';
    if (!d.events.length) {
      h += '<div class="rrp-card"><b>Aucun round robin à placer dans cette compétition.</b><p class="rrp-muted">Le module place le premier niveau d’un round robin dont les places attendent le classement des qualifications. Réglez d’abord le round robin dans Ianseo (Compétition › Round robin › Paramétrage puis Affectation de groupe).</p></div>';
      app.innerHTML = h;
      return;
    }
    var ev = S.ev;
    var lev = ev.level;
    var pool = poolMap();
    var places = ev.slots.length;
    h += '<div class="rrp-bar"><span class="rrp-small">' + esc(lev.name || 'Niveau 1') + ' · ' + lev.groups + ' poule' + (lev.groups > 1 ? 's' : '') + ' de ' + lev.size
      + (lev.rounds ? ' · ' + lev.rounds + ' tours' : '') + ' · ' + places + ' places</span>'
      + '<div class="rrp-seg" role="group" aria-label="Ordre affiché">'
      + '<button type="button" data-view="mine" aria-pressed="' + (S.view === 'mine') + '">Mon ordre</button>'
      + '<button type="button" data-view="ianseo" aria-pressed="' + (S.view === 'ianseo') + '"' + (ev.hasQual ? '' : ' disabled title="Pas encore de classement de qualification"') + '>Ianseo (qualifs)</button></div></div>';

    h += notes(ev, pool);

    // seeds
    var ro = !d.canWrite || d.locked || blocked(ev);
    h += '<div class="rrp-cols"><section class="rrp-card rrp-panel" aria-label="Têtes de série"><div class="rrp-ph"><b>Têtes de série</b>'
      + (ro ? '' : '<button type="button" class="rrp-btn ghost sm" data-paste aria-expanded="' + S.paste + '">Coller une liste</button>') + '</div>';
    if (S.paste && !ro) {
      h += '<div class="rrp-pastebox"><textarea class="rrp-paste" id="rrp-paste" aria-label="Liste collée" placeholder="1&#9;1304008&#9;Les Archers de Démo&#10;2&#9;Compagnie d’Exemple">' + esc(S.pasteText || '') + '</textarea>'
        + '<p class="rrp-small">Une ' + (ev.team ? 'équipe' : 'personne') + ' par ligne : le rang, puis ' + (ev.team ? 'le code club ou le nom du club' : 'la licence ou le nom') + ' (copié d’un tableur). Les lignes reconnues prennent ce rang, les autres restent à la suite.</p>'
        + '<div class="rrp-row"><button type="button" class="rrp-btn sm" data-parse>Reconnaître</button><button type="button" class="rrp-btn link sm" data-paste>Fermer</button></div>';
      if (S.pasteInfo) {
        h += '<p class="rrp-small ' + (S.pasteInfo.unknown.length ? 'rrp-warn' : 'rrp-ok') + '">' + S.pasteInfo.matched + ' ligne(s) reconnue(s).'
          + (S.pasteInfo.unknown.length ? ' Non reconnue(s) : ' + S.pasteInfo.unknown.map(esc).join(' · ') : '') + '</p>';
      }
      h += '</div>';
    }
    var list = orderFor(S.view);
    h += '<ol class="rrp-seeds" id="rrp-seeds">' + list.map(function (k, i) {
      var p = k ? (pool[k] || { name: k, code: '', qual: 0 }) : { name: '— place laissée vide —', code: '', qual: 0, empty: true };
      var out = i >= places;
      var moved = S.view === 'mine' && ev.hasQual && !p.empty && p.qual !== i + 1;
      return '<li class="rrp-seed' + (moved ? ' moved' : '') + (out ? ' out' : '') + (p.formed === false ? ' unformed' : '') + '" data-i="' + i + '"' + (ro || S.view !== 'mine' ? '' : ' draggable="true"') + '>'
        + '<span class="n">' + (i + 1) + '</span><span class="who"><b>' + esc(p.name) + '</b><small>' + esc([p.code, p.licence && p.licence !== p.code ? p.licence : '', p.club].filter(Boolean).join(' · ')) + '</small></span>'
        + '<span class="q">' + (p.empty ? 'exempt' : p.qual ? 'qualif ' + p.qual : (p.formed === false ? 'non formée' : 'sans rang')) + '</span>'
        + (ro || S.view !== 'mine' ? '<span></span>' : '<span class="mv"><button type="button" data-up="' + i + '" aria-label="Monter ' + esc(p.name) + '"' + (i === 0 ? ' disabled' : '') + '>▲</button><button type="button" data-down="' + i + '" aria-label="Descendre ' + esc(p.name) + '"' + (i === list.length - 1 ? ' disabled' : '') + '>▼</button></span>')
        + '</li>' + (i === places - 1 && list.length > places ? '<li class="rrp-cut">Hors poules (au-delà de ' + places + ' places)</li>' : '');
    }).join('') + '</ol>';
    if (!ro && S.view === 'mine') h += '<p class="rrp-small rrp-hint">Glissez une ligne ou utilisez les flèches. Dans les poules, cliquez deux places pour échanger leurs occupants.</p>';
    h += '</section>';

    // groups
    var groups = {};
    ev.slots.forEach(function (s) { (groups[s.group] = groups[s.group] || []).push(s); });
    var changed = 0;
    var gh = Object.keys(groups).sort(function (a, b) { return a - b; }).map(function (g, gi) {
      var slots = groups[g].sort(function (a, b) { return a.item - b.item; });
      var byItem = {};
      var rows = slots.map(function (s) {
        var k = list[s.rank - 1] || '';
        byItem[s.item] = k;
        var diff = k !== s.current;
        if (diff) changed++;
        var picked = S.pick === s.rank;
        return '<tr class="' + (picked ? 'picked' : '') + '"><td class="p">' + s.item + '</td><td>'
          + (ro || S.view !== 'mine' ? '' : '<button type="button" class="rrp-slot" data-slot="' + s.rank + '" aria-pressed="' + picked + '" aria-label="Place ' + s.item + ' : ' + esc(nameOf(pool, k) || 'vide') + '">')
          + (k ? '<b>' + esc(nameOf(pool, k)) + '</b>' : '<i class="rrp-muted">vide</i>') + ' <span class="was">tête n° ' + s.rank + '</span>'
          + (ro || S.view !== 'mine' ? '' : '</button>')
          + (diff ? '<div class="was chg">' + (s.current ? 'dans Ianseo : ' + esc(nameOf(pool, s.current)) : 'vide dans Ianseo') + '</div>' : '')
          + '</td></tr>';
      }).join('');
      var pairs = (lev.firstRound[g] || []).map(function (pr) {
        return esc(nameOf(pool, byItem[pr[0]]) || 'exempt') + ' – ' + esc(nameOf(pool, byItem[pr[1]]) || 'exempt');
      });
      return '<div class="rrp-group"><div class="rrp-gh g' + (gi % 6) + '"><span>' + esc(groupName(slots[0].groupName, g)) + '</span><span>' + slots.length + ' places</span></div>'
        + '<table><tbody>' + rows + '</tbody></table>'
        + (pairs.length ? '<div class="rrp-r1"><b>1er tour :</b> ' + pairs.join(' · ') + '</div>' : '') + '</div>';
    }).join('');
    h += '<section class="rrp-card rrp-panel" aria-label="Poules obtenues"><div class="rrp-ph"><b>Poules obtenues</b><span class="rrp-small">'
      + (S.view === 'mine' ? (changed ? changed + ' place(s) différente(s) du placement actuel d’Ianseo' : 'identique au placement actuel d’Ianseo') : 'ce que donneraient les qualifications')
      + '</span></div><div class="rrp-groups">' + gh + '</div></section></div>';

    // actions
    if (!ro) {
      var same = sameAsCurrent();
      h += '<div class="rrp-bar rrp-actions"><button type="button" class="rrp-btn" data-apply' + (S.busy ? ' disabled' : '') + '>' + (same && ev.saved.appliedAt ? 'Réappliquer ce placement' : 'Appliquer ce placement') + '</button>'
        + '<button type="button" class="rrp-btn ghost" data-save' + (S.busy || !S.dirty ? ' disabled' : '') + '>Enregistrer l’ordre sans appliquer</button>'
        + (ev.hasQual ? '<button type="button" class="rrp-btn ghost" data-ianseo' + (S.busy ? ' disabled' : '') + '>Revenir au placement d’Ianseo</button>' : '')
        + '<span class="rrp-small">' + (S.dirty ? 'Modifié, pas encore enregistré.' : (ev.saved.appliedAt ? 'Appliqué le ' + esc(fmt(ev.saved.appliedAt)) + '.' : (ev.saved.at ? 'Ordre enregistré le ' + esc(fmt(ev.saved.at)) + ', pas encore appliqué.' : 'Rien d’enregistré pour cette épreuve.'))) + '</span></div>';
    }
    app.innerHTML = h;
  }

  function groupName(name, g) {
    // Ianseo names new groups in English ("Group 1") until they are renamed
    var m = /^\s*group\s+(\d+)\s*$/i.exec(name || '');
    return !name || m ? 'Poule ' + (m ? m[1] : g) : name;
  }
  function blocked(ev) { return ev.started.matches > 0 || ev.started.ranked > 0; }

  function notes(ev, pool) {
    var d = S.data;
    var h = '';
    if (!d.canWrite) h += '<p class="rrp-note">Votre compte Ianseo peut consulter les poules, pas les modifier (droit « Round robin »).</p>';
    if (d.locked) h += '<p class="rrp-note">Les qualifications sont verrouillées dans Ianseo : déverrouillez-les (Compétition › Verrouillage) pour changer les poules.</p>';
    if (blocked(ev)) {
      var rounds = ev.started.rounds.map(function (r) { return 'poule ' + r.group + ' tour ' + r.round; }).join(', ');
      h += '<div class="rrp-note bad"><b>Placement figé : des rencontres de ce niveau ont déjà commencé</b>'
        + (rounds ? ' (' + esc(rounds) + ')' : '') + '. Changer une équipe de place fausserait les scores saisis. Pour pouvoir changer, effacez ces scores dans Ianseo (Matchs de Poules › saisie des scores) ou annulez l’affectation (Matchs de Poules › Gestion de l’état des événements Round Robin).</div>';
    }
    if (ev.drift && !blocked(ev)) {
      h += '<div class="rrp-note warn"><b>' + (ev.drift.byIanseo ? 'Ianseo a réaffecté ces poules d’après les qualifications' : 'Les poules ont changé dans Ianseo')
        + '</b> depuis votre placement du ' + esc(fmt(ev.drift.appliedAt)) + ' (' + ev.drift.places + ' place(s)). '
        + (d.canWrite && !d.locked ? '<button type="button" class="rrp-btn sm" data-reapply>Réappliquer mon ordre</button>' : '') + '</div>';
    }
    var formed = ev.pool.filter(function (p) { return p.formed !== false; }).length;
    if (formed < ev.slots.length) {
      h += '<div class="rrp-note">' + (ev.team
        ? '<b>' + formed + ' équipe(s) formée(s) pour ' + ev.slots.length + ' places.</b> Ianseo ne connaît une équipe que lorsqu’il l’a formée. Pour une équipe manquante : inscrivez ses archers avec la participation « équipes » cochée et la bonne catégorie, puis Qualifications › « Création des Équipes » (ou saisissez leurs scores). Rechargez ensuite cette page.'
        : '<b>' + formed + ' archer(s) dans l’épreuve pour ' + ev.slots.length + ' places.</b> Un archer manquant doit être inscrit avec la participation à l’épreuve individuelle cochée.')
        + ' Les places sans occupant restent vides (exempt).</div>';
    }
    if (!ev.assigned && !blocked(ev) && d.canWrite) {
      h += '<p class="rrp-note info">Le premier niveau n’est pas encore affecté dans Ianseo : appliquer le placement l’affecte, et la saisie des scores des poules s’ouvre.</p>';
    }
    return h;
  }

  function fmt(s) {
    var m = /^(\d{4})-(\d\d)-(\d\d) (\d\d):(\d\d)/.exec(s || '');
    return m ? m[3] + '/' + m[2] + '/' + m[1] + ' à ' + m[4] + 'h' + m[5] : s;
  }

  /* ---------- actions ---------- */
  function move(i, j) {
    if (j < 0 || j >= S.order.length || i === j) return;
    var k = S.order.splice(i, 1)[0];
    S.order.splice(j, 0, k);
    S.dirty = true;
    S.msg = null;
    draw();
  }
  function swapSeeds(a, b) {
    var i = a - 1, j = b - 1;
    while (S.order.length <= Math.max(i, j)) S.order.push('');
    var t = S.order[i]; S.order[i] = S.order[j]; S.order[j] = t;
    S.order = trimEmpty(S.order);
    S.dirty = true;
    S.msg = null;
  }
  function trimEmpty(list) {
    // an empty seed is a place left empty on purpose (a bye); only trailing ones go
    var out = list.slice();
    while (out.length && !out[out.length - 1]) out.pop();
    return out;
  }
  function run(action, body, confirmText) {
    if (confirmText && !window.confirm(confirmText)) return;
    S.busy = true;
    draw();
    api(action, { team: S.ev.team, event: S.ev.code }, body).then(function (r) {
      S.busy = false;
      S.msg = { ok: !!r.ok, text: r.message || (r.ok ? 'Fait.' : 'Échec.') };
      if (r.ok && r.event) setEvent(r.event);
      draw();
    });
  }
  function cleanOrder() { return trimEmpty(S.order); }

  app.addEventListener('click', function (e) {
    var b = e.target.closest('button, [data-slot]');
    if (!b || b.disabled) return;
    if (b.dataset.view) { S.view = b.dataset.view; S.pick = null; draw(); return; }
    if (b.dataset.up !== undefined) { var i = +b.dataset.up; move(i, i - 1); return; }
    if (b.dataset.down !== undefined) { var j = +b.dataset.down; move(j, j + 1); return; }
    if (b.hasAttribute('data-paste')) { S.paste = !S.paste; draw(); if (S.paste) { var t = document.getElementById('rrp-paste'); if (t) t.focus(); } return; }
    if (b.hasAttribute('data-parse')) {
      var ta = document.getElementById('rrp-paste');
      S.pasteText = ta ? ta.value : '';
      api('parse', { team: S.ev.team, event: S.ev.code }, { text: S.pasteText, order: cleanOrder() }).then(function (r) {
        if (!r.ok) { S.msg = { ok: false, text: r.message }; draw(); return; }
        S.order = r.order;
        S.pasteInfo = { matched: r.matched, unknown: r.unknown || [] };
        S.dirty = true;
        S.view = 'mine';
        draw();
      });
      return;
    }
    if (b.dataset.slot) {
      var r = +b.dataset.slot;
      if (S.pick === null) { S.pick = r; draw(); return; }
      if (S.pick !== r) swapSeeds(S.pick, r);
      S.pick = null;
      draw();
      return;
    }
    if (b.hasAttribute('data-apply')) {
      run('apply', { order: cleanOrder() }, 'Écrire ce placement dans les poules d’Ianseo ?');
      return;
    }
    if (b.hasAttribute('data-reapply')) {
      run('apply', { order: S.ev.order }, 'Réécrire votre ordre enregistré dans les poules d’Ianseo ?');
      return;
    }
    if (b.hasAttribute('data-save')) { run('save', { order: cleanOrder() }); return; }
    if (b.hasAttribute('data-ianseo')) {
      run('ianseo', null, 'Remettre le placement d’Ianseo (ordre des qualifications) ? Votre ordre enregistré sera remplacé.');
    }
  });
  app.addEventListener('change', function (e) {
    if (e.target.matches('[data-ev]')) {
      if (S.dirty && !window.confirm('Votre ordre modifié n’est pas enregistré. Changer d’épreuve quand même ?')) { draw(); return; }
      var v = e.target.value.split('|');
      S.msg = null;
      load(+v[0], v.slice(1).join('|'));
    }
  });
  app.addEventListener('input', function (e) {
    if (e.target.id === 'rrp-paste') S.pasteText = e.target.value;
  });

  // drag and drop of the seeds
  var dragFrom = null;
  app.addEventListener('dragstart', function (e) {
    var li = e.target.closest && e.target.closest('.rrp-seed[draggable]');
    if (!li) return;
    dragFrom = +li.dataset.i;
    li.classList.add('dragging');
    try { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(dragFrom)); } catch (err) { /* ignore */ }
  });
  app.addEventListener('dragover', function (e) {
    var li = e.target.closest && e.target.closest('.rrp-seed[draggable]');
    if (li && dragFrom !== null) { e.preventDefault(); app.querySelectorAll('.rrp-seed.over').forEach(function (x) { x.classList.remove('over'); }); li.classList.add('over'); }
  });
  app.addEventListener('drop', function (e) {
    var li = e.target.closest && e.target.closest('.rrp-seed[draggable]');
    if (!li || dragFrom === null) return;
    e.preventDefault();
    var to = +li.dataset.i;
    var from = dragFrom;
    dragFrom = null;
    move(from, to);
  });
  app.addEventListener('dragend', function () { dragFrom = null; app.querySelectorAll('.rrp-seed.over, .rrp-seed.dragging').forEach(function (x) { x.classList.remove('over', 'dragging'); }); });

  window.addEventListener('beforeunload', function (e) { if (S.dirty) { e.preventDefault(); e.returnValue = ''; } });

  load(C.team, C.event);
})();
