'use strict';
/* Didžiojo ekrano šou: efektai, pertraukos, laimės ratas. Sąrašai – inc/show.php */

/* ---------- Dalelės (viena drobė visiems efektams) ---------- */
const Fx = {
  bits: [], jobs: [], on: false,
  /** Kiekvieną kadrą iki ms kviečia make(), kuris įdeda dalelių. */
  add(ms, make, front) {
    this.jobs.push({ until: performance.now() + ms, make });
    const c = document.getElementById('fx'); c.style.zIndex = front ? 22 : '';
    if (this.on) return;
    this.on = true; c.width = innerWidth; c.height = innerHeight;
    const x = c.getContext('2d');
    const draw = t => {
      this.jobs = this.jobs.filter(j => t < j.until);
      for (const j of this.jobs) j.make(this.bits, c.width, c.height, t);
      x.clearRect(0, 0, c.width, c.height);
      this.bits = this.bits.filter(b => {
        b.x += b.vx; b.y += b.vy; b.vy += b.g || 0; b.r = (b.r || 0) + (b.vr ?? 0.12); if (b.life) b.life--;
        x.save(); x.translate(b.x, b.y);
        if (b.e) { x.rotate(Math.sin(b.r) * 0.5); x.font = `${b.w}px sans-serif`; x.fillText(b.e, -b.w / 2, b.w / 3); }
        else if (b.life != null) { x.globalAlpha = Math.min(1, b.life / 25); x.fillStyle = b.c; x.beginPath(); x.arc(0, 0, b.w, 0, 7); x.fill(); }
        else { x.rotate(b.r); x.fillStyle = b.c; x.fillRect(-b.w / 2, -b.w / 4, b.w, b.w / 2 * Math.abs(Math.cos(b.r * 2)) + 1); }
        x.restore();
        return b.life != null ? b.life > 0 : b.vy < 0 ? b.y > -80 : b.y < c.height + 80;
      });
      if (this.jobs.length || this.bits.length) requestAnimationFrame(draw);
      else { this.on = false; x.clearRect(0, 0, c.width, c.height); c.style.zIndex = ''; }
    };
    requestAnimationFrame(draw);
  },
};
const COL = ['#e0434f', '#f0b429', '#2fa56d', '#8a5bd0', '#3f9bd8'], any = a => a[Math.floor(Math.random() * a.length)];
/** Per klausimą efektai lieka už lapo, kad neuždengtų teksto; kitu metu skrenda priekyje. */
const inFront = () => S?.phase !== 'question' && S?.overlay?.type !== 'break';
function confetti(ms, front = false) {
  Fx.add(ms, (b, w) => { if (b.length < 260) for (let i = 0; i < 5; i++) b.push({ x: Math.random() * w, y: -20, vx: Math.random() * 4 - 2, vy: 3 + Math.random() * 5, r: Math.random() * 7, w: 6 + Math.random() * 10, c: any(COL) }); }, front);
}
/** up – kyla iš apačios, kitaip krinta iš viršaus */
function rain(list, up = false) {
  let k = 0;
  Fx.add(5000, (b, w, hh) => { if (k++ % 4 === 0 && b.length < 260) b.push({ x: Math.random() * w, y: up ? hh + 60 : -60, vx: Math.random() * 1.6 - 0.8, vy: (up ? -1 : 1) * (4 + Math.random() * 4), vr: 0.05, w: hh * (0.06 + Math.random() * 0.05), e: any(list) }); }, inFront());
}
function fireworks() {
  layer('night', 8500);
  let next = 0;
  Fx.add(6500, (b, w, hh, t) => {
    if (t < next) return; next = t + 380 + Math.random() * 300;
    const x = w * (0.08 + Math.random() * 0.84), y = hh * (0.1 + Math.random() * 0.45), c = any(COL), c2 = any(COL);
    for (let i = 0; i < 60; i++) { const a = i / 60 * 6.283, v = (i % 2 ? 5 : 8.5) * hh / 900 * (0.85 + Math.random() * 0.3); b.push({ x, y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, g: 0.07, vr: 0, life: 55 + Math.random() * 25, w: hh / 170, c: i % 2 ? c : c2 }); }
    Sound.firework();
  }, inFront());
}

/* ---------- Kiti vaizdai ---------- */
function temp(ms, el) { document.body.append(el); setTimeout(() => el.remove(), ms); return el; }
const layer = (cls, ms, ...kids) => temp(ms, h('div.fxl', { class: cls + (inFront() ? ' front' : ''), 'aria-hidden': 'true' }, ...kids));
/** Prasidėjus klausimui ar pertraukai priekyje nelieka nieko, kas uždengtų tekstą. */
function fxClear() { document.querySelectorAll('.fxl.front').forEach(e => e.remove()); document.getElementById('fx').style.zIndex = ''; cardHide(); }
function snowballs() {
  const edge = !inFront(), box = temp(7000, h('div.fxl.front', { 'aria-hidden': 'true' }));
  for (let i = 0; i < 14; i++) setTimeout(() => {
    const x = edge ? any([2, 4, 96, 98]) : 6 + Math.random() * 88;
    box.append(h('div.splat', { style: `left:${x}%;top:${8 + Math.random() * 74}%;--z:${0.6 + Math.random() * 0.9}` })); Sound.splat();
  }, i * 260 + Math.random() * 150);
}
function photo() {
  const n = h('div.shot', '3'); temp(4600, h('div.fxl.front.dim', { 'aria-hidden': 'true' }, n));
  [3, 2, 1].forEach((x, i) => setTimeout(() => { n.textContent = x; n.animate?.([{ transform: 'scale(1.5)' }, { transform: 'scale(1)' }], 300); Sound.beep(); }, i * 1000));
  setTimeout(() => { n.textContent = '📸'; Sound.shutter(); temp(700, h('div.flash')); }, 3000);
}
const EFFECTS = {
  confetti: () => { confetti(5000, inFront()); Sound.fanfare(); }, fireworks, snowstorm: () => { Snow.storm(); Sound.noise(0, 4, 0.4, 500, 'lowpass'); },
  santa: () => { Sound.santa(); temp(7000, h('div.sleigh', '🦌🦌🦌🛷🎅')); },
  gifts: () => { Sound.magic(); rain(['🎁', '🎁', '🎀', '🧸']); }, mandarins: () => { Sound.boing(); rain(['🍊']); }, hearts: () => { Sound.magic(); rain(['❤️', '💛', '💚'], true); },
  aurora: () => { Sound.magic(); layer('aurora', 9000, h('i'), h('i'), h('i')); }, disco: () => { Sound.disco(); layer('disco', 8000, h('i'), h('i'), h('i'), h('i'), h('i')); },
  snowballs, photo, cat: () => { Sound.meow(); temp(6000, h('div.catrun', '🧶', h('span', '🐈'))); },
  bells: () => Sound.bells(), drumroll: () => Sound.drumroll(), applause: () => Sound.applause(), buzzer: () => Sound.buzzer(), tada: () => Sound.tada(), sad: () => Sound.sad(), crickets: () => Sound.crickets(),
  suspense: () => Sound.suspense(), magic: () => Sound.magic(), boing: () => Sound.boing(), whistle: () => Sound.whistle(), cuckoo: () => Sound.cuckoo(),
  song: () => { if (S.round?.audio && !S.paused_at && /^(active|over|reveal)$/.test(stage)) { Sound.stop(); songPlay(S.round.audio, true); } },
  music: musicToggle, wheel, gift,
};
function effect(x) { if (S) EFFECTS[x.kind]?.(x); }

/* ---------- Laimės ratas ir bonusai ---------- */
let card = null, cardRun = 0;
function cardShow(ms, ...kids) { cardHide(); const run = cardRun; card = h('div.showcard', h('div.sheet', kids)); document.body.append(card); setTimeout(() => { if (run === cardRun) cardHide(); }, ms); }
/** Kviečiama ir prasidėjus klausimui, kad kortelė jo neuždengtų. */
function cardHide() { cardRun++; card?.remove(); card = null; }
const people = x => (x.ids || []).map(i => S.players.find(p => p.id === i)).filter(Boolean);
async function wheel(x) {
  const [win] = people(x), all = S.players; if (!win) return;
  const av = h('div.big'), nm = h('h2'), sub = h('p.gold', { style: 'visibility:hidden' }, x.pts ? '+' + pts(x.pts) : 'Šįkart tavo eilė!');
  cardShow(10500, h('h1', '🎡 ' + x.title), av, nm, sub);
  const run = cardRun, put = p => { av.textContent = p.avatar; nm.textContent = p.name; };
  for (let i = 0; i < 26; i++) { put(all[Math.floor(Math.random() * all.length)]); Sound.tick(false); await sleep(50 + i * i * 0.36); if (run !== cardRun) return; }
  put(win); sub.style.visibility = ''; card.classList.add('win'); Sound.tada(); confetti(2500);
}
function gift(x) {
  const l = people(x), few = x.names && l.length <= 12;
  cardShow(6500, h('div.big', '🎁'), h('h1', x.title), h('p.gold', '+' + pts(x.pts)), few && h('div.names', l.map(p => h('span.guest', h('span', p.avatar), p.name))));
  Sound.magic(); setTimeout(() => Sound.fanfare(), 500); confetti(2500);
}

/* ---------- Pertraukos, užduotys, laikmatis ---------- */
const MOVES = ['Pasiekiam eglutės viršūnę: rankos aukštyn!', 'Purtom sniegą nuo pečių', 'Lipam per kaminą: keliam kelius', 'Pakuojam dovanas: sukam rankas', 'Čiuožiam vietoje: kairė, dešinė', 'Ieškom dingusio žirnelio: pasilenkiam', 'Mojam Kalėdų Seneliui abiem rankomis', 'Giliai įkvepiam: kvepia mandarinais'];
let ovSig = '', ovEnds = null, ovLast = -1, ovKind = '';
function overlay() {
  const o = document.getElementById('overlay'), x = S.overlay, k = JSON.stringify(x);
  if (k === ovSig) return;
  const was = ovKind; ovSig = k; ovKind = x?.type === 'break' ? x.kind || 'rest' : ''; ovEnds = ovKind ? x.ends : null; ovLast = -1;
  document.body.classList.toggle('brk', !!ovKind); o.hidden = !x;
  if (ovKind && !was) { fxClear(); if (ovKind === 'task') Sound.tada(); else Sound.bells(); }
  if (!x) return o.replaceChildren();
  o.className = x.type;
  o.replaceChildren(...(ovKind ? [h('div.sheet', h('div.big', x.icon || '☕'), x.who && h('p.whoxl', x.who), h('h1', x.text), ovKind === 'move' && h('p.gold', { id: 'move' }), x.pts > 0 && h('p.gold', `🏆 ${x.mode === 'one' ? 'Įvykdžius' : 'Nugalėtojui'} +${pts(x.pts)}`), x.mode === 'race' && h('div.names', { id: 'done' }), x.ends && h('div.clock', { id: 'clock' }), ovKind !== 'timer' && ovKind !== 'task' && h('p.sub', 'Kodas prisijungti: ', h('b', S.code)))] : [h('p', '📣 ', x.text)]));
  overlayTick(); doneUi();
}
function overlayTick() {
  if (!ovKind || !S) return;
  const m = document.getElementById('move'); if (m) m.textContent = MOVES[Math.floor(Clock.now() / 10000) % MOVES.length];
  const c = document.getElementById('clock'); if (!c || !ovEnds) return;
  const s = Math.max(0, Math.ceil((ovEnds - Clock.now()) / 1000));
  if (s === ovLast) return;
  if (!s && ovKind === 'timer') { c.previousElementSibling.textContent = 'Laikas baigėsi!'; c.textContent = '⏰'; }
  else c.textContent = s ? `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}` : ovKind === 'task' ? 'Laikas baigėsi!' : 'Tuoj tęsiame!';
  c.classList.toggle('hot', s <= 10);
  if (ovLast > 0) { if (!s) Sound.gong(); else if (s <= 5) Sound.tick(true); }
  ovLast = s;
}
setInterval(overlayTick, 200);
/** musicOn – vedėjas paprašė groti dabar, musicOff – paprašė nutildyti (iki kito etapo). */
let musicOn = false, musicOff = false;
function musicToggle() {
  if (Sound.playing) { musicOn = false; musicOff = true; Sound.stop(); } else { musicOn = true; musicOff = false; if (!song.paused) songStop(); breakMusic(); }
}
/** Per pertrauką groja muzika, o jai pasibaigus grįžta tai, kas priklauso etapui. */
function breakMusic() {
  const calm = /^(rest|food|dance|gifts|air|move|charge)$/.test(ovKind);
  if (musicOff) return Sound.stop();
  if (calm) Sound.music('break');
  else if (musicOn) Sound.music('on');
  else if (Sound.playing === 'break' || Sound.playing === 'on' || (ovKind && Sound.playing)) Sound.stop();
  if (!ovKind && !Sound.playing && /^(lobby|awards|summary|finished)$/.test(stage)) Sound.music();
}
/** Kas jau paspaudė „Padariau!“ */
let doneSig = '', doneN = 0;
function doneUi() {
  const e = document.getElementById('done'); if (!e) { doneSig = ''; doneN = 0; return; }
  const l = L.done || [], k = JSON.stringify(l) + ovSig; if (k === doneSig) return; doneSig = k;
  e.replaceChildren(...(l.length ? l.slice(0, 5).map((p, i) => h('span.guest', h('b', i + 1 + '.'), h('span', p.avatar), p.name)) : [h('span.sub', 'Padarei? Spausk telefone ✋')]));
  if (l.length > doneN) { if (!doneN) Sound.tada(); else Sound.join(); } doneN = l.length;
}
