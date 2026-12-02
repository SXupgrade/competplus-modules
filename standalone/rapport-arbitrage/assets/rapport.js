/* Rapport d'arbitrage — screen. Questions and answers come from api.php (Ianseo's FinalReportQ /
   FinalReportA); every change is saved on its own after a short pause. */
(function () {
  'use strict';
  const C = window.RAR || {};
  const root = document.getElementById('rar-app');
  if (!root) return;
  root.innerHTML = '<p class="rar-muted">Chargement des données…</p>';

  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const b64 = (o) => btoa(unescape(encodeURIComponent(JSON.stringify(o)))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const S = { data: null, values: {}, fromIanseo: {}, dirty: {}, status: '', timer: 0, saving: false };

  function fail(msg) {
    root.innerHTML = `<div class="rar-card" role="alert"><b>Le rapport n’a pas pu s’afficher.</b><p>${esc(msg)}</p><button type="button" class="rar-btn" onclick="location.reload()">Recharger</button></div>`;
  }
  async function call(params) {
    const qs = new URLSearchParams(params);
    let res;
    try { res = await fetch((C.api || './api.php') + '?' + qs, { credentials: 'same-origin', headers: { Accept: 'application/json' } }); }
    catch (e) { throw new Error('Réseau indisponible : ' + e.message); }
    let d;
    try { d = await res.json(); } catch (e) { throw new Error('Réponse illisible du serveur (HTTP ' + res.status + ').'); }
    if (!d.ok) throw new Error(d.message || 'Erreur HTTP ' + res.status);
    return d;
  }

  // ── Values ──────────────────────────────────────────────────────────────
  function init(state) {
    S.data = state;
    S.values = {};
    S.fromIanseo = {};
    state.questions.forEach((q) => {
      if (q.type < 0) return;
      if (Object.prototype.hasOwnProperty.call(state.answers, q.id)) S.values[q.id] = state.answers[q.id];
      else if (q.prefill) { S.values[q.id] = q.prefill; S.fromIanseo[q.id] = true; }
      else S.values[q.id] = '';
    });
  }
  function set(id, v) {
    if (!S.data.canWrite) return;
    S.values[id] = v;
    S.dirty[id] = true;
    delete S.fromIanseo[id];
    scheduleSave();
  }
  function scheduleSave() {
    S.status = 'pending';
    drawStatus();
    clearTimeout(S.timer);
    S.timer = setTimeout(save, 700);
  }
  async function save() {
    if (S.saving) { scheduleSave(); return; }
    const answers = {};
    Object.keys(S.dirty).forEach((id) => { answers[id] = S.values[id]; });
    // Values taken from Ianseo are written with the first save, so Ianseo's screen shows them too.
    Object.keys(S.fromIanseo).forEach((id) => { answers[id] = S.values[id]; });
    if (!Object.keys(answers).length) { S.status = ''; drawStatus(); return; }
    S.saving = true;
    S.dirty = {};
    S.status = 'saving';
    drawStatus();
    try {
      const r = await call({ action: 'save', token: C.token || '', p: b64({ answers }) });
      S.data.answers = r.answers;
      Object.keys(answers).forEach((id) => delete S.fromIanseo[id]);
      S.status = 'saved';
      S.savedAt = new Date();
    } catch (e) {
      Object.keys(answers).forEach((id) => { S.dirty[id] = true; });
      S.status = 'error';
      S.error = e.message;
    } finally { S.saving = false; drawStatus(); draw(); }
  }

  // ── Drawing helpers ─────────────────────────────────────────────────────
  const Q = () => S.data.questions;
  const qById = (id) => Q().find((q) => q.id === id);
  const ro = () => (S.data.canWrite ? '' : ' disabled');
  const tag = (id) => (S.fromIanseo[id] ? '<span class="rar-tag" title="Repris d’Ianseo, enregistré avec la prochaine modification">Ianseo</span>' : '');
  const isDone = (q) => q.type >= 0 && String(S.values[q.id] || '') !== '';

  function input(q) {
    const v = S.values[q.id] == null ? '' : String(S.values[q.id]);
    const id = 'q-' + q.id;
    if (q.type === 1) return `<textarea id="${id}" class="rar-input" data-q="${q.id}" rows="${q.id.indexOf('FW') === 0 ? 4 : 2}"${ro()}>${esc(v)}</textarea>`;
    if (q.type === 2) {
      return `<div class="rar-seg" role="group" aria-label="${esc(q.question)}">${[['1', 'Oui'], ['0', 'Non']].map(([k, l]) => `<button type="button" data-set="${q.id}" data-v="${k}" aria-pressed="${v === k}"${ro()}>${l}</button>`).join('')}</div>`;
    }
    if (q.type === 3) {
      return `<div class="rar-seg wrap" role="group" aria-label="${esc(q.question)}">${q.options.map((o) => `<button type="button" data-set="${q.id}" data-v="${esc(o)}" aria-pressed="${v === o}"${ro()}>${esc(o)}</button>`).join('')}</div>`;
    }
    if (q.type === 4) {
      const chosen = v ? v.split('|') : [];
      return `<div class="rar-multi">${q.options.map((o) => `<label><input type="checkbox" data-multi="${q.id}" value="${esc(o)}"${chosen.indexOf(o) >= 0 ? ' checked' : ''}${ro()}> ${esc(o)}</label>`).join('')}</div>`;
    }
    const type = q.ui === 'date' ? 'date' : q.ui === 'number' ? 'number' : q.ui === 'time' ? 'time' : 'text';
    return `<input id="${id}" class="rar-input${q.ui ? ' ' + q.ui : ''}" type="${type}" data-q="${q.id}" value="${esc(v)}"${type === 'number' ? ' min="0"' : ''}${ro()}>`;
  }
  function field(q) {
    return `<label class="rar-l" for="q-${q.id}">${esc(q.question)} ${tag(q.id)}</label><div>${input(q)}</div>`;
  }

  function sectionHtml(sec, items) {
    if (!items.length) return '';
    const checks = items.filter((q) => q.ui === 'check');
    if (checks.length === items.length) {
      const done = checks.filter(isDone).length;
      return `<div class="rar-card rar-checks"><div class="rar-sh"><h3>${esc(sec.question)}</h3><span class="rar-muted num">${done} / ${checks.length}</span>
        ${S.data.canWrite ? `<button type="button" class="rar-btn ghost sm" data-allok="${sec.id}" title="Marque « Conforme » les points sans réponse">Reste conforme</button>` : ''}</div>
        ${checks.map((q) => {
          const v = S.values[q.id] || '';
          return `<div class="rar-crow${v === 'Non conforme' ? ' bad' : ''}"><span>${esc(q.question)}</span><div class="rar-seg tri" role="group" aria-label="${esc(q.question)}">
            ${[['Conforme', '✓', 'Conforme'], ['Non conforme', '✗', 'Non conforme'], ['N/A', 'N/A', 'Sans objet']].map(([o, l, t]) => `<button type="button" data-set="${q.id}" data-v="${o}" aria-pressed="${v === o}" title="${t}"${ro()}>${l}</button>`).join('')}</div></div>`;
        }).join('')}</div>`;
    }
    if (sec.id === 'FC') {
      const dist = items.filter((q) => q.id < 'FC11');
      const lanes = items.filter((q) => q.id >= 'FC11');
      const tbl = (list, head) => `<table class="rar-mini"><thead><tr><th>${head}</th><th>Mesure</th></tr></thead><tbody>${list.map((q) => `<tr><th scope="row">${esc(q.short)}</th><td>${input(q)}</td></tr>`).join('')}</tbody></table>`;
      return `<div class="rar-card"><div class="rar-sh"><h3>${esc(sec.question)}</h3></div><div class="rar-two">${tbl(dist, 'Distance')}${tbl(lanes, 'Couloirs et lignes')}</div></div>`;
    }
    if (sec.id === 'FU') {
      const grid = items.filter((q) => q.day);
      const rest = items.filter((q) => !q.day);
      let table = '';
      if (grid.length) {
        const rows = [];
        grid.forEach((q) => { if (rows.indexOf(q.row) < 0) rows.push(q.row); });
        table = `<div class="rar-scroll"><table class="rar-mini sched"><thead><tr><th>Départs</th>${[1, 2, 3, 4].map((d) => `<th>${d}</th>`).join('')}</tr></thead><tbody>
          ${rows.map((r) => `<tr><th scope="row">${esc(r)}</th>${[1, 2, 3, 4].map((d) => { const q = grid.find((x) => x.row === r && x.day === d); return `<td>${q ? input(q) : ''}</td>`; }).join('')}</tr>`).join('')}</tbody></table></div>
          <p class="rar-muted small">Joindre la feuille du directeur des tirs.</p>`;
      }
      return `<div class="rar-card"><div class="rar-sh"><h3>${esc(sec.question)}</h3></div><div class="rar-form">${rest.map(field).join('')}</div>${table}</div>`;
    }
    const wide = sec.id === 'FW';
    return `<div class="rar-card${wide ? ' wide' : ''}"><div class="rar-sh"><h3>${esc(sec.question)}</h3></div><div class="rar-form${wide ? ' stack' : ''}">${items.map(field).join('')}</div></div>`;
  }

  function draw() {
    if (!S.data) return;
    const focus = document.activeElement && document.activeElement.id;
    const sections = [];
    let cur = null;
    Q().forEach((q) => {
      if (q.type === -1) { cur = { sec: q, items: [] }; sections.push(cur); } else if (cur) cur.items.push(q);
    });
    const all = Q().filter((q) => q.type >= 0);
    const done = all.filter(isDone).length;
    const checks = all.filter((q) => q.ui === 'check');
    const bad = checks.filter((q) => S.values[q.id] === 'Non conforme').length;
    const t = S.data.tournament;
    const head = sections.filter((s) => /^F[A-E]$/.test(s.sec.id));
    const checkSecs = sections.filter((s) => /^F[F-T]$/.test(s.sec.id));
    const tail = sections.filter((s) => /^F[U-Z]$/.test(s.sec.id));
    root.innerHTML = `<div class="rar-top"><div><h2>${esc(S.data.title)}</h2><div class="rar-muted">${esc(t.name)} · ${esc(t.where || '')} · Commission nationale des arbitres — à adresser au PCRA dans les 48 h</div></div>
      <div class="rar-acts"><span id="rar-status" class="rar-status" aria-live="polite"></span>
        <a class="rar-btn" href="${esc(C.export || './export.php')}" target="_blank" rel="noopener">Imprimer (PDF)</a>
        <a class="rar-btn ghost" href="${esc((C.export || './export.php') + '?blank=1')}" target="_blank" rel="noopener">Formulaire vierge</a></div></div>
      ${S.data.locked ? '<p class="rar-note">Le rapport final est verrouillé dans Ianseo (Compétition › Sécurité) : lecture seule.</p>' : (!S.data.canWrite ? '<p class="rar-note">Lecture seule : votre compte n’a pas le droit « Rapport final » en écriture.</p>' : '')}
      <div class="rar-progress"><span><b class="num">${done}</b> / ${all.length} réponses</span>${checks.length ? `<span>${bad ? `<b class="bad">${bad}</b> point(s) non conforme(s) : à détailler dans « Observations »` : 'aucun point non conforme'}</span>` : ''}
        ${Object.keys(S.fromIanseo).length ? `<span><span class="rar-tag">Ianseo</span> ${Object.keys(S.fromIanseo).length} valeur(s) reprise(s) d’Ianseo, à vérifier</span>` : ''}</div>
      <div class="rar-grid">${head.map((s) => sectionHtml(s.sec, s.items)).join('')}</div>
      ${checkSecs.length ? `<h3 class="rar-h">Points à contrôler</h3><div class="rar-grid checks">${checkSecs.map((s) => sectionHtml(s.sec, s.items)).join('')}</div>` : ''}
      <div class="rar-grid">${tail.map((s) => sectionHtml(s.sec, s.items)).join('')}</div>`;
    drawStatus();
    if (focus) { const el = document.getElementById(focus); if (el) el.focus(); }
  }
  function drawStatus() {
    const el = document.getElementById('rar-status');
    if (!el) return;
    const txt = { pending: 'Modifications…', saving: 'Enregistrement…', saved: 'Enregistré' + (S.savedAt ? ' à ' + S.savedAt.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }) : ''), error: 'Non enregistré : ' + (S.error || '') }[S.status] || '';
    el.textContent = txt;
    el.className = 'rar-status ' + (S.status || '');
  }

  // ── Events ──────────────────────────────────────────────────────────────
  root.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-set],[data-allok]');
    if (!b || b.disabled) return;
    if (b.dataset.allok) {
      let found = false;
      let inSec = false;
      Q().forEach((q) => {
        if (q.type === -1) { inSec = q.id === b.dataset.allok; return; }
        if (inSec && q.ui === 'check' && !S.values[q.id]) { set(q.id, 'Conforme'); found = true; }
      });
      if (found) draw();
      return;
    }
    const id = b.dataset.set;
    const v = b.dataset.v;
    set(id, S.values[id] === v ? '' : v); // a second click clears the answer
    draw();
  });
  root.addEventListener('input', (ev) => {
    const el = ev.target;
    if (el.dataset.q) set(el.dataset.q, el.value);
  });
  root.addEventListener('change', (ev) => {
    const el = ev.target;
    if (el.dataset.multi) {
      const id = el.dataset.multi;
      const vals = Array.from(root.querySelectorAll(`[data-multi="${id}"]:checked`)).map((x) => x.value);
      set(id, vals.join('|'));
    }
    if (el.dataset.q) draw();
  });
  window.addEventListener('beforeunload', (e) => {
    if (S.status === 'pending' || S.status === 'saving') { e.preventDefault(); e.returnValue = ''; }
  });

  call({ action: 'state' }).then((r) => { init(r.state); draw(); }).catch((e) => fail(e.message));
})();
