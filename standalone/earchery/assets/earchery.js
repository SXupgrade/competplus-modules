/* eArchery — small archery game for Ianseo (original game, canvas only,
   no external assets). Press to draw the bow, the sight sways with your
   breathing, release to shoot. Holding too long makes the arm shake;
   releasing too early makes the arrow drop. Wind pushes the arrow.
   12 arrows (4 ends of 3), 120 points max, leaderboard per level. */
(function () {
  'use strict';
  var CFG = window.EAR || {};
  var root = document.getElementById('ear-app');
  var W = 900, H = 600, CX = 450, CY = 255;

  var LEVELS = {
    debutant: { label: 'Débutant', dist: '18 m', desc: 'Grande cible, pas de vent. Pour découvrir.', radius: 150, sway: 7, wind: 0, windDrift: 0, spread: 3, medals: [105, 95, 80] },
    confirme: { label: 'Confirmé', dist: '30 m', desc: 'Cible moyenne, un peu de vent à compenser.', radius: 112, sway: 10, wind: 2.2, windDrift: 0, spread: 5, medals: [95, 80, 65] },
    expert: { label: 'Expert', dist: '50 m', desc: 'Petite cible, le vent change pendant la volée.', radius: 84, sway: 13, wind: 3.6, windDrift: 0.6, spread: 6.5, medals: [85, 70, 55] }
  };
  var ARROWS_PER_END = 3, ENDS = 4, FULL_DRAW_MS = 800, FATIGUE_MS = 2600;
  var RING_COLORS = ['#f4f4f4', '#f4f4f4', '#1f1f1f', '#1f1f1f', '#2563eb', '#2563eb', '#e5484d', '#e5484d', '#f2b705', '#f2b705'];

  function load(key, def) { try { var v = localStorage.getItem('ear.' + key); return v === null ? def : JSON.parse(v); } catch (e) { return def; } }
  function save(key, v) { try { localStorage.setItem('ear.' + key, JSON.stringify(v)); } catch (e) { /* ignore */ } }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>'"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[c]; }); }
  function api(action, params) {
    var q = new URLSearchParams(params || {}); q.set('action', action); q.set('token', CFG.token);
    return fetch(CFG.api + '?' + q.toString(), { credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, message: 'Classement indisponible pour le moment.' }; });
  }

  var ui = { screen: 'menu', name: load('name', ''), level: load('level', 'debutant'), sound: load('sound', true), board: [], boardLevel: null, result: null };

  // ── Game state ──────────────────────────────────────────────────────────
  var g = null;
  function newGame() {
    var L = LEVELS[ui.level];
    g = {
      L: L, arrows: [], ends: [], endArrows: [], wind: 0, drawing: false, drawStart: 0,
      pointer: { x: CX, y: CY + 40 }, aim: { x: CX, y: CY }, flight: null, popup: null, banner: null,
      t0: performance.now(), done: false
    };
    newWind();
  }
  function newWind() {
    var L = g.L;
    g.wind = L.wind ? (Math.random() * 2 - 1) * L.wind : 0;
    g.windTarget = g.wind;
  }
  function shotsFired() { return g.arrows.length; }
  function total() { return g.arrows.reduce(function (a, s) { return a + s.points; }, 0); }

  // ── Rendering (canvas) ──────────────────────────────────────────────────
  // Camera: the whole range on wide screens, a tighter portrait framing
  // around the target on phones so the target stays big enough to aim.
  var canvas, ctx2d, scale = 1, raf = 0, view = { x: 0, y: 0, w: W, h: H };
  function setupCanvas() {
    canvas = root.querySelector('canvas');
    ctx2d = canvas.getContext('2d');
    var resize = function () {
      var w = canvas.parentNode.clientWidth, dpr = window.devicePixelRatio || 1;
      view = w < 600 ? { x: CX - 260, y: 0, w: 520, h: 560 } : { x: 0, y: 0, w: W, h: H };
      var h = w * view.h / view.w;
      canvas.style.width = w + 'px'; canvas.style.height = h + 'px';
      canvas.width = Math.round(w * dpr); canvas.height = Math.round(h * dpr);
      scale = canvas.width / view.w;
    };
    resize();
    window.addEventListener('resize', resize);
  }

  function drawScene(now) {
    var c = ctx2d, L = g.L;
    c.setTransform(scale, 0, 0, scale, -view.x * scale, -view.y * scale);
    // sky, trees line, grass
    var sky = c.createLinearGradient(0, 0, 0, H);
    sky.addColorStop(0, '#bfe3ff'); sky.addColorStop(0.55, '#e9f6ff'); sky.addColorStop(0.56, '#8fcf6b'); sky.addColorStop(1, '#5aa645');
    c.fillStyle = sky; c.fillRect(-W, 0, 3 * W, H + 200);
    c.fillStyle = '#4f8f3a';
    for (var i = 0; i < 18; i++) { c.beginPath(); c.ellipse(i * 55 + 20, 330, 48, 30 + (i % 3) * 8, 0, Math.PI, 0); c.fill(); }
    c.fillStyle = 'rgba(255,255,255,.35)';
    for (i = 0; i < 6; i++) c.fillRect(0, 380 + i * 40, W, 2);
    // target stand and butt
    var R = L.radius;
    c.fillStyle = '#8a5a2b';
    c.fillRect(CX - R * 0.75, CY + R * 0.7, 10, H); c.fillRect(CX + R * 0.75 - 10, CY + R * 0.7, 10, H);
    c.fillStyle = '#d9c08a'; c.beginPath(); c.arc(CX, CY, R * 1.13, 0, Math.PI * 2); c.fill();
    c.strokeStyle = '#b89a5c'; c.lineWidth = 3; c.stroke();
    for (i = 0; i < 10; i++) {
      c.beginPath(); c.arc(CX, CY, R * (10 - i) / 10, 0, Math.PI * 2);
      c.fillStyle = RING_COLORS[i]; c.fill();
      c.strokeStyle = i < 2 ? '#bbb' : (i === 2 || i === 3) ? '#555' : 'rgba(0,0,0,.35)'; c.lineWidth = 1; c.stroke();
    }
    c.beginPath(); c.arc(CX, CY, R * 0.05, 0, Math.PI * 2); c.strokeStyle = 'rgba(0,0,0,.45)'; c.stroke();
    c.beginPath(); c.moveTo(CX - 4, CY); c.lineTo(CX + 4, CY); c.moveTo(CX, CY - 4); c.lineTo(CX, CY + 4); c.stroke();
    // arrows planted in this end
    g.endArrows.forEach(function (s) { drawPlanted(s.x, s.y); });
    // flight
    if (g.flight) {
      var p = Math.min(1, (now - g.flight.start) / 420), e = 1 - Math.pow(1 - p, 2);
      var fx = CX + (g.flight.x - CX) * e, fy = H + 40 + (g.flight.y - H - 40) * e - Math.sin(p * Math.PI) * 60;
      var len = 120 * (1 - e) + 18;
      c.strokeStyle = '#3b2a1a'; c.lineWidth = 4 * (1 - e) + 2; c.lineCap = 'round';
      c.beginPath(); c.moveTo(fx, fy); c.lineTo(fx + (CX - fx) * 0.0, fy + len); c.stroke();
      if (p >= 1) landArrow();
    }
    // sight
    if (!g.flight && !g.done) {
      var a = g.aim, drawP = g.drawing ? Math.min(1, (now - g.drawStart) / FULL_DRAW_MS) : 0;
      c.globalAlpha = g.drawing ? 1 : 0.55;
      c.strokeStyle = '#0b1f3a'; c.lineWidth = 2;
      c.beginPath(); c.arc(a.x, a.y, 16, 0, Math.PI * 2); c.stroke();
      c.beginPath(); c.moveTo(a.x - 24, a.y); c.lineTo(a.x - 8, a.y); c.moveTo(a.x + 8, a.y); c.lineTo(a.x + 24, a.y);
      c.moveTo(a.x, a.y - 24); c.lineTo(a.x, a.y - 8); c.moveTo(a.x, a.y + 8); c.lineTo(a.x, a.y + 24); c.stroke();
      c.fillStyle = '#e5484d'; c.beginPath(); c.arc(a.x, a.y, 2.5, 0, Math.PI * 2); c.fill();
      if (g.drawing) {
        c.strokeStyle = drawP >= 1 ? '#16a34a' : '#f2b705'; c.lineWidth = 5;
        c.beginPath(); c.arc(a.x, a.y, 30, -Math.PI / 2, -Math.PI / 2 + Math.PI * 2 * drawP); c.stroke();
      }
      c.globalAlpha = 1;
    }
    // popup score
    if (g.popup) {
      var age = (now - g.popup.at) / 900;
      if (age > 1) g.popup = null;
      else {
        c.globalAlpha = 1 - age; c.fillStyle = '#0b1f3a'; c.font = '800 34px system-ui, sans-serif'; c.textAlign = 'center';
        c.fillText(g.popup.text, g.popup.x, g.popup.y - 26 - age * 30); c.globalAlpha = 1;
      }
    }
    // end banner
    if (g.banner) {
      var b = (now - g.banner.at) / 1600;
      if (b > 1) { g.banner = null; nextEnd(); }
      else {
        c.fillStyle = 'rgba(11,31,58,.82)'; c.fillRect(view.x, view.y + view.h / 2 - 48, view.w, 96);
        c.fillStyle = '#fff'; c.textAlign = 'center'; c.font = '700 30px system-ui, sans-serif';
        c.fillText(g.banner.text, view.x + view.w / 2, view.y + view.h / 2 + 10);
      }
    }
  }
  function drawPlanted(x, y) {
    var c = ctx2d;
    c.strokeStyle = '#3b2a1a'; c.lineWidth = 3; c.lineCap = 'round';
    c.beginPath(); c.moveTo(x, y); c.lineTo(x + 7, y + 22); c.stroke();
    c.fillStyle = '#e5484d'; c.beginPath(); c.moveTo(x + 7, y + 22); c.lineTo(x + 2, y + 32); c.lineTo(x + 12, y + 30); c.fill();
    c.fillStyle = '#111'; c.beginPath(); c.arc(x, y, 2.6, 0, Math.PI * 2); c.fill();
  }

  // ── Mechanics ───────────────────────────────────────────────────────────
  function updateAim(now) {
    var L = g.L, t = (now - g.t0) / 1000;
    var fatigue = 1, held = g.drawing ? now - g.drawStart : 0;
    if (held > FATIGUE_MS) fatigue += Math.min(2, (held - FATIGUE_MS) / 1500);
    var amp = L.sway * (g.drawing ? fatigue : 0.4);
    g.aim.x = g.pointer.x + amp * (Math.sin(t * 1.7) + 0.6 * Math.sin(t * 3.1 + 1.3));
    g.aim.y = g.pointer.y + amp * (Math.cos(t * 1.3 + 0.5) + 0.5 * Math.sin(t * 2.3 + 2.1)) * 0.8;
    if (L.windDrift && g.drawing) {
      if (Math.random() < 0.01) g.windTarget = Math.max(-L.wind, Math.min(L.wind, g.wind + (Math.random() * 2 - 1) * L.windDrift * 2));
      g.wind += (g.windTarget - g.wind) * 0.02;
    }
  }
  function gauss() { var u = 1 - Math.random(), v = Math.random(); return Math.sqrt(-2 * Math.log(u)) * Math.cos(2 * Math.PI * v); }

  function startDraw() {
    if (g.done || g.flight || g.banner) return;
    g.drawing = true; g.drawStart = performance.now(); hud();
  }
  function release() {
    if (!g.drawing) return;
    var now = performance.now(), L = g.L, power = Math.min(1, (now - g.drawStart) / FULL_DRAW_MS);
    g.drawing = false;
    var x = g.aim.x + g.wind * 14 + gauss() * L.spread;
    var y = g.aim.y + gauss() * L.spread + (1 - power) * 70; // not fully drawn: the arrow drops
    g.flight = { start: now, x: x, y: y, short: power < 1 };
  }
  function scoreAt(x, y) {
    var d = Math.hypot(x - CX, y - CY) / g.L.radius;
    if (d > 1) return { points: 0, label: 'M', x: false };
    var points = Math.min(10, 10 - Math.floor(d * 10));
    return { points: points, label: d <= 0.05 ? 'X' : String(points), x: d <= 0.05 };
  }
  function landArrow() {
    var f = g.flight; g.flight = null;
    var s = scoreAt(f.x, f.y); s.x0 = f.x; s.y0 = f.y;
    var shot = { x: f.x, y: f.y, points: s.points, label: s.label, isX: s.x, short: f.short };
    g.arrows.push(shot); g.endArrows.push(shot);
    g.popup = { at: performance.now(), x: f.x, y: f.y, text: s.label === 'M' ? 'Raté !' : (s.label === 'X' ? 'X !' : '+' + s.points) };
    sound(s.points);
    if (g.endArrows.length === ARROWS_PER_END) {
      var endTotal = g.endArrows.reduce(function (a, b) { return a + b.points; }, 0);
      g.ends.push(endTotal);
      g.banner = { at: performance.now() + 500, text: 'Volée ' + g.ends.length + ' : ' + endTotal + ' points' };
    }
    hud();
  }
  function nextEnd() {
    g.endArrows = [];
    if (g.ends.length >= ENDS) { finish(); return; }
    newWind(); hud();
  }

  var audio = null;
  function sound(points) {
    if (!ui.sound) return;
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      var o = audio.createOscillator(), gn = audio.createGain();
      o.type = 'triangle'; o.frequency.value = points ? 180 + points * 22 : 110;
      gn.gain.setValueAtTime(0.25, audio.currentTime); gn.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + 0.18);
      o.connect(gn); gn.connect(audio.destination); o.start(); o.stop(audio.currentTime + 0.2);
    } catch (e) { /* no sound */ }
  }

  function loop(now) {
    if (ui.screen !== 'play') return;
    updateAim(now);
    drawScene(now);
    if (g.drawing || g.L.windDrift) hudWind();
    raf = requestAnimationFrame(loop);
  }

  // ── Screens ─────────────────────────────────────────────────────────────
  function render() {
    cancelAnimationFrame(raf);
    if (ui.screen === 'menu') renderMenu();
    else if (ui.screen === 'play') renderPlay();
    else renderEnd();
  }

  function renderMenu() {
    root.innerHTML = '<div class="ea-menu"><div class="ea-hero"><div class="ea-logo" aria-hidden="true">🎯</div><div><h2>eArchery</h2><p>Bandez, visez, relâchez. 12 flèches pour faire le meilleur score du club.</p></div></div>' +
      '<label class="ea-field"><span>Votre nom</span><input data-f="name" maxlength="20" placeholder="Ex. : Léa" value="' + esc(ui.name) + '"></label>' +
      '<div class="ea-levels">' + Object.keys(LEVELS).map(function (k) {
        var L = LEVELS[k];
        return '<button type="button" class="ea-level' + (ui.level === k ? ' on' : '') + '" data-level="' + k + '"><b>' + L.label + '</b><span>' + L.dist + '</span><small>' + L.desc + '</small></button>';
      }).join('') + '</div>' +
      '<button type="button" class="ea-btn big" data-a="play">Jouer</button>' +
      '<details class="ea-how"><summary>Comment jouer ?</summary><ol>' +
      '<li><b>Appuyez</b> (clic, doigt ou barre d’espace) pour bander l’arc : le cercle autour du viseur se remplit.</li>' +
      '<li><b>Visez</b> en déplaçant la souris ou le doigt (au clavier : flèches). Le viseur bouge avec la respiration.</li>' +
      '<li><b>Relâchez</b> quand le cercle est vert. Trop tôt, la flèche tombe ; trop tard, le bras tremble.</li>' +
      '<li>Le <b>vent</b> pousse la flèche : visez un peu de l’autre côté.</li></ol></details>' +
      '<section class="ea-board-box"><h3>Meilleurs scores · ' + esc(LEVELS[ui.level].label) + '</h3>' + boardHtml(null) + '</section>' +
      '<div class="ea-foot"><label><input type="checkbox" data-f="sound"' + (ui.sound ? ' checked' : '') + '> Son</label><span>eArchery ' + esc(CFG.version) + ' · module Compet+ Store</span></div></div>';
    loadBoard(ui.level);
  }

  function boardHtml(highlight) {
    if (ui.boardLevel !== ui.level) return '<p class="ea-muted">Chargement…</p>';
    if (!ui.board.length) return '<p class="ea-muted">Personne n’a encore joué à ce niveau. À vous l’honneur !</p>';
    return '<ol class="ea-board">' + ui.board.slice(0, 10).map(function (r, i) {
      return '<li class="' + (highlight === i + 1 ? 'me' : '') + '"><span class="ea-rank">' + (['🥇', '🥈', '🥉'][i] || (i + 1)) + '</span><b>' + esc(r.name) + '</b>' +
        '<small>' + esc(r.tens) + '×10 · ' + esc(r.xs) + '×X</small><span class="ea-pts">' + esc(r.score) + '</span></li>';
    }).join('') + '</ol>';
  }
  function loadBoard(level) {
    api('board', { level: level }).then(function (res) {
      ui.board = res.ok ? res.items : []; ui.boardLevel = level;
      var box = root.querySelector('.ea-board-box');
      if (box && ui.screen === 'menu') box.innerHTML = '<h3>Meilleurs scores · ' + esc(LEVELS[level].label) + '</h3>' + boardHtml(null);
    });
  }

  function renderPlay() {
    root.innerHTML = '<div class="ea-play"><div class="ea-hud">' +
      '<div class="ea-stat"><small>Score</small><b data-h="score">0</b></div>' +
      '<div class="ea-stat"><small>Flèche</small><b data-h="shot">1 / 12</b></div>' +
      '<div class="ea-stat"><small>Volées</small><b data-h="ends">—</b></div>' +
      '<div class="ea-stat wind"><small>Vent</small><b data-h="wind">—</b></div>' +
      '<button type="button" class="ea-btn ghost small" data-a="quit">Quitter</button></div>' +
      '<div class="ea-stage"><canvas aria-label="Terrain de tir : appuyez pour bander l’arc, relâchez pour tirer" role="img"></canvas>' +
      '<div class="ea-hint" data-h="hint">Appuyez pour bander l’arc, relâchez pour tirer</div></div></div>';
    setupCanvas(); bindPlay(); hud();
    raf = requestAnimationFrame(loop);
  }
  function hud() {
    var q = function (k) { return root.querySelector('[data-h="' + k + '"]'); };
    if (!q('score')) return;
    q('score').textContent = total();
    q('shot').textContent = Math.min(12, shotsFired() + 1) + ' / 12';
    q('ends').textContent = g.ends.length ? g.ends.join(' · ') : '—';
    q('hint').textContent = g.drawing ? 'Relâchez quand le cercle est vert' : (shotsFired() ? '' : 'Appuyez pour bander l’arc, relâchez pour tirer');
    hudWind();
  }
  function hudWind() {
    var el = root.querySelector('[data-h="wind"]');
    if (!el) return;
    var w = g.wind, kmh = Math.round(Math.abs(w) * 4);
    el.textContent = !g.L.wind || kmh === 0 ? 'Calme' : (w > 0 ? '→ ' : '← ') + kmh + ' km/h';
  }

  function bindPlay() {
    var toLogical = function (e) {
      var r = canvas.getBoundingClientRect();
      return { x: view.x + (e.clientX - r.left) * view.w / r.width, y: view.y + (e.clientY - r.top) * view.h / r.height };
    };
    var offsetY = 0;
    canvas.addEventListener('pointerdown', function (e) {
      e.preventDefault();
      offsetY = e.pointerType === 'touch' ? -70 : 0; // keep the sight visible above the finger
      var p = toLogical(e); g.pointer = { x: p.x, y: p.y + offsetY };
      try { canvas.setPointerCapture(e.pointerId); } catch (err) { /* ignore */ }
      startDraw();
    });
    canvas.addEventListener('pointermove', function (e) { var p = toLogical(e); g.pointer = { x: p.x, y: p.y + offsetY }; });
    canvas.addEventListener('pointerup', function () { release(); hud(); });
    canvas.addEventListener('pointercancel', function () { g.drawing = false; hud(); });
    canvas.addEventListener('contextmenu', function (e) { e.preventDefault(); });
  }
  document.addEventListener('keydown', function (e) {
    if (ui.screen !== 'play' || !g) return;
    if (e.code === 'Space') { e.preventDefault(); if (!e.repeat) startDraw(); }
    var step = 6, k = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[e.key];
    if (k) { e.preventDefault(); g.pointer.x += k[0]; g.pointer.y += k[1]; }
  });
  document.addEventListener('keyup', function (e) {
    if (ui.screen === 'play' && g && e.code === 'Space') { e.preventDefault(); release(); hud(); }
  });

  function medalFor(score) {
    var m = g.L.medals;
    if (score >= m[0]) return ['🥇', 'Médaille d’or'];
    if (score >= m[1]) return ['🥈', 'Médaille d’argent'];
    if (score >= m[2]) return ['🥉', 'Médaille de bronze'];
    return ['🎯', 'Bien joué'];
  }
  function finish() {
    g.done = true;
    var score = total(), tens = g.arrows.filter(function (a) { return a.points === 10; }).length, xs = g.arrows.filter(function (a) { return a.isX; }).length;
    ui.result = { score: score, tens: tens, xs: xs, ends: g.ends.slice(), arrows: g.arrows.map(function (a) { return a.label; }), rank: null, saving: true };
    ui.screen = 'end'; render();
    api('save', { level: ui.level, name: ui.name, score: score, tens: tens, xs: xs }).then(function (res) {
      ui.result.saving = false;
      if (res.ok) { ui.board = res.items; ui.boardLevel = ui.level; ui.result.rank = res.rank; }
      else ui.result.error = res.message;
      if (ui.screen === 'end') render();
    });
  }

  function renderEnd() {
    var r = ui.result, m = medalFor(r.score), best = r.rank === 1;
    root.innerHTML = '<div class="ea-end"><div class="ea-medal" aria-hidden="true">' + m[0] + '</div><h2>' + r.score + ' <small>/ 120</small></h2>' +
      '<p class="ea-sub">' + m[1] + ' · ' + esc(LEVELS[ui.level].label) + ' · ' + r.tens + ' × 10 dont ' + r.xs + ' X</p>' +
      (r.saving ? '<p class="ea-muted">Enregistrement du score…</p>' : (best ? '<p class="ea-best">🎉 Nouveau record du classement !</p>'
        : (r.rank ? '<p class="ea-good">Vous êtes ' + r.rank + (r.rank === 1 ? 'er' : 'e') + ' du classement.</p>' : (r.error ? '<p class="ea-muted">' + esc(r.error) + '</p>' : '<p class="ea-muted">Pas dans les 20 meilleurs cette fois-ci.</p>')))) +
      '<div class="ea-ends">' + r.ends.map(function (e, i) {
        return '<div><small>Volée ' + (i + 1) + '</small><span>' + r.arrows.slice(i * 3, i * 3 + 3).map(esc).join(' ') + '</span><b>' + e + '</b></div>';
      }).join('') + '</div>' +
      '<div class="ea-actions"><button type="button" class="ea-btn big" data-a="play">Rejouer</button><button type="button" class="ea-btn ghost" data-a="menu">Changer de niveau</button></div>' +
      '<section class="ea-board-box"><h3>Meilleurs scores · ' + esc(LEVELS[ui.level].label) + '</h3>' + boardHtml(r.rank) + '</section></div>';
  }

  // ── Menu events ─────────────────────────────────────────────────────────
  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-level],[data-a]');
    if (!t) return;
    if (t.hasAttribute('data-level')) { ui.level = t.getAttribute('data-level'); save('level', ui.level); renderMenu(); return; }
    var a = t.getAttribute('data-a');
    if (a === 'play') {
      var n = root.querySelector('[data-f="name"]');
      if (n) { ui.name = n.value.trim(); save('name', ui.name); }
      newGame(); ui.screen = 'play'; render();
    } else if (a === 'menu' || a === 'quit') { ui.screen = 'menu'; render(); }
  });
  root.addEventListener('change', function (e) {
    if (e.target.getAttribute('data-f') === 'sound') { ui.sound = e.target.checked; save('sound', ui.sound); }
  });
  root.addEventListener('input', function (e) {
    if (e.target.getAttribute('data-f') === 'name') { ui.name = e.target.value; save('name', ui.name.trim()); }
  });

  render();
})();
