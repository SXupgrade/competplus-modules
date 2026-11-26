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
  var st = { mode: 'coin', label: '', optionsText: '', current: null, history: [], busy: false, error: '', notice: '' };
  function api(action, params) {
    var q = new URLSearchParams(params || {}); q.set('action', action); q.set('token', CFG.token);
    return fetch(CFG.api + '?' + q.toString(), { credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, message: 'Le serveur Ianseo ne répond pas.' }; });
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>'"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[c]; }); }
  function label(v, mode) { return mode === 'coin' ? (v === 'HEADS' ? 'Pile' : v === 'TAILS' ? 'Face' : v) : v; }
  function fmt(d) { return d ? new Date(d).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'medium' }) : ''; }
  function download(name, text) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([text], { type: 'application/json;charset=utf-8' }));
    a.download = name; document.body.appendChild(a); a.click(); a.remove();
  }

  // ── Rendering ───────────────────────────────────────────────────────────
  function render() {
    var c = st.current;
    var where = CFG.tournament ? 'Compétition : <b>' + esc(CFG.tournamentName || ('#' + CFG.tournament)) + '</b>' : 'Aucune compétition ouverte : l’historique est commun.';
    var h = '<div class="toss-head"><h2>Tirage au sort</h2><span class="toss-badge">Équitable et vérifiable</span><span class="toss-where">' + where + '</span></div>' +
      '<p class="toss-intro">Départagez équitablement (barrage, ordre de tir, attribution de cible). Le résultat est scellé au verrouillage : il ne peut plus changer avant d’être révélé.</p>';
    if (st.error) h += '<div class="toss-alert bad">' + esc(st.error) + '</div>';
    if (st.notice) h += '<div class="toss-alert ok">' + esc(st.notice) + '</div>';
    h += '<div class="toss-grid"><section class="toss-card"><h3>Décision à tirer</h3>' +
      '<label class="toss-field">Mode<select data-f="mode"' + (c ? ' disabled' : '') + '><option value="coin"' + (st.mode === 'coin' ? ' selected' : '') + '>Pile ou face</option><option value="draw"' + (st.mode === 'draw' ? ' selected' : '') + '>Tirage parmi une liste</option></select></label>' +
      '<label class="toss-field">Libellé de la décision<input data-f="label" maxlength="120" placeholder="Ex. : ordre de tir cible 12" value="' + esc(st.label) + '"' + (c ? ' disabled' : '') + '></label>' +
      (st.mode === 'draw' ? '<label class="toss-field">Options (une par ligne)<textarea data-f="optionsText" rows="6"' + (c ? ' disabled' : '') + '>' + esc(st.optionsText) + '</textarea></label>' : '') +
      '<div class="toss-actions">' +
      (!c ? '<button type="button" class="toss-btn" data-a="prepare"' + (st.busy ? ' disabled' : '') + '>1. Verrouiller le tirage</button>' : '') +
      (c && c.status === 'prepared' ? '<button type="button" class="toss-btn" data-a="reveal"' + (st.busy ? ' disabled' : '') + '>2. Révéler le résultat</button>' : '') +
      (c ? '<button type="button" class="toss-btn sec" data-a="reset">Nouveau tirage</button>' : '') + '</div></section>';

    h += '<section class="toss-card toss-result"><h3>Résultat</h3>';
    if (!c) h += '<p class="toss-muted">Verrouillez d’abord un tirage.</p>';
    else if (c.status === 'prepared') h += '<div class="toss-sealed">Scellé</div><p class="toss-muted">Engagement : <code>' + esc(c.commitment.slice(0, 16)) + '…</code><br>Montrez cet engagement avant de révéler : il prouve que le résultat est déjà fixé.</p>';
    else h += '<div class="toss-big">' + esc(label(c.result, c.mode)) + '</div><p class="toss-muted">' + esc(c.label || '') + ' · révélé le ' + fmt(c.revealedAt) + '</p>' +
      '<div class="toss-actions"><button type="button" class="toss-btn sec" data-a="export">Exporter la preuve</button></div>';
    if (c) h += '<details class="toss-proof"><summary>Preuve technique (avancé)</summary><pre>' + esc(JSON.stringify(proofOf(c), null, 2)) + '</pre></details>';
    h += '</section></div>';

    h += '<section class="toss-card"><div class="toss-row"><h3>Historique</h3><span class="toss-muted">Tirages révélés, conservés dans Ianseo (' + st.history.length + ')</span>' +
      '<span class="toss-sp"><button type="button" class="toss-btn sec" data-a="exportAll"' + (st.history.length ? '' : ' disabled') + '>Exporter</button>' +
      '<button type="button" class="toss-btn sec" data-a="clear"' + (st.history.length ? '' : ' disabled') + '>Vider</button></span></div>';
    h += st.history.length ? '<div class="toss-table"><table><thead><tr><th>Révélé le</th><th>Décision</th><th>Résultat</th><th>Options</th></tr></thead><tbody>' +
      st.history.map(function (p) { return '<tr><td>' + fmt(p.revealedAt) + '</td><td>' + esc(p.label || '—') + '</td><td><b>' + esc(label(p.result, p.mode)) + '</b></td><td>' + esc(p.mode === 'coin' ? 'Pile / Face' : p.options.join(', ')) + '</td></tr>'; }).join('') +
      '</tbody></table></div>' : '<p class="toss-muted">Aucun tirage révélé pour le moment.</p>';
    h += '</section><section class="toss-card"><h3>Vérifier une preuve</h3><p class="toss-muted">Collez une preuve exportée : le serveur recalcule le tirage de façon indépendante.</p>' +
      '<textarea data-f="verifyText" rows="4" class="toss-mono"></textarea><div class="toss-actions"><button type="button" class="toss-btn sec" data-a="verify">Vérifier</button></div></section>' +
      '<p class="toss-foot">Tirage au sort ' + esc(CFG.version) + ' · module Compet+ Store</p>';
    root.innerHTML = h;
  }

  // ── Actions ─────────────────────────────────────────────────────────────
  root.addEventListener('input', function (e) {
    var f = e.target.getAttribute('data-f');
    if (f && f !== 'verifyText') st[f] = e.target.value;
    if (f === 'mode') render();
  });
  root.addEventListener('click', function (e) {
    var a = e.target.closest('[data-a]');
    if (!a) return;
    var action = a.getAttribute('data-a');
    st.error = ''; st.notice = '';
    if (action === 'prepare') {
      st.busy = true; render();
      createCommitment(st.mode, st.label.trim(), st.optionsText).then(function (c) { st.current = c; })
        .catch(function (err) { st.error = err.message; }).then(function () { st.busy = false; render(); });
    } else if (action === 'reveal') {
      st.busy = true; render();
      reveal(st.current).then(function (r) {
        st.current = r;
        return api('save', { proof: JSON.stringify(proofOf(r)) }).then(function (res) {
          if (!res.ok) st.error = res.message || 'Le tirage n’a pas pu être enregistré.';
          else st.history = res.items;
        });
      }).catch(function (err) { st.error = err.message; }).then(function () { st.busy = false; render(); });
    } else if (action === 'reset') {
      st.current = null; render();
    } else if (action === 'export') {
      download((st.current.id || 'toss') + '.json', JSON.stringify(proofOf(st.current), null, 2));
    } else if (action === 'exportAll') {
      download('tirages.json', JSON.stringify(st.history, null, 2));
    } else if (action === 'clear') {
      if (!window.confirm('Vider l’historique des tirages de cette compétition ?')) return;
      api('clear').then(function (res) { if (res.ok) st.history = []; render(); });
    } else if (action === 'verify') {
      var text = root.querySelector('[data-f="verifyText"]').value;
      api('verify', { proof: text }).then(function (res) {
        if (res.ok) st.notice = 'La preuve est valide : le résultat découle bien du tirage scellé.';
        else st.error = res.message || 'Preuve invalide.';
        render();
      });
    }
  });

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
