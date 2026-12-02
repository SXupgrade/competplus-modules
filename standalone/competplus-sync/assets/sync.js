/* Synchro Compet+ — screen: links (tokens), flows (by hand or automatic), import preview,
   Quiver+ readiness, journal. Everything goes through api.php. */
(function () {
  'use strict';
  const C = window.CSYNC || {};
  const root = document.getElementById('cs-app');
  if (!root) return;
  root.innerHTML = '<p class="cs-muted">Chargement des données…</p>';

  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const b64 = (o) => btoa(unescape(encodeURIComponent(JSON.stringify(o)))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const S = { st: null, tab: 'links', busy: '', msg: null, plan: null, ticks: [], drafts: {} };
  try { S.tab = sessionStorage.getItem('cs.tab') || 'links'; } catch (e) { /* private mode */ }

  async function call(action, params) {
    const qs = new URLSearchParams(Object.assign({ action }, params || {}));
    if (action !== 'state') qs.set('token', C.token || '');
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), 90000);
    let res;
    try { res = await fetch((C.api || './api.php') + '?' + qs, { credentials: 'same-origin', signal: ctrl.signal }); }
    catch (e) { throw new Error(e.name === 'AbortError' ? 'Le serveur ne répond pas (90 s).' : 'Réseau indisponible : ' + e.message); }
    finally { clearTimeout(timer); }
    let d;
    try { d = await res.json(); } catch (e) { throw new Error('Réponse illisible du serveur (HTTP ' + res.status + ').'); }
    if (d.state) S.st = d.state;
    if (!d.ok) throw new Error(d.message || 'Erreur HTTP ' + res.status);
    return d;
  }
  async function run(key, fn, okText) {
    if (S.busy) return null;
    S.busy = key; S.msg = null; draw();
    try {
      const r = await fn();
      S.msg = okText ? { ok: true, text: typeof okText === 'function' ? okText(r) : okText } : null;
      return r;
    } catch (e) {
      S.msg = { ok: false, text: e.message };
      return null;
    } finally { S.busy = ''; draw(); }
  }

  // ── Helpers ─────────────────────────────────────────────────────────────
  const ago = (iso) => {
    if (!iso) return 'jamais';
    const s = Math.round((Date.now() - Date.parse(iso)) / 1000);
    if (s < 60) return 'à l’instant';
    if (s < 3600) return 'il y a ' + Math.round(s / 60) + ' min';
    if (s < 86400) return 'il y a ' + Math.round(s / 3600) + ' h';
    return new Date(iso).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
  };
  const time = (iso) => (iso ? new Date(iso).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '');
  const ro = () => (S.st && S.st.canWrite ? '' : ' disabled');
  const FLOWS = [
    ['import', 'Inscriptions → Ianseo', 'Nouveaux inscrits, changements, annulations', 'inscriptions', 'Aperçu'],
    ['targets', 'Cibles → inscriptions', 'Affectations des cibles, envoyées quand elles changent', 'inscriptions', 'Envoyer'],
    ['payments', 'Paiements ↔ inscriptions', 'Paiements en ligne repris dans la Greffe, encaissements de la Greffe envoyés', 'inscriptions', 'Synchroniser'],
    ['results', 'Résultats → resultats.competplus.fr', 'Épreuves, participants, scores et rangs des qualifications', 'results', 'Publier'],
  ];
  const linked = (kind) => Boolean(S.st.tokens[kind]);

  // ── Drawing ─────────────────────────────────────────────────────────────
  function draw() {
    const st = S.st;
    if (!st) return;
    const focus = document.activeElement && document.activeElement.id;
    const tabs = [['links', 'Liaisons'], ['sync', 'Synchroniser'], ['quiver', 'Quiver+'], ['log', 'Journal']];
    const auto = FLOWS.some(([f]) => st.cfg[f].on);
    root.innerHTML = `<div class="cs-top"><h2>Synchro Compet+</h2>
        <div class="cs-tabs" role="tablist">${tabs.map(([k, l]) => `<button type="button" role="tab" data-tab="${k}" aria-selected="${S.tab === k}">${l}${k === 'sync' && pendingCount() ? ` <span class="cs-badge">${pendingCount()}</span>` : ''}</button>`).join('')}</div>
        <span class="cs-status">${auto ? (st.cron.seen ? 'Tâche planifiée vue ' + ago(st.cron.seen) : 'Envois automatiques par cette page tant qu’elle reste ouverte') : 'Envois à la main'}</span></div>
      ${!st.canWrite ? '<p class="cs-note">Lecture seule : votre compte n’a pas le droit « Compétition » en écriture.</p>' : ''}
      ${S.msg ? `<p class="cs-msg ${S.msg.ok ? 'ok' : 'bad'}" role="status">${esc(S.msg.text)}</p>` : ''}
      <div class="cs-panel">${S.tab === 'sync' ? syncHtml() : S.tab === 'quiver' ? quiverHtml() : S.tab === 'log' ? logHtml() : linksHtml()}</div>`;
    if (focus) { const el = document.getElementById(focus); if (el) el.focus(); }
  }
  function pendingCount() {
    const p = S.plan || (S.st && S.st.pending);
    return p ? (p.change || []).length + (p.cancelled || []).length : 0;
  }

  function linkCard(kind, title, help, placeholder) {
    const st = S.st;
    const token = S.drafts[kind] != null ? S.drafts[kind] : st.tokens[kind];
    const ok = linked(kind);
    const checked = st.checked[kind];
    return `<div class="cs-card cs-link"><div class="cs-lh"><span class="cs-dot ${kind}"></span><b>${title}</b><span class="cs-pill ${ok ? 'ok' : 'off'}">${ok ? 'liée' : 'non liée'}</span></div>
      <p class="cs-muted cs-small">${help}</p>
      <div class="cs-row"><input id="tok-${kind}" class="cs-input mono" value="${esc(token)}" placeholder="${placeholder}" aria-label="${title} : jeton" autocomplete="off"${ro()}>
        <button type="button" class="cs-btn" data-save="${kind}"${ro()}>${S.busy === 'tok-' + kind ? 'Vérification…' : 'Vérifier et enregistrer'}</button></div>
      ${ok && checked ? `<p class="cs-small cs-ok">Vérifié ${ago(checked.at)} : ${esc(checked.description)}</p>` : ''}
      ${ok ? `<div><button type="button" class="cs-btn link sm" data-unlink="${kind}"${ro()}>Retirer la liaison</button></div>` : ''}</div>`;
  }
  function linksHtml() {
    const st = S.st;
    const q = st.quiver;
    const custom = st.urls.inscriptions !== st.defaultUrls.inscriptions || st.urls.results !== st.defaultUrls.results;
    return `<div class="cs-grid">${linkCard('inscriptions', 'inscriptions.competplus.fr', 'Code de synchro de la compétition : sur inscriptions, espace organisateur, onglet « Synchronisations ».', 'ex. Q7RX-2KMV-9PLT')}
      ${linkCard('results', 'resultats.competplus.fr', 'Jeton de publication : espace organisateur de resultats, ou « Publier depuis inscriptions ».', 'jeton de publication')}
      <div class="cs-card cs-link"><div class="cs-lh"><span class="cs-dot quiver"></span><b>Quiver+</b><span class="cs-pill ${q.ready ? 'ok' : 'warn'}">${q.ready ? 'prêt' : 'à préparer'}</span></div>
        <p class="cs-muted cs-small">Les téléphones se connectent à Compet+ installé sur ce Ianseo.</p>
        <div><button type="button" class="cs-btn ghost sm" data-tab="quiver">Voir l’onglet Quiver+</button></div></div></div>
      <p class="cs-muted cs-small">Ces jetons sont rangés au même endroit que dans Compet+ : un jeton saisi d’un côté sert aussi de l’autre.</p>
      <details class="cs-card cs-adv"${custom ? ' open' : ''}><summary>Tâche planifiée et réglages avancés</summary>
        <p class="cs-small">Pour les envois automatiques sans laisser cette page ouverte, lancez la tâche planifiée chaque minute (ou toutes les 5 minutes) :</p>
        <div class="cs-kv"><span>En ligne de commande (cron)</span><code class="cs-copy" data-copy="* * * * * ${esc(st.cron.command)}">* * * * * ${esc(st.cron.command)}</code>
          <span>Par une adresse (hébergement sans cron)</span><code class="cs-copy" data-copy="${esc(st.cron.url)}">${esc(st.cron.url) || '—'}</code>
          <span>Dernier passage</span><span>${st.cron.seen ? time(st.cron.seen) : 'jamais'}${st.canWrite ? ' <button type="button" class="cs-btn link sm" data-act="newKey">Changer la clé</button>' : ''}</span></div>
        <p class="cs-small cs-muted">Toucher le code ou l’adresse le copie. L’adresse contient une clé secrète : ne la publiez pas.</p>
        ${st.canRoot ? `<div class="cs-form"><label for="url-insc">Serveur inscriptions</label><input id="url-insc" class="cs-input mono" value="${esc(st.urls.inscriptions)}">
          <label for="url-res">Serveur resultats</label><input id="url-res" class="cs-input mono" value="${esc(st.urls.results)}"></div>
          <div class="cs-row"><button type="button" class="cs-btn ghost sm" data-act="saveUrls">Enregistrer les serveurs</button><span class="cs-small cs-muted">À ne changer que pour des essais (serveurs de test).</span></div>` : ''}
      </details>`;
  }

  function flowRow([flow, title, desc, needs, label]) {
    const st = S.st;
    const cfg = st.cfg[flow];
    const last = st.last[flow] || null;
    const missing = !linked(needs) ? (needs === 'results' ? 'Liez d’abord resultats.competplus.fr' : 'Liez d’abord inscriptions.competplus.fr') : (flow === 'payments' && !st.greffe ? 'Demande le module Greffe' : '');
    const every = [1, 2, 5, 10, 15, 30, 60, 120];
    return `<tr><td><b>${esc(title)}</b><div class="cs-small cs-muted">${esc(desc)}</div></td>
      <td>${last ? `<span class="cs-pill ${last.ok ? 'ok' : 'bad'}">${last.ok ? 'ok' : 'erreur'}</span> <span class="cs-small">${ago(last.at)}</span><div class="cs-small cs-muted">${esc(last.message)}</div>` : '<span class="cs-muted cs-small">jamais</span>'}</td>
      <td><label class="cs-switch"><input type="checkbox" data-auto="${flow}"${cfg.on ? ' checked' : ''}${missing ? ' disabled' : ro()}> automatique</label>
        <select class="cs-input cs-every" data-every="${flow}" aria-label="Rythme"${missing ? ' disabled' : ro()}>${every.map((m) => `<option value="${m}"${m === cfg.every ? ' selected' : ''}>${flow === 'targets' ? 'vérifier ' : ''}toutes les ${m < 60 ? m + ' min' : m / 60 + ' h'}</option>`).join('')}</select></td>
      <td class="cs-act">${missing ? `<span class="cs-small cs-muted">${missing}</span>` : `<button type="button" class="cs-btn${flow === 'import' ? '' : ' ghost'} sm" data-run="${flow}"${ro()}>${S.busy === flow ? '…' : label}</button>`}</td></tr>`;
  }
  function syncHtml() {
    const p = S.plan || S.st.pending;
    return `<div class="cs-card flush"><table class="cs-table"><thead><tr><th>Flux</th><th>Dernière fois</th><th>Automatique</th><th></th></tr></thead>
      <tbody>${FLOWS.map(flowRow).join('')}</tbody></table></div>
      <p class="cs-muted cs-small">En automatique, l’import ajoute seulement les nouveaux inscrits et crée les départs manquants : un changement sur un archer déjà dans Ianseo attend votre validation ci-dessous, une annulation est seulement signalée, rien n’est jamais supprimé.</p>
      ${p ? planHtml(p) : ''}`;
  }
  function planHtml(p) {
    const create = p.create || [];
    const change = p.change || [];
    const cancelled = p.cancelled || [];
    const skipped = p.skipped || [];
    const isPreview = Boolean(S.plan);
    const stats = [[create.length, 'nouveau(x) archer(s)'], [change.length, 'changement(s) à valider'], [cancelled.length, 'annulation(s)'], [skipped.length, 'non importable(s)']];
    if (isPreview && p.sessions && p.sessions.length) stats.unshift([p.sessions.length, 'départ(s) à créer']);
    const diff = (d) => d.map((x) => `${esc(x.field)} <s>${esc(x.from)}</s> → <ins>${esc(x.to)}</ins>`).join(' · ');
    return `<div class="cs-card cs-plan"><div class="cs-lh"><b>${isPreview ? 'Aperçu de l’import' : 'En attente depuis le dernier import automatique'}</b><span class="cs-muted cs-small">${ago(p.fetchedAt || p.at)}</span></div>
      <div class="cs-stats">${stats.map(([n, l]) => `<div class="cs-stat"><b class="num">${n}</b>${l}</div>`).join('')}${isPreview ? `<div class="cs-stat"><b class="num">${p.same || 0}</b>déjà à jour</div>` : ''}</div>
      ${isPreview && p.sessions && p.sessions.length ? `<p class="cs-small">Départs créés dans Ianseo : ${p.sessions.map((s) => esc(s.order + ' · ' + s.name)).join(', ')} (mêmes distances que le départ 1).</p>` : ''}
      ${create.length ? `<h4>Ajoutés</h4><ul class="cs-list">${create.map((r) => `<li><b>${esc(r.who)}</b> <span class="mono">${esc(r.licence)}</span> · ${esc(r.division + ' ' + r.cls)} · départ ${r.session}${r.target ? ' · cible ' + esc(r.target) : ''}</li>`).join('')}</ul>` : ''}
      ${change.length ? `<h4>Changements à valider</h4><div class="cs-small cs-muted">Cochez ceux à reporter dans Ianseo. Un changement de départ libère la cible.</div>
        <ul class="cs-list">${change.map((r) => `<li><label><input type="checkbox" data-chg="${esc(r.inscId)}"${ro()}> <b>${esc(r.who)}</b> <span class="mono">${esc(r.licence)}</span> · ${diff(r.diff || [])}${r.hasTarget ? ` <span class="cs-pill warn">a la cible ${esc(r.hasTarget)}</span>` : ''}</label></li>`).join('')}</ul>` : ''}
      ${cancelled.length ? `<h4>Annulés sur inscriptions</h4><div class="cs-small cs-muted">Toujours dans Ianseo : à retirer à la main si besoin.</div>
        <ul class="cs-list">${cancelled.map((r) => `<li><b>${esc(r.who)}</b> <span class="mono">${esc(r.licence)}</span> · ${esc(r.status === 'cancelled' ? 'annulé' : r.status)}</li>`).join('')}</ul>` : ''}
      ${skipped.length ? `<h4>Non importables</h4><ul class="cs-list">${skipped.map((r) => `<li><b>${esc(r.who)}</b> ${r.licence ? `<span class="mono">${esc(r.licence)}</span>` : ''} · ${esc(r.reason)}</li>`).join('')}</ul>` : ''}
      ${isPreview && p.pendingOnline ? `<p class="cs-small cs-muted">${p.pendingOnline} inscription(s) en attente sur inscriptions : importées une fois acceptées.</p>` : ''}
      ${S.st.canWrite && (create.length || change.length || (isPreview && p.sessions && p.sessions.length)) ? `<div class="cs-row"><button type="button" class="cs-btn" data-act="apply">${S.busy === 'apply' ? 'Import…' : isPreview ? 'Importer' : 'Appliquer les changements cochés'}</button>${isPreview ? '<button type="button" class="cs-btn ghost" data-act="closePlan">Fermer</button>' : ''}</div>` : ''}</div>`;
  }

  function quiverHtml() {
    const q = S.st.quiver;
    const step = (ok, text, extra) => `<li class="${ok ? 'done' : ''}"><span class="cs-check" aria-hidden="true">${ok ? '✓' : ''}</span><div>${text}${extra ? `<div class="cs-small">${extra}</div>` : ''}</div></li>`;
    return `<div class="cs-grid"><div class="cs-card"><div class="cs-lh"><b>Préparer l’installation</b></div><ol class="cs-steps">
        ${step(q.competplus.installed, 'Compet+ installé sur ce Ianseo' + (q.competplus.version ? ` <span class="cs-pill ok">${esc(q.competplus.version)}</span>` : ''),
          q.competplus.installed ? `<a href="${esc(q.competplus.url)}" target="_blank" rel="noopener">Ouvrir Compet+ ↗</a>` : (q.storeUrl ? `<a href="${esc(q.storeUrl)}">L’installer depuis Compet+ Store</a>` : 'Installez d’abord Compet+ Store, puis Compet+ depuis le store.'))}
        ${step(q.registered, 'Installation identifiée sur un compte Compet+', q.registered ? 'Type : ' + esc(q.licenseType) : (q.competplus.installed ? `Dans Compet+ : Réglages, Licence. <a href="${esc(q.licenseUrl)}" target="_blank" rel="noopener">Y aller ↗</a>` : ''))}
        ${step(!q.addressIsLocal, 'Adresse joignable depuis les téléphones', `<code class="cs-copy" data-copy="${esc(q.address)}">${esc(q.address)}</code>${q.addressIsLocal ? '<br>Vous êtes sur « localhost » : les téléphones utiliseront l’adresse de ce poste sur le réseau (ex. http://192.168.1.20/…).' : ''}`)}
      </ol></div>
      <div class="cs-card"><div class="cs-lh"><b>Connecter un téléphone</b></div>
        <p class="cs-small">Les QR codes d’appairage se créent dans Compet+, écran <b>Équipe &amp; appareils</b> : un compte par personne (arbitre, greffe, bénévole), puis « Afficher le QR code ». Dans Quiver+ : Organisateur › Mes compétitions Compet+ › scanner.</p>
        ${q.ready ? `<a class="cs-btn" href="${esc(q.teamUrl)}" target="_blank" rel="noopener">Ouvrir Équipe &amp; appareils ↗</a>` : '<p class="cs-small cs-muted">Disponible une fois les étapes de gauche faites.</p>'}</div></div>
      <p class="cs-muted cs-small">Quiver+ parle à Compet+ (appairage, rôles, saisie des scores, greffe) : ce module vérifie que tout est prêt et vous y mène.</p>`;
  }

  function logHtml() {
    const log = S.st.log || [];
    const names = { import: 'Import', targets: 'Cibles', payments: 'Paiements', results: 'Résultats', links: 'Liaisons' };
    return `<div class="cs-card">${log.length ? `<ul class="cs-log">${log.map((l) => `<li><time>${time(l.at)}</time><span class="cs-pill ${l.level === 'error' ? 'bad' : l.level === 'warn' ? 'warn' : 'ok'}">${esc(names[l.flow] || l.flow)}</span><span>${esc(l.message)}</span></li>`).join('')}</ul>` : '<p class="cs-muted">Rien pour l’instant.</p>'}
      ${log.length && S.st.canWrite ? '<div class="cs-row"><button type="button" class="cs-btn link sm" data-act="clearLog">Vider le journal</button></div>' : ''}</div>`;
  }

  // ── Events ──────────────────────────────────────────────────────────────
  root.addEventListener('click', async (ev) => {
    const b = ev.target.closest('[data-tab],[data-save],[data-unlink],[data-run],[data-act],[data-copy]');
    if (!b || b.disabled) return;
    const d = b.dataset;
    if (d.copy !== undefined) {
      try { await navigator.clipboard.writeText(d.copy); S.msg = { ok: true, text: 'Copié.' }; } catch (e) { const r = document.createRange(); r.selectNodeContents(b); getSelection().removeAllRanges(); getSelection().addRange(r); }
      draw();
      return;
    }
    if (d.tab) { S.tab = d.tab; try { sessionStorage.setItem('cs.tab', S.tab); } catch (e) { /* ignore */ } draw(); return; }
    if (d.save) {
      const kind = d.save;
      const value = (document.getElementById('tok-' + kind) || {}).value || '';
      await run('tok-' + kind, () => call('saveToken', { kind, value }), (r) => 'Liaison enregistrée : ' + r.description);
      delete S.drafts[kind];
      draw();
      return;
    }
    if (d.unlink) { await run('tok', () => call('saveToken', { kind: d.unlink, value: '' }), 'Liaison retirée.'); return; }
    if (d.run) {
      const flow = d.run;
      if (flow === 'import') { await run('import', async () => { S.plan = (await call('preview')).plan; }, null); return; }
      const texts = {
        targets: (r) => `${r.result.placed} cible(s) envoyée(s), ${r.result.updated} inscription(s) mise(s) à jour` + (r.result.notFound.length ? `, ${r.result.notFound.length} archer(s) inconnu(s) d’inscriptions (${r.result.notFound.join(', ')})` : '') + '.',
        payments: (r) => `${r.result.imported} paiement(s) en ligne repris dans la Greffe, ${r.result.sentPeople} archer(s) réglé(s) envoyé(s), ${r.result.updated} passé(s) à « payé ».`,
        results: (r) => `${r.result.events} épreuve(s), ${r.result.participants} participant(s), ${r.result.scores} score(s) publiés.`,
      };
      await run(flow, () => call(flow), texts[flow]);
      return;
    }
    switch (d.act) {
      case 'apply': {
        const ids = Array.from(root.querySelectorAll('[data-chg]:checked')).map((x) => x.dataset.chg);
        await run('apply', async () => { const r = await call('apply', { ids: ids.join(',') }); S.plan = null; return r; },
          (r) => `${r.result.created} archer(s) ajouté(s), ${r.result.changed} changement(s) appliqué(s)` + (r.result.sessions ? `, ${r.result.sessions} départ(s) créé(s)` : '') + (r.result.notices.length ? ' — ' + r.result.notices.join(' ; ') : '') + '.');
        break;
      }
      case 'closePlan': S.plan = null; draw(); break;
      case 'newKey': await run('key', () => call('newCronKey'), 'Nouvelle clé : mettez à jour l’adresse de votre tâche planifiée.'); break;
      case 'clearLog': await run('log', () => call('clearLog'), null); break;
      case 'saveUrls': {
        const inscriptions = document.getElementById('url-insc').value;
        const results = document.getElementById('url-res').value;
        await run('urls', () => call('saveUrls', { p: b64({ inscriptions, results }) }), 'Serveurs enregistrés.');
        break;
      }
      default: break;
    }
  });
  root.addEventListener('input', (ev) => {
    const m = /^tok-(inscriptions|results)$/.exec(ev.target.id || '');
    if (m) S.drafts[m[1]] = ev.target.value;
  });
  root.addEventListener('change', async (ev) => {
    const el = ev.target;
    const flow = el.dataset.auto || el.dataset.every;
    if (!flow) return;
    const cfg = {};
    cfg[flow] = Object.assign({}, S.st.cfg[flow]);
    if (el.dataset.auto) cfg[flow].on = el.checked; else cfg[flow].every = Number(el.value);
    await run('cfg', () => call('saveCfg', { p: b64(cfg) }), cfg[flow].on || el.dataset.every ? 'Réglage enregistré.' : 'Envoi automatique arrêté.');
  });

  // While the page is open, it runs the due automatic flows itself (when no scheduled task does).
  async function tick() {
    const st = S.st;
    if (!st || !st.canWrite || S.busy || !FLOWS.some(([f]) => st.cfg[f].on)) return;
    if (st.cron.seen && Date.now() - Date.parse(st.cron.seen) < 3 * 60000) return; // the scheduled task is working
    try { const r = await call('tick'); if (r.ran && Object.keys(r.ran).length) draw(); } catch (e) { /* shown in the journal */ }
  }
  setInterval(tick, 60000);
  setInterval(() => { if (!S.busy) call('state').then(draw).catch(() => {}); }, 30000);

  call('state').then(() => { draw(); tick(); }).catch((e) => {
    root.innerHTML = `<div class="cs-card" role="alert"><b>La synchronisation n’a pas pu s’afficher.</b><p>${esc(e.message)}</p><button type="button" class="cs-btn" onclick="location.reload()">Recharger</button></div>`;
  });
})();
