'use strict';
/* Žaidėjo telefonas */
let ME = null;         // paskyros duomenys
let live = null, S = null, beat = null;
let draft = {};        // dar neišsiųstas atsakymas
let sending = null, sig = '', stage = '', wantCode = '';

const btn = (text, fn, cls = '') => h('button.btn', { type: 'button', class: cls, onclick: act(fn) }, text);
const logo = sub => h('div.logo', h('span.logo-tree', '🎄'), h('h1.halo-t', ME?.title || window.KAL.title), sub && h('p.halo-t', sub));
const pinInput = (name = 'pin', extra = {}) => h('input.pin', { name, inputmode: 'numeric', pattern: '[0-9]{4}', maxlength: 4, minlength: 4, autocomplete: 'off', placeholder: '••••', required: true, ...extra });

/* ================= Pradžia ir paskyra ================= */
async function boot() {
  Snow.start();
  Clock.sync();
  const p = new URLSearchParams(location.search);
  if (p.get('k')) { try { sessionStorage.setItem('kal_code', p.get('k')); } catch { /* privatus režimas */ } wantCode = p.get('k'); history.replaceState(null, '', location.pathname); }
  else try { wantCode = sessionStorage.getItem('kal_code') || ''; } catch { /* nieko */ }
  for (;;) {
    try { ME = await api('me'); break; }
    catch (e) { show(logo(), h('p.card', e.message)); if (e.status) return; await sleep(2000); }
  }
  ME.me ? afterLogin() : authView(ME.register ? 'register' : 'login');
}
async function afterLogin() {
  if (wantCode) {
    const c = wantCode; wantCode = '';
    try { sessionStorage.removeItem('kal_code'); } catch { /* nieko */ }
    try { return await join(c); } catch (e) { toast(e.message, true); }
  } else if (ME.game) return enter(ME.game);
  home();
}
function authView(mode) {
  let avatar = ME.avatars[Math.floor(Math.random() * ME.avatars.length)];
  const reg = mode === 'register';
  const tabs = ME.register && h('div.tabs', h('button', { type: 'button', class: reg ? 'on' : '', onclick: () => authView('register') }, 'Aš naujas'), h('button', { type: 'button', class: reg ? '' : 'on', onclick: () => authView('login') }, 'Jau turiu paskyrą'));
  const form = h('form.card', { onsubmit: act(async e => {
    const f = new FormData(e.target);
    ME = await api(mode, { name: f.get('name'), pin: f.get('pin'), avatar });
    await afterLogin();
  }) },
    h('label', 'Vardas', h('input', { name: 'name', required: true, minlength: 2, maxlength: 20, autocomplete: 'username', placeholder: 'Kaip tave pažins kiti?' })),
    h('label', 'PIN kodas', pinInput(), h('small', reg ? 'Sugalvok 4 skaitmenis, kad niekas neprisijungtų tavo vardu.' : 'Pamiršai? Paklausk vedėjo.')),
    reg && h('div.label', 'Tavo veikėjas', avatarPicker(avatar, a => { avatar = a; })),
    h('button.btn.primary', reg ? 'Sukurti paskyrą' : 'Prisijungti'));
  show(logo(wantCode ? 'Prisijunk ir iškart pateksi į žaidimą' : 'Šventinis kvizas'), tabs, form);
}
function avatarPicker(cur, onpick) {
  const box = h('div.avatars');
  for (const a of ME.avatars) box.append(h('button', { type: 'button', class: a === cur ? 'on' : '', 'aria-label': 'Veikėjas ' + a, onclick: e => { box.querySelector('.on')?.classList.remove('on'); e.currentTarget.classList.add('on'); onpick(a); } }, a));
  return box;
}
function home() {
  document.body.classList.remove('game');
  leave();
  const m = ME.me;
  const code = h('input.code', { name: 'code', maxlength: 4, required: true, autocomplete: 'off', autocapitalize: 'characters', placeholder: 'KODAS', 'aria-label': 'Žaidimo kodas' });
  show(logo(),
    m.weak_pin && h('p.card.warn', '⚠️ Tavo admin PIN vis dar 1111. Pasikeisk jį profilyje.'),
    ME.game && h('div.card', h('h2', 'Žaidimas vyksta'), btn('Grįžti į žaidimą', () => enter(ME.game), 'primary')),
    h('form.card', { onsubmit: act(() => join(code.value)) }, h('h2', `Labas, ${m.name}! ${m.avatar}`), h('label', 'Įrašyk kodą iš ekrano', code), h('button.btn.primary', 'Žaisti')),
    ME.santa && h('div.card', h('h2', '🎁 Slaptas Kalėdų Senelis'), santaCard()),
    h('div.card.menu',
      ME.suggest && btn('💡 Pasiūlyti klausimą', suggestView), btn('🏆 Archyvas', archiveView), btn('🙂 Profilis', profileView),
      m.admin && h('a.btn', { href: BASE + 'admin/' }, '⚙️ Admin pultas'),
      btn('Atsijungti', async () => { await api('logout'); location.reload(); }, 'ghost')));
}
function santaCard() {
  const box = h('div');
  box.append(btn('Parodyti, kam dovanoju', () => box.replaceChildren(h('p.santa', ME.santa.avatar, ' ', h('b', ME.santa.name)), h('p.muted', ME.santa.wish ? 'Norai: ' + ME.santa.wish : 'Norų dar neįrašė.'), h('p.muted', 'Tik niekam nesakyk! 🤫'))));
  return box;
}
function profileView() {
  let avatar = ME.me.avatar;
  show(h('form.card', { onsubmit: act(async e => {
    const f = new FormData(e.target);
    ME = await api('profile', { avatar, wish: f.get('wish'), pin: f.get('pin') });
    toast('Išsaugota'); home();
  }) }, h('h2', 'Profilis'), h('div.label', 'Veikėjas', avatarPicker(avatar, a => { avatar = a; })),
    h('label', 'Ko norėčiau iš Slapto Kalėdų Senelio', h('textarea', { name: 'wish', maxlength: 300, rows: 2 }, ME.me.wish)),
    h('label', 'Naujas PIN (palik tuščią, jei nekeiti)', pinInput('pin', { required: false })),
    h('button.btn.primary', 'Išsaugoti'), btn('Atgal', home, 'ghost')));
}
function suggestView() {
  let type = 'single';
  const fields = h('div');
  const draw = () => fields.replaceChildren(...(type === 'single'
    ? [h('label', 'Teisingas atsakymas', h('input', { name: 'o0', required: true, maxlength: 120 })), ...[1, 2, 3].map(i => h('label', `Neteisingas ${i}`, h('input', { name: 'o' + i, required: i === 1, maxlength: 120 })))]
    : [h('label', 'Teiginys yra', h('select', { name: 'truth' }, h('option', { value: '1' }, 'Tiesa'), h('option', { value: '' }, 'Melas')))]));
  draw();
  show(h('form.card', { onsubmit: act(async e => {
    const f = new FormData(e.target);
    await api('suggest', { type, text: f.get('text'), truth: !!f.get('truth'), options: [0, 1, 2, 3].map(i => f.get('o' + i) || '') });
    toast('Ačiū! Vedėjas peržiūrės tavo klausimą.'); suggestView();
  }) }, h('h2', 'Pasiūlyk klausimą'), h('p.muted', 'Pvz., apie save ar bendrus nutikimus.'),
    h('label', 'Tipas', h('select', { onchange: e => { type = e.target.value; draw(); } }, h('option', { value: 'single' }, 'Keli variantai'), h('option', { value: 'tf' }, 'Tiesa ar melas'))),
    h('label', 'Klausimas', h('textarea', { name: 'text', required: true, maxlength: 500, rows: 3 })), fields,
    h('button.btn.primary', 'Siųsti'), btn('Atgal', home, 'ghost')));
}
async function archiveView() {
  const { games } = await api('archive');
  show(h('h2', 'Archyvas'), games.length ? games.map(g => h('div.card', h('h3', g.title), h('p.muted', g.date), h('ol.top3', g.top.map(p => h('li', `${p.avatar} ${p.name} – ${pts(p.score)}`))), g.card && btn('Mano kortelė', () => show(cardView(g.card), btn('Atgal', archiveView, 'ghost'))))) : h('p.card', 'Baigtų žaidimų dar nėra.'), btn('Atgal', home, 'ghost'));
}

/* ================= Žaidimas ================= */
async function join(code) { const r = await api('join', { code: String(code).trim().toUpperCase() }); ME.game = r.code; enter(r.code); }
function leave() { live?.stop(); live = null; clearInterval(beat); S = null; sig = ''; }
function enter(code) {
  leave(); wakeLock();
  show(h('p.loading', '🎄'));
  live = new Live(code, () => api('state', { code }), 500);
  live.onstate = s => { S = s; Clock.at || Clock.sync(); update(); giftNote(s.gift); };
  live.onerror = e => {
    if (e.status === 401) location.reload();
    else if (e.status === 403 || e.status === 404) { leave(); ME.game = null; toast(e.message, true); home(); }
    else setTimeout(() => live?.refresh(), 1000);
  };
  beat = setInterval(() => { if (!document.hidden) api('beat', { code, ms: live?.lag }).catch(e => { if (e.status === 401) live?.refresh(); }); }, 8000);
}
/** „Kas greitesnis“: pirmas įvykdęs paspaudžia, vedėjas patvirtina. */
function raceBtn() {
  if (S.done) return h('p.ok-line', S.done === 1 ? '✋ Pirma vieta! Parodyk vedėjui.' : `✋ Tavo vieta: ${S.done}. Parodyk vedėjui.`);
  return h('div', { style: 'margin-top:10px' }, btn('✋ Padariau!', async () => { const r = await api('done', { code: S.code }); S.done = r.place; navigator.vibrate?.(40); update(true); }, 'primary'));
}
/** Bonusas arba laimės rato pasirinkimas: parodoma vieną kartą, kai ratas ekrane sustoja. */
let giftSeen = '';
function giftNote(g) {
  if (!g || g.id === giftSeen) return; giftSeen = g.id;
  setTimeout(() => { toast(g.pts ? `🎁 ${g.title}: +${pts(g.pts)}` : '🎡 Ratas išrinko tave!'); navigator.vibrate?.([60, 60, 120]); }, Math.max(0, g.at - Clock.now()));
}
/** Kad telefono ekranas neužgestų žaidžiant. */
let lock = null;
async function wakeLock() { try { if (!lock || lock.released) lock = await navigator.wakeLock?.request('screen'); } catch { /* neleidžiama – nieko tokio */ } }
document.addEventListener('visibilitychange', () => { if (!document.hidden && live) wakeLock(); });
document.addEventListener('click', () => { if (live) wakeLock(); });

function stageNow() {
  if (S.phase !== 'question') return S.phase;
  if (S.paused_at) return 'paused';
  const n = Clock.now();
  return n < S.round.starts_at ? 'countdown' : n < S.round.ends_at ? 'active' : 'over';
}
/** Perpiešia tik tai, kas iš tikrųjų pasikeitė, kad nedingtų rašomas tekstas. */
function update(force) {
  if (!S) return;
  const st = stageNow();
  if (S.round && draft.id !== S.round.id) draft = { id: S.round.id, v: S.round.type === 'multi' || S.round.type === 'order' || S.round.type === 'pairs' ? [] : null };
  if (st === 'over' && stage === 'active') autoSubmit();
  // Kol žaidėjas renkasi, laikų ar kitų žmonių pokyčiai ekrano neliečia.
  const { starts_at, ends_at, duration, ...round } = S.round || {};
  const s2 = JSON.stringify([st, S.phase, S.overlay, round, S.result, st === 'active' ? null : S.me, S.set, S.jokers, S.card, S.podium_step, S.pos, S.total, S.teams, S.done]);
  if (!force && s2 === sig) return;
  sig = s2; stage = st; document.body.classList.add('game');
  const views = { lobby: lobbyView, wager: wagerView, paused: () => wait('⏸️', 'Žaidimas pristabdytas', 'Tuoj tęsime.'), countdown: countView, active: questionView, over: overView, reveal: revealView, board: boardView, podium: podiumView, awards: cardPhase, summary: cardPhase, finished: cardPhase };
  show(S.overlay && h('div.card.notice', S.overlay.type === 'break' ? (S.overlay.icon || '☕') + ' ' : '📣 ', S.overlay.who && h('b', S.overlay.who, ': '), S.overlay.text, S.overlay.ends && !['timer', 'task'].includes(S.overlay.kind) && h('p.muted', 'Tęsime apie ', new Date(S.overlay.ends - Clock.offset).toLocaleTimeString('lt-LT', { hour: '2-digit', minute: '2-digit' })), S.overlay.mode === 'race' && raceBtn()), header(), views[st](), reactBar(st));
  tickUi();
}
function header() {
  const m = S.me;
  return h('header.bar', h('span.who', m.avatar, ' ', h('b', m.name), S.teams && m.team != null && h('small', S.teams[m.team])),
    m.streak >= 3 && h('span.streak', '🔥 ' + m.streak), m.score != null && S.phase !== 'lobby' && h('span.score', num(m.score)), m.rank && h('span.rank', m.rank + ' vieta'));
}
const wait = (icon, title, text) => h('section.center', h('div.big', icon), h('h2', title), text && h('p.muted', text));

function lobbyView() {
  return h('section.center', h('div.big.bob', S.me.avatar), h('h2', 'Tu žaidime!'), h('p.muted', 'Savo vardą turėtum matyti ekrane. Lauk pradžios.'),
    S.test && h('p.tag', 'Bandomasis žaidimas'),
    S.set.team_pick && h('div.card', h('h3', 'Pasirink komandą'), h('div.teams', S.teams.map((t, i) => btn(t, async () => { await api('team', { code: S.code, team: i }); live.refresh(); }, S.me.team === i ? 'primary' : '')))));
}
function wagerView() {
  const opts = [[0, 'Nerizikuoju'], [25, '25 %'], [50, '50 %'], [100, 'Viską!']];
  return h('section', h('h2', '🎲 Statymas'), h('p.muted', `Kitas klausimas – su rizika. Teisingai atsakęs statymą laimėsi, suklydęs – prarasi.`), h('div.timer', h('i')),
    h('div.stack', opts.map(([p, t]) => btn(p ? `${t} – ${num((S.me.score || 0) * p / 100)} t.` : t, async () => { await api('wager', { code: S.code, pct: p }); S.me.wager = p; update(true); }, S.me.wager === p ? 'primary' : ''))));
}
function countView() {
  const r = S.round;
  return h('section.center', h('p.tag', `Klausimas ${S.pos + 1} iš ${S.total}`), h('div.count', { id: 'count' }, ''), h('h2', typeName(r)), r.mult > 1 && h('p.gold', `✨ Taškai ×${r.mult}`), !r.scored && h('p.muted', 'Nuomonės klausimas – be taškų'), r.image && h('link', { rel: 'preload', as: 'image', href: media(r.image) }));
}
function overView() {
  const sent = S.round.answer != null;
  return wait(sent ? '✅' : '⏳', sent ? 'Atsakymas priimtas' : 'Laikas baigėsi', 'Tuoj sužinosi rezultatą…');
}
function questionView() {
  const r = S.round, done = r.answer != null, canChange = S.set.change;
  if (done && !canChange) return h('section.center', timerBar(), h('div.big', '✅'), h('h2', 'Išsiųsta'), h('p.muted', 'Laukiame kitų. Nerodyk ekrano kaimynui 😉'));
  return h('section.q', timerBar(),
    r.text ? h('h2.qtext', r.emoji && h('div.emoji', r.emoji), r.text) : h('p.look', h('b', typeName(r)), r.type === 'mostlikely' ? '' : ' · klausimas ekrane ↗'),
    r.quote && h('blockquote', r.quote), r.hint && h('p.hint', '💡 ' + r.hint),
    r.image && pic(r.image, { class: r.blur ? 'blur' : '', id: r.blur ? 'blurimg' : null }),
    r.mult > 1 && h('p.gold', `✨ Taškai ×${r.mult}`), done && h('p.ok-line', '✅ Išsiųsta. Dar gali pakeisti.'),
    inputFor(r), !done && jokerBar(r));
}
const timerBar = () => S.set.timer ? h('div.timer', h('i'), h('b', { id: 'left' })) : null;

function inputFor(r) {
  const cur = r.answer ?? draft.v;
  switch (r.type) {
    case 'single': case 'tf': case 'poll': case 'majority': case 'mostlikely': case 'whowrote':
      return h('div.opts', { class: (r.options.length > 6 ? 'many' : '') + (r.symbols ? ' sym' : '') }, r.options.map((o, i) => {
        const off = (r.removed || []).includes(o.id);
        return h('button', { type: 'button', class: `opt c${i % 8}` + (cur === o.id ? ' on' : '') + (off ? ' off' : ''), disabled: off, 'aria-label': o.text || 'Variantas ' + SYMBOLS[i], onclick: () => { draft.v = o.id; submit(o.id); } }, h('span.s', o.avatar || SYMBOLS[i % 8]), o.text && h('span', o.text));
      }));
    case 'multi': {
      const sel = draft.v?.length ? draft.v : (r.answer || []);
      draft.v = [...sel];
      return h('div', h('p.muted', 'Pažymėk visus teisingus'), h('div.opts', { class: r.symbols ? 'sym' : '' }, r.options.map((o, i) => h('button', { type: 'button', 'aria-pressed': sel.includes(o.id) ? 'true' : 'false', class: `opt c${i % 8}` + (sel.includes(o.id) ? ' on' : ''), onclick: () => { draft.v = sel.includes(o.id) ? sel.filter(x => x !== o.id) : [...sel, o.id]; update(true); } }, h('span.s', sel.includes(o.id) ? '✔' : SYMBOLS[i % 8]), o.text && h('span', o.text)))), sendBtn(() => draft.v, !sel.length));
    }
    case 'order': {
      const sel = draft.v;
      return h('div', h('p.muted', 'Spausk iš eilės: pirmą, antrą, trečią…'), h('div.list', r.options.map(o => { const n = sel.indexOf(o.id); return h('button', { type: 'button', class: 'line' + (n >= 0 ? ' on' : ''), onclick: () => { n >= 0 ? sel.splice(n, 1) : sel.push(o.id); update(true); } }, h('b.n', n >= 0 ? n + 1 : '·'), o.text); })), sendBtn(() => sel, sel.length !== r.options.length));
    }
    case 'pairs': {
      const sel = draft.v, pick = draft.left;
      const nr = (side, id) => sel.findIndex(p => p[side] === id);
      const tap = (side, id) => () => {
        const n = nr(side, id);
        if (n >= 0) { sel.splice(n, 1); draft.left = null; }
        else if (side === 0) draft.left = pick === id ? null : id;
        else if (pick != null) { sel.push([pick, id]); draft.left = null; }
        else toast('Pirma pasirink kairėje');
        update(true);
      };
      const col = (list, side) => h('div', list.map(o => { const n = nr(side, o.id); return h('button', { type: 'button', class: 'line' + (n >= 0 ? ` on p${n}` : '') + (side === 0 && pick === o.id ? ' pick' : ''), onclick: tap(side, o.id) }, n >= 0 && h('b.n', n + 1), o.text); }));
      return h('div', h('p.muted', 'Spausk kairėje, tada jo porą dešinėje'), h('div.pairs', col(r.left, 0), col(r.right, 1)), sendBtn(() => sel, sel.length !== r.left.length));
    }
    case 'number': {
      const n = r.number, slider = n.min != null && n.max != null;
      const inp = h('input.bignum', { inputmode: n.min != null && n.min >= 0 ? 'decimal' : 'text', autocomplete: 'off', value: draft.v ?? r.answer ?? '', placeholder: '?', 'aria-label': 'Skaičius' });
      const parse = () => { const x = parseFloat(String(inp.value).replace(/\s/g, '').replace(',', '.')); return Number.isFinite(x) ? x : null; };
      const range = slider && h('input', { type: 'range', min: n.min, max: n.max, step: n.step || 1, value: draft.v ?? r.answer ?? (n.min + n.max) / 2, 'aria-label': 'Slankiklis', oninput: e => { inp.value = e.target.value; draft.v = parse(); } });
      inp.addEventListener('input', () => { draft.v = parse(); if (range && draft.v != null) range.value = draft.v; });
      return h('form.stack', { onsubmit: e => { e.preventDefault(); draft.v = parse(); draft.v == null ? toast('Įrašyk skaičių', true) : submit(draft.v); } }, h('div.numrow', inp, n.unit && h('span', n.unit)), slider && h('div.range', h('span', num(n.min)), range, h('span', num(n.max))), h('button.btn.primary', 'Pateikti'));
    }
    case 'scale':
      return h('div', h('div.scale', [1, 2, 3, 4, 5].map(i => h('button', { type: 'button', class: cur === i ? 'on' : '', onclick: () => submit(i) }, ['🥶', '🙁', '😐', '🙂', '🤩'][i - 1], h('b', i)))), h('div.ends', h('span', r.scale.min), h('span', r.scale.max)));
    default: {
      const long = r.type === 'open';
      const inp = h(long ? 'textarea' : 'input', { maxlength: { text: 80, cloud: 30, open: 200 }[r.type], rows: 3, autocomplete: 'off', placeholder: { text: 'Tavo atsakymas', cloud: 'Vienas žodis', open: 'Rašyk čia…' }[r.type], 'aria-label': 'Atsakymas' });
      inp.value = draft.v ?? r.answer ?? '';
      inp.addEventListener('input', () => { draft.v = inp.value; });
      return h('form.stack', { onsubmit: e => { e.preventDefault(); inp.value.trim() ? submit(inp.value) : toast('Įrašyk atsakymą', true); } }, inp, h('button.btn.primary', 'Pateikti'));
    }
  }
}
const sendBtn = (get, disabled) => h('button.btn.primary', { type: 'button', disabled, onclick: () => submit(get()) }, 'Pateikti');
function jokerBar(r) {
  if (!S.set.jokers || !r.scored) return null;
  const use = kind => async () => { const x = await api('joker', { code: S.code, kind }); S.jokers[kind] = false; if (kind === 'fifty') r.removed = x.removed; else r.x2 = true; update(true); };
  return h('div.jokers', r.can_fifty && S.jokers.fifty && btn('🎁 50/50', use('fifty')), S.jokers.x2 && btn('🎁 Dvigubi taškai', use('x2')), r.x2 && h('span.gold', '✨ Dvigubi taškai įjungti'));
}

/** Siunčia, kol serveris patvirtina. Greitis skaičiuojamas nuo paspaudimo, ne nuo gavimo. */
async function submit(value, at = Math.round(Clock.now())) {
  const r = S.round, code = S.code, key = r.id + ':' + JSON.stringify(value);
  if (sending?.key === key) return;
  const job = sending = { key };
  if (stage === 'active') update(true); // iškart parodo pasirinkimą
  document.querySelector('.q')?.classList.add('busy');
  for (let i = 0; sending === job; i++) {
    try {
      const x = await api('answer', { code, round: r.id, value, at }, 3000);
      if (S?.round?.id === r.id) S.round.answer = x.value;
      if (navigator.vibrate) navigator.vibrate(30);
      break;
    } catch (e) {
      if (e.status && e.status !== 500) { if (S?.phase === 'question') toast(e.message, true); break; }
      if (Clock.now() > r.ends_at + 1500) { toast('Atsakymo išsiųsti nepavyko – nėra ryšio.', true); break; }
      await sleep(250 + i * 150);
    }
  }
  if (sending === job) sending = null;
  document.querySelector('.q')?.classList.remove('busy');
  update(true);
}
/** Laikui pasibaigus išsiunčia tai, kas jau pažymėta ar parašyta. */
function autoSubmit() {
  const r = S.round, v = draft.v;
  if (r.answer != null || sending || v == null || v === '' || (Array.isArray(v) && !v.length)) return;
  if (r.type === 'order' && v.length !== r.options.length) return;
  if (typeof v === 'string' && !v.trim()) return;
  submit(v, r.ends_at);
}

function revealView() {
  const x = S.result, r = S.round;
  if (x.voided) return wait('🚫', 'Klausimas anuliuotas', 'Taškai už jį neskaičiuojami.');
  if (!x.scored) return h('section.center', h('div.big', '💬'), h('h2', x.answered ? 'Ačiū už nuomonę!' : 'Šįkart neatsakei'), x.mine && h('p', 'Tavo atsakymas: ', h('b', x.mine)), x.stats?.avg != null && h('p.gold', `Vidurkis: ${String(x.stats.avg).replace('.', ',')} iš 5`),
    x.stats?.options && h('div.bars', x.stats.options.map(o => h('div.barrow', h('span', (o.avatar ? o.avatar + ' ' : '') + o.text), h('i', { style: `width:${x.stats.n ? 100 * o.count / x.stats.n : 0}%` }), h('b', o.count)))));
  const part = !x.ok && x.acc > 0;
  const names = { streak: '🔥 Serija', x2: '🎁 Dvigubi', catchup: '🚀 Pasivijimas', wager: '🎲 Statymas' };
  return h('section.center', { class: x.ok ? 'good' : part ? 'part' : 'bad' }, h('div.big', x.ok ? '🎉' : part ? '👌' : x.answered ? '🙈' : '⏰'),
    h('h2', x.ok ? 'Teisingai!' : part ? `Iš dalies: ${Math.round(x.acc * 100)} %` : x.answered ? 'Neteisingai' : 'Nespėjai atsakyti'),
    x.points != null && h('p.points', signed(x.points)), Object.entries(x.extra).map(([k, v]) => h('p.extra', `${names[k] || k}: ${signed(v)}`)), x.lost_wager && h('p.extra', 'Statymas prarastas'),
    h('div.card.left', x.mine && h('p', h('small', 'Tavo atsakymas'), h('b', x.mine)), x.correct != null && x.correct !== '' && h('p.right', h('small', 'Teisingas atsakymas'), h('b', x.correct)),
      x.elapsed != null && h('p', h('small', 'Atsakei per'), h('b', secs(x.elapsed))), x.same != null && h('p', h('small', 'Atsakė teisingai'), h('b', x.same + ' % žaidėjų'))),
    S.me.rank && h('p', h('b', `${S.me.rank} vieta iš ${S.me.of}`), x.up > 0 ? h('span.up', ` ▲ ${x.up}`) : x.up < 0 ? h('span.down', ` ▼ ${-x.up}`) : ''), x.fact && h('p.muted', x.fact));
}
function boardView() { return S.me.rank ? h('section.center', h('div.big', S.me.rank <= 3 ? ['🥇', '🥈', '🥉'][S.me.rank - 1] : '🎄'), h('h2', `${S.me.rank} vieta iš ${S.me.of}`), h('p.points', pts(S.me.score))) : wait('🤫', 'Vietos paslėptos', 'Viskas paaiškės finale.'); }
function podiumView() {
  if (S.podium_step < 3) return wait('🥁', 'Žiūrėk į ekraną!', 'Skelbiami nugalėtojai…');
  const r = S.me.rank;
  return h('section.center', h('div.big', r && r <= 3 ? ['🥇', '🥈', '🥉'][r - 1] : '🎄'), h('h2', r ? (r <= 3 ? 'Sveikiname!' : 'Puikiai pažaista!') : 'Ačiū, kad žaidei!'), r && h('p', `${r} vieta iš ${S.me.of}`), h('p.points', pts(S.me.score)));
}
function cardPhase() { return h('section', S.card && cardView(S.card), S.phase === 'finished' && btn('Į pradžią', () => { ME.game = null; home(); }, 'primary')); }
function cardView(c) {
  return h('div.gift', h('p.gift-t', c.title), h('div.big', c.avatar), h('h2', c.name), h('p.points', pts(c.score)), h('p', `${c.rank} vieta iš ${c.of}`),
    h('div.stats', h('div', h('b', `${c.ok}/${c.total}`), h('small', 'teisingi')), h('div', h('b', c.fast != null ? secs(c.fast) : '–'), h('small', 'greičiausias')), h('div', h('b', '🔥 ' + c.streak), h('small', 'ilgiausia serija'))),
    c.awards.map(a => h('p.award', `${a.icon} ${a.title}`)), h('small.muted', c.date));
}
function reactBar(st) {
  if (!S.set.reactions || st === 'countdown' || st === 'wager' || st === 'paused' || (st === 'active' && S.round.answer == null)) return null;
  return h('div.reacts', ME.reactions.map(e => h('button', { type: 'button', 'aria-label': 'Reakcija ' + e, onclick: ev => { ev.currentTarget.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.5) translateY(-10px)' }, { transform: 'scale(1)' }], 300); api('react', { code: S.code, emoji: e }).catch(() => {}); } }, e)));
}

/* Laikmatis: kas 100 ms, pagal bendrą serverio laiką */
function tickUi() {
  if (!S) return;
  if (S.phase === 'question' && stageNow() !== stage) return update();
  const n = S.paused_at || Clock.now(), r = S.round;
  const bar = document.querySelector('.timer i');
  if (S.phase === 'question' && r) {
    const c = document.getElementById('count'); if (c) c.textContent = Math.max(1, Math.ceil((r.starts_at - n) / 1000));
    const left = Math.max(0, r.ends_at - n);
    if (bar) { bar.style.transform = `scaleX(${Math.min(1, left / r.duration)})`; bar.parentNode.classList.toggle('low', left < 5000); }
    const l = document.getElementById('left'); if (l) l.textContent = Math.ceil(left / 1000);
    const b = document.getElementById('blurimg'); if (b) b.style.filter = `blur(${Math.max(0, 24 * (left / r.duration - 0.15))}px)`;
  } else if (S.phase === 'wager' && bar) bar.style.transform = `scaleX(${Math.max(0, Math.min(1, (S.phase_ends - n) / 15000))})`;
}
setInterval(tickUi, 100);

/* Tema: šviesi visiems, tamsią žaidėjas gali pasirinkti savo telefone */
function themeBar() {
  const now = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
  const pick = t => () => {
    document.documentElement.dataset.theme = t; document.querySelector('[name=theme-color]').content = t === 'dark' ? '#0b1f2a' : '#a9d3ea';
    try { localStorage.kal_theme = t; } catch { /* privatus langas – tema galios iki perkrovimo */ }
    dispatchEvent(new Event('kal-theme')); themeBar();
  };
  document.getElementById('theme').replaceChildren(h('div', [['light', '☀️ Šviesi'], ['dark', '🌙 Tamsi']].map(([t, n]) => h('button', { type: 'button', 'aria-pressed': String(t === now), onclick: pick(t) }, n))));
}
themeBar();
boot();
