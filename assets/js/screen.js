'use strict';
/* Didysis ekranas (kompiuteris per HDMI) */
const params = new URLSearchParams(location.search);
let CODE = (params.get('k') || '').toUpperCase(), KEY = params.get('s') || '';
let S = null, L = { answered: [], active: 0 }, live = null, stage = '', sig = '', lastSec = -1, lastReact = -1, lastFx = null, started = false, slide = 0, slideAt = 0;
const song = new Audio(); song.preload = 'auto';

/* ---------- Failai iš anksto: visas nuotraukas ir dainas ekranas parsisiunčia dar laukiamajame ---------- */
const Pre = {
  got: new Map(), keep: [], list: [], bad: new Set(), size: 0, MAX: 400 * 1048576,
  TYPES: { jpg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif', mp3: 'audio/mpeg', m4a: 'audio/mp4', aac: 'audio/aac', wav: 'audio/wav' },
  url(f) { return this.got.get(f) || media(f); },
  async run() {
    for (;;) {
      let wait = 10000;
      try {
        this.list = (await api('screen_media', { code: CODE, key: KEY })).files; this.ui();
        const todo = [...new Map(this.list.filter(x => !this.got.has(x.file)).map(x => [x.file, x])).values()];
        // Po du vienu metu, kad telefonams liktų interneto.
        await Promise.all([0, 1].map(async () => { for (let x; (x = todo.shift());) await this.load(x); }));
        if (this.bad.size) wait = 4000;
      } catch { wait = 3000; }
      await sleep(wait);
    }
  },
  async load({ file, kind }) {
    const ctl = new AbortController(), t = setTimeout(() => ctl.abort(), 120000);
    try {
      const r = await fetch(media(file), { signal: ctl.signal });
      if (!r.ok) throw new Error(r.status);
      const data = await r.arrayBuffer(); if (!data.byteLength) throw new Error('tuščias');
      let url = '';
      // Labai didelių rinkinių neperkrauname į atmintį – likusius naršyklė ims iš serverio.
      if (this.size + data.byteLength <= this.MAX) { url = URL.createObjectURL(new Blob([data], { type: this.TYPES[file.split('.').pop()] || '' })); this.size += data.byteLength; }
      if (kind === 'image') { const i = new Image(); i.src = url || media(file); await i.decode(); this.keep.push(i); }
      this.got.set(file, url); this.bad.delete(file);
    } catch { this.bad.add(file); }
    finally { clearTimeout(t); this.ui(); }
  },
  stat() {
    const f = [...new Set(this.list.map(x => x.file))];
    return { n: f.filter(x => this.got.has(x)).length, total: f.length, bad: [...new Set(this.list.filter(x => this.bad.has(x.file)).map(x => x.q))], song: songState };
  },
  ui() {
    const e = document.getElementById('ready'); if (!e) return;
    const { n, total, bad } = this.stat(); e.hidden = !total;
    e.textContent = n === total ? `✅ Paruošta ${n} iš ${total}` : `${bad.length ? '⚠️' : '⏳'} Paruošta ${n} iš ${total}`;
  },
};
/* ---------- Dainos ---------- */
let songFile = '', songState = '', songRun = 0;
function songLoad(f, direct = false) { songFile = f; song.src = direct ? media(f) + '?r=' + Date.now() : Pre.url(f); song.load(); }
/** Nepavykus bando dar kelis kartus tiesiai iš serverio. restart – groti nuo pradžių. */
async function songPlay(f, restart = false) {
  const run = ++songRun; songState = '';
  for (let i = 0; i < 4 && run === songRun; i++) {
    if (i || restart || songFile !== f || song.error) songLoad(f, i > 0);
    song.volume = S.set.volume / 100;
    try { await song.play(); if (run === songRun) songState = 'playing'; return; }
    catch (e) {
      if (run !== songRun) return;
      if (e.name === 'NotAllowedError') { songState = 'blocked'; toast('Naršyklė neleidžia groti. Spustelėk ekraną.', true); document.addEventListener('click', () => { if (run === songRun) songPlay(f); }, { once: true }); return; }
      await sleep(700);
    }
  }
  if (run === songRun) { songState = 'error'; toast('Garso paleisti nepavyko', true); }
}
function songStop() { songRun++; songState = ''; if (!song.paused) song.pause(); }
// Nutrūkus siuntimui viduryje dainos – paleidžia iš naujo.
song.addEventListener('error', () => { if (songState === 'playing' && songFile) songPlay(songFile); });
const wait = (icon, t, sub) => h('section.center', h('div.big', icon), h('h1', t), sub && h('p.sub', sub));

async function boot() {
  Clock.sync();
  try { S = await api('screen_state', { code: CODE, key: KEY }); }
  catch (e) {
    if (e.status === 401) return loginView();
    show(wait('🎄', window.KAL.title, e.message));
    return void setTimeout(boot, 4000);
  }
  CODE = S.code; Pre.run();
  show(h('section.center', h('div.big', '🎄'), h('h1.title', S.title), h('button.start', { onclick: begin }, 'Pradėti rodymą'), h('p.sub', 'Įjungs garsą ir visą ekraną')));
}
function loginView() {
  show(h('section.center', h('div.big', '🎄'), h('h1.title', window.KAL.title), h('form.login', { onsubmit: act(async e => { const f = new FormData(e.target); await api('login', { name: f.get('name'), pin: f.get('pin') }); boot(); }) },
    h('p.sub', 'Prisijunk kaip administratorius'), h('input', { name: 'name', placeholder: 'Vardas', required: true, 'aria-label': 'Vardas' }), h('input', { name: 'pin', placeholder: 'PIN', inputmode: 'numeric', maxlength: 4, required: true, type: 'password', 'aria-label': 'PIN' }), h('button.start', 'Prisijungti'))));
}
let wl = null;
async function wake() { try { if (!wl || wl.released) wl = await navigator.wakeLock?.request('screen'); } catch { /* nepalaikoma */ } }
function begin() {
  Sound.unlock();
  // Safari leis groti tik tam elementui, kuris paleistas paspaudimu.
  song.src = 'data:audio/wav;base64,UklGRiQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQAAAAA='; song.play().catch(() => {});
  const d = document.documentElement; (d.requestFullscreen || d.webkitRequestFullscreen)?.call(d)?.catch?.(() => {});
  wake(); document.addEventListener('visibilitychange', () => { if (!document.hidden) wake(); });
  started = true;
  live = new Live(CODE, () => api('screen_state', { code: CODE, key: KEY }));
  live.onstate = s => { S = s; Sound.apply(s.set); s.set.snow ? Snow.start() : Snow.stop(); update(); };
  live.onerror = e => { if (e.status === 401 || e.status === 404) location.reload(); else setTimeout(() => live.refresh(), 1000); };
  poll();
}
/** Skaitiklis, reakcijos, efektai */
async function poll() {
  let sent = '', sentAt = 0;
  for (;;) {
    try {
      const ready = Pre.stat(), k = JSON.stringify(ready), tell = k !== sent || Date.now() - sentAt > 5000;
      const x = await api('screen_live', { code: CODE, key: KEY, after: lastReact, ...(tell && { ready }) }, 4000);
      if (tell) { sent = k; sentAt = Date.now(); }
      if (lastReact < 0) { lastReact = x.last_reaction; lastFx = x.fx?.id || null; }
      const had = L.answered.length;
      L = x;
      if (x.answered.length > had) Sound.bell(1568, 0, 0.05, 0.25);
      for (const r of x.reactions) { lastReact = Math.max(lastReact, r.id); floatEmoji(r); }
      if (x.fx && x.fx.id !== lastFx) { lastFx = x.fx.id; effect(x.fx.kind); }
      liveUi();
    } catch { /* ryšiu rūpinasi Live */ }
    await sleep(700);
  }
}
/** Reakcijos kyla tik pakraščiais, kad neuždengtų klausimo */
function floatEmoji(r) {
  const e = h('div.float', { style: `left:${Math.random() < .5 ? 5 : 95}%;animation-duration:${3 + Math.random() * 2}s` }, r.emoji, h('small', r.name));
  document.getElementById('react').append(e); setTimeout(() => e.remove(), 5000);
}

function stageNow() {
  if (S.phase !== 'question') return S.phase + (S.phase === 'podium' ? S.podium_step : '');
  if (S.paused_at) return 'paused';
  const n = Clock.now(); return n < S.round.starts_at ? 'countdown' : n < S.round.ends_at ? 'active' : 'over';
}
/** Jei turinys netelpa į lapą, jį proporcingai sumažina, kad niekas nesikirstų ir neišlįstų. */
function fit() {
  const sec = document.querySelector('#app>section'); if (!sec) return;
  const box = sec.querySelector('.guests') || sec, inner = sec.querySelectorAll('.stagebox,.rbody,.rmain');
  const over = e => e.scrollHeight > e.clientHeight + 2 || e.scrollWidth > e.clientWidth + 2;
  for (let z = 1; z >= 0.4; z -= 0.05) { box.style.zoom = z; if (!over(box) && ![...inner].some(over)) break; }
}
const draw = v => { show(v); fit(); };
document.fonts?.ready.then(fit);
function update() {
  if (!S || !started) return;
  overlay();
  const st = stageNow(), { starts_at, ends_at, duration, ...round } = S.round || {};
  const s2 = JSON.stringify([st, round, S.result, S.board, S.team_board, S.set, S.phase === 'lobby' || S.phase === 'question' ? S.players : 0, S.awards, S.pos, S.total, S.title, S.wagered, S.phase === 'summary' ? S.summary : 0]);
  if (s2 === sig) return;
  const changed = st !== stage, prev = stage;
  const before = sig && S.phase === 'lobby' ? document.querySelectorAll('.guest').length : 0;
  sig = s2; stage = st;
  const V = { lobby: lobbyView, wager: wagerView, question: { countdown: countView, active: questionView, over: questionView, paused: () => wait('⏸️', 'Pauzė', 'Tuoj tęsime') }[st], reveal: revealView, board: boardView, podium: podiumView, awards: awardsView, summary: summaryView, finished: finishView };
  draw(V[S.phase](changed));
  if (S.phase === 'lobby' && before && S.players.length > before) Sound.join();
  if (changed) enter(st, prev);
  Pre.ui(); liveUi(); tickUi();
}
/** Garsai ir efektai pereinant į naują etapą */
function enter(st, prev) {
  if (st === 'lobby') Sound.music(); else if (/^(podium3|awards|summary|finished)$/.test(st)) { if (st !== 'podium3') Sound.music(); } else Sound.stop();
  if (st === 'active') {
    if (prev !== 'paused') Sound.go();
    if (S.round.audio) songPlay(S.round.audio);
  } else songStop();
  if (st === 'over') Sound.gong();
  if (st === 'reveal') Sound.reveal();
  if (st === 'podium0') Sound.drumroll(1.5);
  if (st === 'podium1' || st === 'podium2') { Sound.drumroll(1.2); setTimeout(() => Sound.fanfare(), 1300); }
  if (st === 'podium3') { Sound.drumroll(2.6); setTimeout(() => { Sound.fanfare(); confetti(9000); Sound.applause(); }, 2700); }
  if (st === 'summary') { slide = 0; slideAt = Date.now(); }
  if (st === 'countdown') { lastSec = -1; if (S.round.image) new Image().src = Pre.url(S.round.image); if (S.round.audio) songLoad(S.round.audio); }
}

const joinUrl = () => new URL(BASE, location.href).href + '?k=' + S.code;
function qr() {
  const q = qrcode(0, 'M'); q.addData(joinUrl()); q.make();
  const n = q.getModuleCount(); let d = '';
  for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) if (q.isDark(y, x)) d += `M${x} ${y}h1v1h-1z`;
  const box = h('div.qr'); box.innerHTML = `<svg viewBox="-3 -3 ${n + 6} ${n + 6}" role="img" aria-label="QR kodas"><path d="${d}" fill="#0b1f2a" shape-rendering="crispEdges"/></svg>`;
  return box;
}
function lobbyView() {
  const u = new URL(BASE, location.href);
  return h('section.lobby', h('div.invite', qr(), h('p', 'Nuskaityk telefonu arba atidaryk'), h('b.url', (u.host + u.pathname).replace(/\/$/, '')), h('p', 'ir įrašyk kodą'), h('div.bigcode', S.code)),
    h('div.guests', h('h1.title', S.title), S.test && h('p.sub', 'Bandomasis žaidimas'),
      S.teams ? h('div.teamcols', S.teams.map((t, i) => h('div', h('h2', t), h('div.guestlist', S.players.filter(p => p.team === i).map(guest))))) : h('div.guestlist', { class: S.players.length > 24 ? 'small' : '' }, S.players.map(guest)),
      h('p.chip.total', S.players.length ? `Žaidėjų: ${S.players.length}` : 'Laukiame pirmojo svečio…'), h('p.chip.total', { id: 'ready', hidden: true })));
}
const guest = p => h('div.guest', { id: 'g' + p.id }, h('span', p.avatar), p.name);
function wagerView() { return h('section.center', h('div.big', '🎲'), h('h1', 'Statymų metas!'), h('p.sub', 'Telefone pasirink, kiek taškų statai už kitą klausimą'), candle(), h('p.sub', { id: 'wagered' })); }
function countView() {
  const r = S.round;
  return h('section.center', h('p.chip', `Klausimas ${S.pos + 1} iš ${S.total}`), h('h1.kind', typeName(r)), r.category && h('p.sub', r.category), h('div.count', { id: 'count' }), r.mult > 1 && h('p.gold', `✨ Auksinis klausimas: taškai ×${r.mult} ✨`), r.mult === 0 && h('p.sub', 'Be taškų – tik dėl smagumo'), !r.scored && h('p.sub', 'Jokių teisingų atsakymų – tik tavo nuomonė'));
}
/** Laikmatis – deganti žvakė */
const candle = () => h('div.candle', h('div.wax', { id: 'wax' }, h('div.flame')), h('b', { id: 'left' }));

function head(r) {
  return h('div.qhead', h('div', h('p.chip', `${S.pos + 1} / ${S.total} · ${typeName(r)}`), r.mult > 1 && h('p.gold', `✨ ×${r.mult}`)), h('h1.question', { class: r.text.length > 110 ? 'long' : '' }, r.text));
}
function questionView() {
  const r = S.round, o = r.options;
  const big = r.emoji || r.image || r.quote || r.audio;
  return h('section.play', head(r), h('div.mid', candle(),
    h('div.stagebox', r.emoji && h('div.emoji', { class: r.image ? 'sm' : '' }, r.emoji), r.quote && h('blockquote', r.quote), r.audio && h('div.eq', h('i'), h('i'), h('i'), h('i'), h('i')),
      r.image && pic(r.image, { id: r.blur ? 'blurimg' : null, style: r.blur ? 'filter:blur(3rem)' : '' }, Pre.url(r.image), fit), !big && !o && r.type !== 'pairs' && h('div.emoji', { number: '🔢', text: '✍️', cloud: '💭', open: '✍️', scale: '🌡️', mostlikely: '👀' }[r.type] || '📱'),
      r.number && r.number.min != null && r.number.max != null && h('p.sub', `Nuo ${num(r.number.min)} iki ${num(r.number.max)} ${r.number.unit}`),
      r.type === 'scale' && h('p.sub', `1 – ${r.scale.min || 'visai ne'}   …   5 – ${r.scale.max || 'labai'}`), r.hint && h('p.hint', '💡 ' + r.hint), !o && h('p.sub', r.left ? '' : 'Atsakyk savo telefone')),
    h('div.counter', { hidden: !S.set.screen_counter }, h('b', { id: 'cnt' }, '0'), h('span', 'atsakė'))),
    r.left && h('div.pairs', h('div', r.left.map(x => h('div.opt.n', x.text))), h('div', r.right.map(x => h('div.opt.n', x.text)))),
    o && h('div.opts', { class: o.length > 4 ? 'three' : '' }, o.map((x, i) => h('div', { class: `opt ${r.neutral ? 'n' : 'c' + i % 8}` }, x.avatar ? h('span.s', x.avatar) : !r.neutral && h('span.s', SYMBOLS[i % 8]), h('span', x.text)))),
    S.set.screen_names && h('div.who', { id: 'who' }, S.players.map(p => h('span', { 'data-id': p.id, title: p.name }, p.avatar))));
}
function bars(res) {
  const max = Math.max(1, ...res.options.map(o => o.count));
  return h('div.bars', { class: res.options.length > 5 ? 'dense' : '' }, res.options.map(o => h('div.barrow', { class: !res.scored ? '' : o.ok ? 'ok' : 'no' }, h('span', o.ok && res.scored ? '✔ ' : '', o.avatar ? o.avatar + ' ' : '', o.text), h('div', h('i', { style: `--w:${100 * o.count / max}%` })), h('b', o.count))));
}
function resultBody(res, type) {
  if (res.options) return res.options.length ? bars(res) : h('p.sub', 'Niekas neatsakė');
  if (res.scale) { const max = Math.max(1, ...res.scale); return h('div', h('div.cols', res.scale.map((n, i) => h('div', h('b', n), h('i', { style: `--h:${100 * n / max}%` }), h('span', ['🥶', '🙁', '😐', '🙂', '🤩'][i], ' ', i + 1)))), h('p.avg', res.avg != null ? `Vidurkis ${String(res.avg).replace('.', ',')}` : 'Niekas neatsakė')); }
  if (res.order) return h('ol.order', res.order.map(t => h('li', t)));
  if (res.pairs) return h('div.order', res.pairs.map(p => h('li', h('b', p[0]), ' → ', p[1])));
  if (type === 'cloud') { const m = Math.max(1, ...res.words.map(w => w.count)); return res.words.length ? h('div.cloud', res.words.map((w, i) => h('span', { class: 't' + i % 4, style: `font-size:${2 + 4.5 * w.count / m}rem` }, w.text))) : h('p.sub', 'Žodžiai dar tikrinami…'); }
  if (type === 'open') return res.texts.length ? h('div.notes', { class: res.texts.length > 9 ? 'dense' : '' }, res.texts.map(t => h('div.note', t.text, t.name && h('small', t.avatar + ' ' + t.name)))) : h('p.sub', 'Atsakymai dar tikrinami…');
  return h('div', h('p.answer', res.correct_text), res.closest?.length && h('div.closest', h('p.sub', 'Arčiausiai:'), res.closest.map(c => h('span.guest', h('span', c.avatar), `${c.name}: ${c.text}`))), res.words && h('div.words', res.words.slice(0, 14).map(w => h('span', { class: w.ok ? 'ok' : '' }, w.text + (w.count > 1 ? ` ×${w.count}` : '')))));
}
function revealView() {
  const r = S.round, x = S.result;
  return h('section.play.reveal', head(r), x.voided && h('p.gold', '🚫 Klausimas anuliuotas – taškai neskaičiuojami'), r.quote && h('blockquote', r.quote),
    h('div.rbody', r.image && pic(r.image, {}, Pre.url(r.image), fit), h('div.rmain', resultBody(x, r.type))),
    h('div.rfoot', x.scored && !x.voided && h('p', `Teisingai: ${x.ok} iš ${x.n}`), x.fastest && h('p', `⚡ Greičiausiai: ${x.fastest.avatar} ${x.fastest.name} (${secs(x.fastest.elapsed_ms)})`), x.fact && h('p.fact', x.fact)));
}
const teamRow = () => S.team_board?.length ? h('div.teamrow', S.team_board.map((t, i) => h('div', { class: i ? '' : 'first' }, h('span', t.name), h('b', num(t.score))))) : null;
function boardView() {
  if (!S.board) return wait('🤫', 'Vietos paslėptos', 'Nugalėtojus sužinosime finale');
  return h('section.board', h('h1', 'Lyderiai'), teamRow(), h('ol', S.board.map((p, i) => h('li', { style: `animation-delay:${(S.board.length - i) * 0.12}s` }, h('b.pos', p.rank), h('span.av', p.avatar), h('span.nm', p.name, p.streak >= 3 && h('em', ` 🔥${p.streak}`)), p.up > 0 && h('span.up', '▲' + p.up), p.up < 0 && h('span.down', '▼' + -p.up), h('b.sc', num(p.score))))));
}
function podiumView() {
  const n = S.podium_step, col = i => { const p = S.board[i]; return h('div', { class: `step s${i + 1}` + (p && n >= 3 - i ? ' up' : '') + (n === 3 - i ? ' now' : '') }, p && n >= 3 - i ? [h('div.av', p.avatar), h('div.nm', p.name), h('div.sc', pts(p.score))] : h('div.av', '❔'), h('div.block', ['🥇', '🥈', '🥉'][i])); };
  return h('section.center', h('h1.title', n === 3 ? 'Sveikiname!' : 'Ir nugalėtojai yra…'), h('div.podium', col(1), col(0), col(2)), n === 3 && teamRow());
}
function awardsView() { return h('section.center', h('h1', 'Ypatingi apdovanojimai'), S.awards.length ? h('div.awards', S.awards.map((a, i) => h('div', { style: `animation-delay:${i * 0.8}s` }, h('div.big', a.icon), h('h2', a.title), h('p.nm', a.avatar, ' ', a.name), h('p.sub', a.desc)))) : h('p.sub', 'Šįkart apdovanojimų nėra')); }
function summaryView() {
  const x = S.summary[slide % S.summary.length];
  return h('section.play.reveal', h('div.qhead', h('div', h('p.chip', `Vakaro nuomonės · ${slide % S.summary.length + 1} / ${S.summary.length}`)), h('h1.question', x.text)), h('div.rbody', h('div.rmain', resultBody(x.res, x.type))));
}
function finishView() { return h('section.board', h('h1.title', 'Gražių Kalėdų! 🎄'), teamRow(), h('ol.two', S.board.map(p => h('li', h('b.pos', p.rank), h('span.av', p.avatar), h('span.nm', p.name), h('b.sc', num(p.score)))))); }

function overlay() {
  const o = document.getElementById('overlay'), x = S.overlay;
  o.hidden = !x; if (!x) return;
  o.className = x.type;
  o.replaceChildren(...(x.type === 'break' ? [h('div.big', '☕'), h('h1', x.text), h('p.sub', 'Kodas prisijungti: ', h('b', S.code))] : [h('p', '📣 ', x.text)]));
}
function liveUi() {
  if (!S) return;
  const c = document.getElementById('cnt'); if (c) c.textContent = S.phase === 'question' ? `${L.answered.length}/${Math.max(L.active, L.answered.length)}` : '';
  document.querySelectorAll('#who span').forEach(e => e.classList.toggle('in', L.answered.includes(+e.dataset.id)));
  const w = document.getElementById('wagered'); if (w) w.textContent = `Rizikuoja: ${L.wagered ?? S.wagered ?? 0}`;
}
function tickUi() {
  if (!S || !started) return;
  if (stageNow() !== stage) return update();
  if (stage === 'summary' && Date.now() - slideAt > 9000) { slide++; slideAt = Date.now(); draw(summaryView()); }
  const n = S.paused_at || Clock.now(), r = S.round;
  let left = 0, dur = 1;
  if (S.phase === 'wager') { left = S.phase_ends - n; dur = 15000; }
  else if (S.phase === 'question') {
    if (stage === 'countdown') {
      const s = Math.max(1, Math.ceil((r.starts_at - n) / 1000)), c = document.getElementById('count');
      if (c && s !== lastSec) { c.textContent = s; c.animate?.([{ transform: 'scale(1.6)', opacity: 0 }, { transform: 'scale(1)', opacity: 1 }], 300); if (s <= 3) Sound.beep(); }
      lastSec = s; return;
    }
    left = r.ends_at - n; dur = r.duration;
  } else return;
  left = Math.max(0, left);
  const s = Math.ceil(left / 1000), wax = document.getElementById('wax'), l = document.getElementById('left');
  if (wax) { wax.style.height = `${8 + 92 * Math.min(1, left / dur)}%`; wax.parentNode.classList.toggle('low', s <= 5); wax.parentNode.classList.toggle('dead', left <= 0); }
  if (l) l.textContent = s;
  const b = document.getElementById('blurimg'); if (b) b.style.filter = `blur(${Math.max(0, 3 * (left / dur - 0.15) / 0.85)}rem)`;
  if (s !== lastSec && s > 0 && stage !== 'paused' && !(r && r.audio)) Sound.tick(s <= 5);
  lastSec = s;
}
setInterval(tickUi, 100);

/* ---------- Efektai ---------- */
function effect(k) {
  ({ confetti: () => { confetti(5000); Sound.fanfare(); }, snowstorm: () => { Snow.storm(); Sound.noise(0, 4, 0.4, 500, 'lowpass'); }, bells: () => Sound.bells(), drumroll: () => Sound.drumroll(), applause: () => Sound.applause(), buzzer: () => Sound.buzzer(),
    song: () => { if (S.round?.audio && !S.paused_at && /^(active|over|reveal)$/.test(stage)) { Sound.stop(); songPlay(S.round.audio, true); } },
    santa: () => { Sound.santa(); const e = h('div.sleigh', '🦌🦌🦌🛷🎅'); document.body.append(e); setTimeout(() => e.remove(), 7000); } })[k]?.();
}
let confUntil = 0;
function confetti(ms) {
  const c = document.getElementById('fx'), x = c.getContext('2d'), running = confUntil > performance.now();
  confUntil = performance.now() + ms; if (running) return;
  c.width = innerWidth; c.height = innerHeight;
  let bits = [];
  const col = ['#e0434f', '#ffd35c', '#2fa56d', '#fff', '#5bb8e8'];
  const draw = t => {
    if (t < confUntil && bits.length < 260) for (let i = 0; i < 5; i++) bits.push({ x: Math.random() * c.width, y: -20, vx: Math.random() * 4 - 2, vy: 3 + Math.random() * 5, r: Math.random() * 7, w: 6 + Math.random() * 10, c: col[Math.floor(Math.random() * 5)] });
    x.clearRect(0, 0, c.width, c.height);
    bits = bits.filter(b => { b.x += b.vx; b.y += b.vy; b.r += 0.12; x.save(); x.translate(b.x, b.y); x.rotate(b.r); x.fillStyle = b.c; x.fillRect(-b.w / 2, -b.w / 4, b.w, b.w / 2 * Math.abs(Math.cos(b.r * 2)) + 1); x.restore(); return b.y < c.height + 30; });
    if (bits.length || t < confUntil) requestAnimationFrame(draw); else x.clearRect(0, 0, c.width, c.height);
  };
  requestAnimationFrame(draw);
}
boot();
