/* Apparence — screen: presets shown as small Ianseo mock-ups, custom colours with pickers, live
   preview of the whole page (the CSS comes from api.php, the same code as on every Ianseo page). */
(function () {
  'use strict';
  const C = window.APPAR || {};
  const root = document.getElementById('app-root');
  if (!root) return;
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const b64 = (o) => btoa(unescape(encodeURIComponent(JSON.stringify(o)))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const TOKENS = [
    ['bg', 'Fond de page', 'Derrière tout, bandeau de la compétition'],
    ['surface', 'Tableaux et champs', 'Lignes des tableaux, zones de saisie, menu'],
    ['text', 'Texte', 'Texte courant'],
    ['primary', 'Couleur principale', 'Bandeaux de titre, liens, menu'],
    ['onPrimary', 'Texte sur la couleur principale', 'Titres écrits sur les bandeaux'],
    ['header', 'En-têtes de tableau', 'Colonnes et cases de légende'],
  ];
  const S = { st: null, choice: null, custom: null, warnings: [], msg: '', busy: false };

  async function call(params) {
    const res = await fetch((C.api || './api.php') + '?' + new URLSearchParams(params), { credentials: 'same-origin' });
    let d;
    try { d = await res.json(); } catch (e) { throw new Error('Réponse illisible (HTTP ' + res.status + ').'); }
    if (!d.ok) throw new Error(d.message || 'Erreur');
    return d;
  }
  const presetOf = (id) => S.st.presets.find((p) => p.id === id);
  const colorsOf = (choice) => (choice.preset === 'custom' ? choice.colors : presetOf(choice.preset).colors);
  const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
  const label = (choice) => (!choice ? '' : choice.preset === 'custom' ? 'Personnalisé' : presetOf(choice.preset).name);

  /** Live preview: the page's theme <style> replaced by the chosen one. */
  let previewTimer = 0;
  function preview() {
    clearTimeout(previewTimer);
    previewTimer = setTimeout(async () => {
      try {
        const r = await call({ action: 'css', p: b64(S.choice) });
        let el = document.getElementById('ianseo-apparence');
        if (!el) { el = document.createElement('style'); el.id = 'ianseo-apparence'; document.head.appendChild(el); }
        el.textContent = r.css;
        S.warnings = r.warnings;
        drawWarnings();
      } catch (e) { S.msg = e.message; draw(); }
    }, 120);
  }

  function mock(colors) {
    const c = colors;
    return `<div class="app-mock" style="background:${c.bg};color:${c.text}">
      <div class="m-top" style="color:${c.primary}">Concours salle · 12/12</div>
      <div class="m-menu" style="background:${c.surface};color:${c.primary}">Compétition&nbsp; Participants&nbsp; Qualifs</div>
      <div class="m-title" style="background:${c.primary};color:${c.onPrimary}">Classement</div>
      <div class="m-row" style="background:${c.header};color:${c.primary}"><b>Rang</b><b>Archer</b><b>Total</b></div>
      <div class="m-row" style="background:${c.surface};color:${c.text}"><span>1</span><span>Martin</span><span>565</span></div>
      <div class="m-row" style="background:${c.surface};color:${c.text}"><span>2</span><span>Durand</span><span>540</span></div>
    </div>`;
  }

  function draw() {
    const st = S.st;
    const eff = st.computer || st.installation;
    const cards = st.presets.map((p) => `<button type="button" class="app-card" data-preset="${p.id}" aria-pressed="${S.choice.preset === p.id}">
        ${mock(p.colors)}<span class="app-name">${esc(p.name)}${p.dark ? ' <small>sombre</small>' : ''}</span><span class="app-desc">${esc(p.desc)}</span></button>`).join('')
      + `<button type="button" class="app-card" data-preset="custom" aria-pressed="${S.choice.preset === 'custom'}">${mock(S.custom)}<span class="app-name">Personnalisé</span><span class="app-desc">Vos couleurs, réglables ci-dessous.</span></button>`;
    const custom = S.choice.preset === 'custom' ? `<div class="app-panel"><h3>Vos couleurs</h3>
      <div class="app-pickers">${TOKENS.map(([k, l, h]) => `<label class="app-pick"><input type="color" data-tok="${k}" value="${esc(S.custom[k])}" aria-label="${esc(l)}">
        <span><b>${esc(l)}</b><small>${esc(h)}</small></span><input type="text" class="app-hex" data-hex="${k}" value="${esc(S.custom[k])}" maxlength="7" aria-label="${esc(l)} (code)"></label>`).join('')}</div>
      <div class="app-from">Partir de : ${st.presets.map((p) => `<button type="button" class="app-chip" data-from="${p.id}">${esc(p.name)}</button>`).join('')}</div>
      <div id="app-warn"></div></div>` : '<div id="app-warn"></div>';
    const changedFromEff = !same(S.choice, eff);
    root.innerHTML = `<div class="app-head"><h2>Apparence d’Ianseo</h2>
        <p>Ce poste : <b>${esc(label(eff))}</b>${st.computer ? ` <small>(choisi pour ce poste ; installation : ${esc(label(st.installation))})</small>` : ' <small>(réglage de l’installation)</small>'}</p></div>
      <div class="app-cards">${cards}</div>${custom}
      <div class="app-bar">
        <button type="button" class="app-btn" data-act="computer">Appliquer à ce poste</button>
        ${st.canInstall ? '<button type="button" class="app-btn ghost" data-act="installation">Appliquer à toute l’installation</button>' : '<span class="app-muted">Le réglage de toute l’installation demande le droit Ianseo « Root ».</span>'}
        ${st.computer ? '<button type="button" class="app-btn ghost" data-act="reset">Ce poste suit l’installation</button>' : ''}
        ${changedFromEff ? '<button type="button" class="app-btn ghost" data-act="cancel">Annuler l’aperçu</button>' : ''}
        <span class="app-msg" role="status">${esc(S.msg)}</span></div>
      <p class="app-muted app-note">L’aperçu s’applique tout de suite à cette page. « Ce poste » est retenu par ce navigateur ; « toute l’installation » vaut pour tous les postes qui n’ont pas fait leur propre choix. Les impressions PDF ne changent pas.</p>`;
    drawWarnings();
  }
  function drawWarnings() {
    const el = document.getElementById('app-warn');
    if (el) el.innerHTML = S.choice.preset === 'custom' && S.warnings.length ? `<ul class="app-warn">${S.warnings.map((w) => `<li>${esc(w)}</li>`).join('')}</ul>` : '';
  }
  function choose(choice) {
    S.choice = choice;
    S.msg = '';
    draw();
    preview();
  }

  root.addEventListener('click', async (ev) => {
    const b = ev.target.closest('[data-preset],[data-act],[data-from]');
    if (!b) return;
    if (b.dataset.preset) {
      choose(b.dataset.preset === 'custom' ? { preset: 'custom', colors: Object.assign({}, S.custom) } : { preset: b.dataset.preset });
      return;
    }
    if (b.dataset.from) {
      S.custom = Object.assign({}, presetOf(b.dataset.from).colors);
      choose({ preset: 'custom', colors: Object.assign({}, S.custom) });
      return;
    }
    const act = b.dataset.act;
    if (act === 'cancel') { choose(JSON.parse(JSON.stringify(S.st.computer || S.st.installation))); return; }
    if (S.busy) return;
    S.busy = true;
    try {
      const params = act === 'reset' ? { action: 'reset', token: C.token } : { action: 'save', scope: act, token: C.token, p: b64(S.choice) };
      const r = await call(params);
      S.st = r.state;
      if (act === 'reset') S.choice = JSON.parse(JSON.stringify(S.st.installation));
      S.msg = act === 'installation' ? 'Enregistré pour toute l’installation.' : act === 'reset' ? 'Ce poste suit de nouveau l’installation.' : 'Enregistré pour ce poste.';
      draw();
      preview();
    } catch (e) { S.msg = e.message; draw(); }
    finally { S.busy = false; }
  });
  root.addEventListener('input', (ev) => {
    const el = ev.target;
    const k = el.dataset.tok || el.dataset.hex;
    if (!k) return;
    const v = el.value.trim().toLowerCase();
    if (!/^#[0-9a-f]{6}$/.test(v)) return;
    S.custom[k] = v;
    S.choice = { preset: 'custom', colors: Object.assign({}, S.custom) };
    const twin = root.querySelector(el.dataset.tok ? `[data-hex="${k}"]` : `[data-tok="${k}"]`);
    if (twin && twin !== el) twin.value = v;
    const card = root.querySelector('[data-preset="custom"] .app-mock');
    if (card) card.outerHTML = mock(S.custom);
    preview();
  });

  call({ action: 'state' }).then((r) => {
    S.st = r.state;
    const eff = S.st.computer || S.st.installation;
    S.choice = JSON.parse(JSON.stringify(eff));
    S.custom = Object.assign({}, colorsOf(eff));
    draw();
    if (S.choice.preset === 'custom') preview();
  }).catch((e) => { root.innerHTML = '<p>' + esc(e.message) + '</p>'; });
})();
