/* Tirage au sort — standalone Ianseo module (no shared framework).
   Commit-reveal draw ported unchanged from competplus-modules/modules/toss
   (domain/toss.provablyFair.js): same canonical payloads, same draw purpose
   string, so proofs stay verifiable across both versions. */
(function () {
  'use strict';
  var CFG = window.TOSS || {};
  var root = document.getElementById('toss-app');

  // ── Domain (unchanged algorithm) ─────────────────────────────────────────
  function normalizeOptions(input, mode) {
    if (mode === 'coin') return ['HEADS', 'TAILS'];
    var raw = Array.isArray(input) ? input : String(input || '').split(/\r?\n|,/g);
    var out = [], seen = {};
    raw.forEach(function (v) {
      var label = String(v || '').trim(), key = label.toLocaleLowerCase();
      if (!label || seen[key]) return;
      seen[key] = true; out.push(label);
    });
    return out;
  }
  function sortKeys(v) {
    if (Array.isArray(v)) return v.map(sortKeys);
    if (!v || typeof v !== 'object') return v;
    return Object.keys(v).sort().reduce(function (acc, k) { acc[k] = sortKeys(v[k]); return acc; }, {});
  }
  function canonicalJson(v) { return JSON.stringify(sortKeys(v)); }
  function randomHex(n) {
    var b = new Uint8Array(n); window.crypto.getRandomValues(b);
    return Array.prototype.map.call(b, function (x) { return x.toString(16).padStart(2, '0'); }).join('');
  }
  function sha256Hex(text) {
    var bytes = new TextEncoder().encode(text);
    // crypto.subtle only exists in secure contexts: Ianseo is often served
    // over plain http on the club's LAN, hence the fallback below.
    if (window.crypto && window.crypto.subtle && window.isSecureContext) {
      return window.crypto.subtle.digest('SHA-256', bytes).then(function (d) {
        return Array.prototype.map.call(new Uint8Array(d), function (x) { return x.toString(16).padStart(2, '0'); }).join('');
      });
    }
    return Promise.resolve(sha256Fallback(bytes));
  }
  function selectUnbiasedIndex(hex, count) {
    var max = 256 - (256 % count), lists = [hex, hex + hex];
    for (var l = 0; l < lists.length; l++) {
      for (var i = 0; i < lists[l].length; i += 2) {
        var b = parseInt(lists[l].slice(i, i + 2), 16);
        if (b < max) return b % count;
      }
    }
    return parseInt(hex.slice(0, 2), 16) % count;
  }
  function createCommitment(mode, label, optionsText) {
    var options = normalizeOptions(mode === 'coin' ? [] : optionsText, mode);
    if (options.length < 2) return Promise.reject(new Error('Il faut au moins deux options distinctes.'));
    if (options.length > 256) return Promise.reject(new Error('Un tirage ne peut pas dépasser 256 options.'));
    var seed = randomHex(32), nonce = randomHex(16), createdAt = new Date().toISOString();
    var payload = canonicalJson({ version: 1, mode: mode, label: label, options: options, seed: seed, nonce: nonce, createdAt: createdAt });
    return sha256Hex(payload).then(function (commitment) {
      return { version: 1, id: 'toss-' + createdAt.replace(/[^0-9]/g, '') + '-' + nonce.slice(0, 8), mode: mode, label: label,
        options: options, seed: seed, nonce: nonce, createdAt: createdAt, commitment: commitment, status: 'prepared' };
    });
  }
  function reveal(c) {
    var options = normalizeOptions(c.options, c.mode);
    var payload = canonicalJson({ version: c.version || 1, mode: c.mode, label: c.label || '', options: options, seed: c.seed, nonce: c.nonce, createdAt: c.createdAt });
    return sha256Hex(payload).then(function (verified) {
      if (verified !== c.commitment) throw new Error('La vérification de l’engagement a échoué.');
      return sha256Hex(canonicalJson({ purpose: 'ffta-modules:toss:draw:v1', commitment: c.commitment, seed: c.seed, nonce: c.nonce, options: options }));
    }).then(function (drawHash) {
      var index = selectUnbiasedIndex(drawHash, options.length);
      return Object.assign({}, c, { status: 'revealed', revealedAt: new Date().toISOString(), drawHash: drawHash, resultIndex: index, result: options[index],
        verification: { algorithm: 'SHA-256 commit-reveal with rejection sampling', canonicalPayload: payload, commitment: c.commitment, drawHash: drawHash } });
    });
  }
  function proofOf(t) {
    return { version: t.version || 1, id: t.id, mode: t.mode, label: t.label || '', options: t.options || [], seed: t.seed, nonce: t.nonce,
      createdAt: t.createdAt, commitment: t.commitment, status: t.status, revealedAt: t.revealedAt || null, drawHash: t.drawHash || null,
      resultIndex: Number.isInteger(t.resultIndex) ? t.resultIndex : null, result: t.result || null };
  }

  // ── State & server ──────────────────────────────────────────────────────
  // UI vocabulary (shown to users) vs. technical terms (kept in code):
  //   « code de garantie » = commitment, « justificatif » = proof.
  var st = {
    mode: 'coin', label: '', optionsText: '', sealFirst: false,
    phase: 'idle',          // idle | sealed | rolling | done
    current: null, history: [], error: '', panel: null, // panel: null | {type:'detail', proof} | {type:'verify'}
    verifyResult: null
  };
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function api(action, params) {
    var q = new URLSearchParams(params || {}); q.set('action', action); q.set('token', CFG.token);
    return fetch(CFG.api + '?' + q.toString(), { credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, message: 'Ianseo ne répond pas. Vérifiez la connexion puis réessayez.' }; });
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>'"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[c]; }); }
  function word(v, mode) { return mode === 'coin' ? (v === 'HEADS' ? 'Pile' : v === 'TAILS' ? 'Face' : v) : v; }
  function when(d) {
    if (!d) return '';
    var t = new Date(d), today = new Date();
    var hm = t.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    return t.toDateString() === today.toDateString() ? 'Aujourd’hui à ' + hm : t.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }) + ' à ' + hm;
  }
  function guaranteeCode(c) { return c ? c.commitment.slice(0, 4).toUpperCase() + '-' + c.commitment.slice(4, 8).toUpperCase() : ''; }
  function listOptions() { return normalizeOptions(st.optionsText, 'draw'); }
  function download(name, text) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([text], { type: 'application/json;charset=utf-8' }));
    a.download = name; document.body.appendChild(a); a.click(); a.remove();
  }

  // ── Rendering ───────────────────────────────────────────────────────────
  function render() {
    var h = '<header class="tz-head"><div><h2>Tirage au sort</h2><p>Un tirage équitable, que personne ne peut truquer.</p></div>' +
      (CFG.tournament ? '<span class="tz-chip">' + esc(CFG.tournamentName || 'Compétition en cours') + '</span>' : '') + '</header>';
    h += '<div class="tz-layout"><section class="tz-main">' + renderMain() + '</section><aside class="tz-side">' + renderHistory() + '</aside></div>';
    h += '<footer class="tz-foot"><button type="button" class="tz-link" data-a="openVerify">Vous avez reçu un justificatif ? Vérifiez-le</button>' +
      '<button type="button" class="tz-link" data-a="howItWorks">Pourquoi c’est équitable</button></footer>';
    if (st.panel) h += renderPanel();
    root.innerHTML = h;
    if (st.phase === 'idle') {
      var focus = root.querySelector('[data-f="label"]');
      if (focus && document.activeElement === document.body) focus.focus({ preventScroll: true });
    }
  }

  function renderMain() {
    if (st.phase === 'rolling') return '<div class="tz-stage" aria-live="polite">' + stageVisual(true) + '<p class="tz-hint">Tirage en cours…</p></div>';
    if (st.phase === 'done') {
      var c = st.current;
      return '<div class="tz-stage tz-done" aria-live="polite">' + stageVisual(false) +
        (c.label ? '<p class="tz-question">' + esc(c.label) + '</p>' : '') +
        '<div class="tz-actions"><button type="button" class="tz-btn" data-a="again">Nouveau tirage</button>' +
        '<button type="button" class="tz-btn ghost" data-a="detailCurrent">Voir le justificatif</button></div>' +
        (st.error ? '<p class="tz-error">' + esc(st.error) + '</p>' : '') + '</div>';
    }
    if (st.phase === 'sealed') {
      return '<div class="tz-stage"><div class="tz-seal" aria-hidden="true">🔒</div><p class="tz-big">Le résultat est scellé</p>' +
        '<p class="tz-hint">Annoncez ce code de garantie aux personnes présentes avant de révéler :</p>' +
        '<p class="tz-code">' + esc(guaranteeCode(st.current)) + '</p>' +
        '<div class="tz-actions"><button type="button" class="tz-btn big" data-a="reveal">Révéler le résultat</button>' +
        '<button type="button" class="tz-btn ghost" data-a="cancel">Annuler</button></div></div>';
    }
    // idle: the form
    var opts = listOptions();
    var h = '<div class="tz-modes" role="radiogroup" aria-label="Type de tirage">' +
      modeTile('coin', '🪙', 'Pile ou face', 'Deux possibilités') +
      modeTile('draw', '🎯', 'Dans une liste', 'Noms, équipes, cibles…') + '</div>';
    h += '<label class="tz-field"><span>C’est pour quoi ? <em>(facultatif)</em></span>' +
      '<input data-f="label" maxlength="120" placeholder="Ex. : barrage pour la 3e place" value="' + esc(st.label) + '"></label>';
    if (st.mode === 'draw') {
      h += '<label class="tz-field"><span>Les choix possibles <em>— un par ligne</em></span>' +
        '<textarea data-f="optionsText" rows="5" placeholder="Équipe A&#10;Équipe B&#10;Équipe C">' + esc(st.optionsText) + '</textarea></label>' +
        '<p class="tz-count">' + (opts.length < 2 ? 'Ajoutez au moins deux choix.' : opts.length + ' choix, chacun a la même chance.') + '</p>';
    }
    h += '<label class="tz-check"><input type="checkbox" data-f="sealFirst"' + (st.sealFirst ? ' checked' : '') + '> ' +
      '<span>Afficher un code de garantie avant de révéler <em>(conseillé devant témoins)</em></span></label>';
    h += '<button type="button" class="tz-btn big wide" data-a="start"' + (st.mode === 'draw' && opts.length < 2 ? ' disabled' : '') + '>' +
      (st.sealFirst ? 'Sceller le tirage' : 'Tirer au sort') + '</button>';
    if (st.error) h += '<p class="tz-error">' + esc(st.error) + '</p>';
    return h;
  }

  function modeTile(mode, icon, title, sub) {
    var on = st.mode === mode;
    return '<button type="button" role="radio" aria-checked="' + on + '" class="tz-mode' + (on ? ' on' : '') + '" data-mode="' + mode + '">' +
      '<span class="tz-mode-ic" aria-hidden="true">' + icon + '</span><b>' + title + '</b><small>' + sub + '</small></button>';
  }

  function stageVisual(rolling) {
    var c = st.current;
    if (c.mode === 'coin') {
      var face = rolling ? '' : (c.result === 'HEADS' ? 'heads' : 'tails');
      return '<div class="tz-coin ' + (rolling ? 'spin' : 'land-' + face) + '" aria-hidden="true"><span class="tz-coin-a">Pile</span><span class="tz-coin-b">Face</span></div>' +
        (rolling ? '' : '<p class="tz-result">' + esc(word(c.result, c.mode)) + '</p>');
    }
    return '<div class="tz-reel"><span data-reel>' + esc(rolling ? c.options[0] : c.result) + '</span></div>' +
      (rolling ? '' : '<p class="tz-sub">tiré au sort parmi ' + c.options.length + ' choix</p>');
  }

  function renderHistory() {
    var h = '<div class="tz-side-head"><h3>Derniers tirages</h3>' +
      (st.history.length ? '<button type="button" class="tz-link small" data-a="exportAll">Tout télécharger</button>' : '') + '</div>';
    if (!st.history.length) return h + '<p class="tz-empty">Les tirages apparaîtront ici, conservés dans Ianseo' + (CFG.tournament ? ' pour cette compétition' : '') + '.</p>';
    h += '<ul class="tz-list">' + st.history.slice(0, 12).map(function (p, i) {
      return '<li><button type="button" data-detail="' + i + '"><b>' + esc(word(p.result, p.mode)) + '</b>' +
        '<span>' + esc(p.label || (p.mode === 'coin' ? 'Pile ou face' : 'Tirage parmi ' + p.options.length + ' choix')) + '</span>' +
        '<small>' + esc(when(p.revealedAt)) + '</small></button></li>';
    }).join('') + '</ul>';
    if (st.history.length > 12) h += '<p class="tz-empty">+ ' + (st.history.length - 12) + ' tirages plus anciens (dans « Tout télécharger »).</p>';
    return h + '<button type="button" class="tz-link small danger" data-a="clear">Effacer l’historique</button>';
  }

  function renderPanel() {
    var p = st.panel, body = '';
    if (p.type === 'detail') {
      var x = p.proof;
      body = '<h3>' + esc(word(x.result, x.mode)) + '</h3>' +
        '<p class="tz-sub">' + esc(x.label || (x.mode === 'coin' ? 'Pile ou face' : 'Tirage au sort')) + ' · ' + esc(when(x.revealedAt)) + '</p>' +
        (x.mode === 'draw' ? '<p><b>Choix possibles :</b> ' + esc(x.options.join(', ')) + '</p>' : '') +
        '<p><b>Code de garantie :</b> <span class="tz-code small">' + esc(guaranteeCode(x)) + '</span></p>' +
        verifyBlock() +
        '<div class="tz-actions"><button type="button" class="tz-btn" data-a="checkProof">Vérifier ce tirage</button>' +
        '<button type="button" class="tz-btn ghost" data-a="downloadProof">Télécharger le justificatif</button></div>' +
        '<details class="tz-tech"><summary>Détails techniques</summary><p>Le résultat est fixé au moment où le tirage est scellé : une valeur aléatoire secrète est enfermée sous une empreinte SHA-256 (le code de garantie en est le début). À la révélation, la valeur secrète est dévoilée et chacun peut recalculer le résultat.</p>' +
        '<pre>' + esc(JSON.stringify(x, null, 2)) + '</pre></details>';
    } else if (p.type === 'verify') {
      body = '<h3>Vérifier un justificatif</h3><p class="tz-sub">Choisissez le fichier reçu (.json) ou collez son contenu. Ianseo refait le tirage de son côté et vous dit si le résultat est authentique.</p>' +
        '<input type="file" accept=".json,application/json" data-f="verifyFile" class="tz-file">' +
        '<textarea data-f="verifyText" rows="5" class="tz-mono" placeholder="…ou collez le justificatif ici"></textarea>' +
        verifyBlock() +
        '<div class="tz-actions"><button type="button" class="tz-btn" data-a="checkPasted">Vérifier</button></div>';
    } else {
      body = '<h3>Pourquoi c’est équitable</h3><ol class="tz-steps">' +
        '<li><b>Le hasard vient de l’ordinateur</b>, pas d’une personne : chaque choix a exactement la même chance.</li>' +
        '<li><b>Le résultat est fixé avant d’être montré.</b> Avec l’option « code de garantie », vous annoncez ce code à voix haute avant de révéler : si quelqu’un essayait de changer le résultat ensuite, le code ne correspondrait plus.</li>' +
        '<li><b>Chaque tirage laisse un justificatif.</b> N’importe qui peut le vérifier plus tard depuis ce module (« Vérifiez-le » en bas de page).</li></ol>';
    }
    return '<div class="tz-overlay" data-a="closePanel"><div class="tz-panel" role="dialog" aria-modal="true" data-stop>' +
      '<button type="button" class="tz-x" data-a="closePanel" aria-label="Fermer">×</button>' + body + '</div></div>';
  }

  function verifyBlock() {
    var v = st.verifyResult;
    if (!v) return '';
    return v.ok ? '<p class="tz-ok">✓ Tirage authentique : le résultat est bien celui qui avait été scellé.</p>'
      : '<p class="tz-bad">✕ Ce justificatif ne correspond pas à un tirage authentique.' + (v.message ? ' <small>(' + esc(v.message) + ')</small>' : '') + '</p>';
  }

  // ── Flow ────────────────────────────────────────────────────────────────
  function animateThenShow() {
    st.phase = 'rolling'; render();
    var c = st.current, duration = reduceMotion ? 0 : (c.mode === 'coin' ? 1400 : 1800);
    if (c.mode === 'draw' && !reduceMotion) {
      var el = root.querySelector('[data-reel]'), i = 0, start = Date.now();
      (function tick() {
        var t = Date.now() - start;
        if (t >= duration || !el) return;
        el.textContent = c.options[i++ % c.options.length];
        setTimeout(tick, 50 + Math.pow(t / duration, 3) * 260);
      })();
    }
    setTimeout(function () { st.phase = 'done'; render(); }, duration);
  }

  function startDraw() {
    st.error = '';
    createCommitment(st.mode, st.label.trim(), st.optionsText).then(function (c) {
      st.current = c;
      if (st.sealFirst) { st.phase = 'sealed'; render(); } else { revealAndSave(); }
    }).catch(function (e) { st.error = e.message; render(); });
  }

  function revealAndSave() {
    reveal(st.current).then(function (r) {
      st.current = r;
      animateThenShow();
      return api('save', { proof: JSON.stringify(proofOf(r)) }).then(function (res) {
        if (res.ok) st.history = res.items;
        else st.error = 'Le tirage est valable mais n’a pas pu être enregistré dans Ianseo : téléchargez son justificatif.';
        if (st.phase === 'done') render();
      });
    }).catch(function (e) { st.error = e.message; st.phase = 'idle'; render(); });
  }

  function verify(text) {
    api('verify', { proof: text }).then(function (res) {
      st.verifyResult = { ok: !!res.ok, message: res.ok ? '' : (res.message || '') };
      render();
    });
  }

  // ── Events ──────────────────────────────────────────────────────────────
  root.addEventListener('input', function (e) {
    var f = e.target.getAttribute('data-f');
    if (f === 'label') st.label = e.target.value;
    if (f === 'optionsText') {
      st.optionsText = e.target.value;
      var n = listOptions().length, count = root.querySelector('.tz-count'), btn = root.querySelector('[data-a="start"]');
      if (count) count.textContent = n < 2 ? 'Ajoutez au moins deux choix.' : n + ' choix, chacun a la même chance.';
      if (btn) btn.disabled = n < 2;
    }
  });
  root.addEventListener('change', function (e) {
    var f = e.target.getAttribute('data-f');
    if (f === 'sealFirst') { st.sealFirst = e.target.checked; render(); }
    if (f === 'verifyFile' && e.target.files[0]) {
      e.target.files[0].text().then(function (t) { root.querySelector('[data-f="verifyText"]').value = t; verify(t); });
    }
  });
  root.addEventListener('click', function (e) {
    var mode = e.target.closest('[data-mode]');
    if (mode) { st.mode = mode.getAttribute('data-mode'); st.error = ''; render(); return; }
    var d = e.target.closest('[data-detail]');
    if (d) { st.panel = { type: 'detail', proof: st.history[+d.getAttribute('data-detail')] }; st.verifyResult = null; render(); return; }
    var a = e.target.closest('[data-a]');
    if (!a) return;
    switch (a.getAttribute('data-a')) {
      case 'start': startDraw(); break;
      case 'reveal': revealAndSave(); break;
      case 'cancel': st.current = null; st.phase = 'idle'; render(); break;
      case 'again': st.current = null; st.phase = 'idle'; st.error = ''; render(); break;
      case 'detailCurrent': st.panel = { type: 'detail', proof: proofOf(st.current) }; st.verifyResult = null; render(); break;
      case 'openVerify': st.panel = { type: 'verify' }; st.verifyResult = null; render(); break;
      case 'howItWorks': st.panel = { type: 'how' }; render(); break;
      case 'closePanel': if (e.target === a || a.classList.contains('tz-x')) { st.panel = null; render(); } break;
      case 'checkProof': verify(JSON.stringify(st.panel.proof)); break;
      case 'checkPasted': verify(root.querySelector('[data-f="verifyText"]').value); break;
      case 'downloadProof': download('justificatif-' + (st.panel.proof.id || 'tirage') + '.json', JSON.stringify(st.panel.proof, null, 2)); break;
      case 'exportAll': download('tirages.json', JSON.stringify(st.history, null, 2)); break;
      case 'clear':
        if (!window.confirm('Effacer l’historique des tirages' + (CFG.tournament ? ' de cette compétition' : '') + ' ?')) return;
        api('clear').then(function (res) { if (res.ok) st.history = []; render(); });
        break;
    }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && st.panel) { st.panel = null; render(); } });

  api('history').then(function (res) { st.history = res.ok ? res.items : []; render(); });
  render();

  // ── SHA-256 fallback (pure JS) for insecure contexts ─────────────────────
  function sha256Fallback(bytes) {
    function rr(v, a) { return (v >>> a) | (v << (32 - a)); }
    var K = [0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5, 0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
      0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da, 0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
      0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85, 0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
      0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3, 0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2];
    var H = [0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19];
    var m = Array.from(bytes), bl = m.length * 8;
    m.push(0x80); while ((m.length % 64) !== 56) m.push(0);
    var hi = Math.floor(bl / 0x100000000), lo = bl >>> 0;
    for (var s = 24; s >= 0; s -= 8) m.push((hi >>> s) & 0xff);
    for (s = 24; s >= 0; s -= 8) m.push((lo >>> s) & 0xff);
    for (var o = 0; o < m.length; o += 64) {
      var w = new Array(64), i;
      for (i = 0; i < 16; i++) { var j = o + i * 4; w[i] = ((m[j] << 24) | (m[j + 1] << 16) | (m[j + 2] << 8) | m[j + 3]) >>> 0; }
      for (i = 16; i < 64; i++) {
        var s0 = rr(w[i - 15], 7) ^ rr(w[i - 15], 18) ^ (w[i - 15] >>> 3), s1 = rr(w[i - 2], 17) ^ rr(w[i - 2], 19) ^ (w[i - 2] >>> 10);
        w[i] = (w[i - 16] + s0 + w[i - 7] + s1) >>> 0;
      }
      var a = H[0], b = H[1], c = H[2], d = H[3], e = H[4], f = H[5], g = H[6], h = H[7];
      for (i = 0; i < 64; i++) {
        var S1 = rr(e, 6) ^ rr(e, 11) ^ rr(e, 25), ch = (e & f) ^ (~e & g), t1 = (h + S1 + ch + K[i] + w[i]) >>> 0;
        var S0 = rr(a, 2) ^ rr(a, 13) ^ rr(a, 22), mj = (a & b) ^ (a & c) ^ (b & c), t2 = (S0 + mj) >>> 0;
        h = g; g = f; f = e; e = (d + t1) >>> 0; d = c; c = b; b = a; a = (t1 + t2) >>> 0;
      }
      H[0] = (H[0] + a) >>> 0; H[1] = (H[1] + b) >>> 0; H[2] = (H[2] + c) >>> 0; H[3] = (H[3] + d) >>> 0;
      H[4] = (H[4] + e) >>> 0; H[5] = (H[5] + f) >>> 0; H[6] = (H[6] + g) >>> 0; H[7] = (H[7] + h) >>> 0;
    }
    return H.map(function (x) { return x.toString(16).padStart(8, '0'); }).join('');
  }
})();
