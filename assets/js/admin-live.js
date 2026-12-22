'use strict';
/* Gyvas žaidimo valdymas. Patogu laikyti telefone, kol kompiuteris rodo ekraną. */
const LiveCtl = {
  id: 0, S: null, el: null, run: 0, parts: {}, sigs: {},
  stop() { this.run++; this.S = null; },
  view(el) {
    this.el = el; this.sigs = {};
    if (!this.id || !A.games.some(g => g.id === this.id)) this.id = A.games.length === 1 ? A.games[0].id : 0;
    this.id ? this.open(this.id) : this.pick();
  },
  pick() {
    this.stop();
    const title = input(A.site.title, { maxlength: 120 });
    let quiz = quizId, test = false, shuffle = false, bots = 6;
    const botBox = h('div', { hidden: true }, field('Kiek robotų', input(6, { type: 'number', min: 0, max: 12, oninput: e => { bots = +e.target.value; } })));
    this.el.replaceChildren(...[A.games.length > 0 && h('div.card', h('h2', 'Vykstantys žaidimai'), A.games.map(g => h('div.row', b(`${g.title} · ${g.code}`, () => { this.id = g.id; this.view(this.el); }, 'primary'), g.is_test ? h('span.tag', 'bandomasis') : null, b('Ištrinti', async () => { if (await ask(`Ištrinti nebaigtą žaidimą ${g.code}?`, 'Ištrinti')) { await api('a_game_delete', { id: g.id }); await refreshInit(); this.pick(); } }, 'ghost')))),
      h('div.card', h('h2', 'Naujas žaidimas'), A.quizzes.length ? [field('Kvizas', select(quiz, A.quizzes.map(z => [z.id, `${z.title} (${z.n})`]), { onchange: e => { quiz = +e.target.value; } })), field('Pavadinimas', title), check('Sumaišyti klausimų tvarką', false, v => { shuffle = v; }, 'Nenaudok, jei kvize yra „Kas tai parašė?“'), check('Bandomasis žaidimas', false, v => { test = v; botBox.hidden = !v; }, 'Žaidžia robotai, rezultatai nepatenka į archyvą'), botBox,
        b('Sukurti žaidimą', async () => { const g = await api('a_game_create', { quiz_id: quiz, title: title.value, test, bots, shuffle }); await refreshInit(); this.id = g.id; this.view(this.el); }, 'primary big')] : h('p', 'Pirma sukurk kvizą skiltyje „Klausimai“.'), A.quizzes.length > 0 && b('🔍 Patikrinti pasiruošimą', () => checkup({ quiz_id: quiz })))].filter(Boolean));
  },
  async open() {
    const run = ++this.run; this.S = null; // kito žaidimo versija negali užgožti šio
    const p = this.parts = { main: h('div'), side: h('div.stackv'), players: h('details.card', { open: true }), queue: h('details.card'), settings: h('div.stackv') };
    this.el.replaceChildren(h('div.live', h('div.stackv', p.main, p.players), h('div.stackv', p.side, p.queue, h('h3', 'Nustatymai šiam žaidimui'), p.settings)));
    while (run === this.run) {
      try { await this.load(run); net(true); } catch (e) { if (e.status === 404) { this.id = 0; await refreshInit(); return this.pick(); } net(false); }
      await sleep(document.hidden ? 4000 : 1000);
    }
  },
  async load(run = this.run) {
    const s = await api('a_live', { id: this.id }, 6000);
    if (run !== this.run || (this.S && s.v < this.S.v)) return;
    this.S = s; this.draw();
  },
  async do(act, val, more = {}) { await api('a_do', { id: this.id, act, val, ...more }); await this.load(); },
  /** Perpiešia dalį tik jai pasikeitus – kad neuždarytų meniu ir netrintų rašomo teksto. */
  part(name, data, make) {
    const k = JSON.stringify(data); if (this.sigs[name] === k) return;
    const el = this.parts[name];
    if (el.contains(document.activeElement) && /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName) && document.activeElement.type !== 'checkbox') return;
    this.sigs[name] = k;
    const open = [...el.querySelectorAll('details[open]')].map(d => d.dataset.g);
    el.replaceChildren(...[make()].flat(9).filter(Boolean));
    for (const d of el.querySelectorAll('details')) if (open.includes(d.dataset.g)) d.open = true;
  },
  draw() {
    const S = this.S, q = S.phase === 'question';
    this.part('main', [S.phase, S.v, S.answers, S.active, S.answered.length, S.wagered, S.screen?.song], () => this.main());
    this.part('side', [S.overlay, S.next_mult, S.phase, S.paused_at, S.code, S.screen, S.gift, S.done, this.players0(), S.teams, S.round?.scored, S.round?.voided], () => this.side());
    this.part('players', [S.players, S.teams], () => this.players());
    this.part('queue', [S.queue, S.pos, q], () => this.queue());
    this.part('settings', S.settings, () => settingsForm(S.settings, (k, v) => this.do('settings', { [k]: v })));
    this.time();
  },
  time() {
    const S = this.S, t = document.getElementById('ltime'); if (!S || !t) return;
    const n = S.paused_at || Clock.now(), end = S.phase === 'question' ? (n < S.round.starts_at ? S.round.starts_at : S.round.ends_at) : S.phase_ends;
    t.textContent = end ? (S.phase === 'question' && n < S.round.starts_at ? 'Prasidės po ' : '') + Math.max(0, Math.ceil((end - n) / 1000)) + ' s' : '';
  },
  /** Ką šiuo metu daro kompiuteris prie televizoriaus. */
  screenLine() {
    const x = this.S.screen, nr = id => this.S.queue.findIndex(q => q.id === id) + 1;
    if (!x) return h('small.muted', '🖥 Ekranas dar neatidarytas.');
    if (!x.on) return h('small.bad', '🖥 Ekranas neatsako. Patikrink kompiuterį ir jo internetą.');
    if (x.bad.length) return h('small.bad', `🖥 Ekranui nepavyksta užkrauti failų. Klausimai: ${x.bad.map(nr).filter(Boolean).join(', ')}`);
    return h('small.muted', !x.total ? '🖥 Ekranas prijungtas.' : x.n < x.total ? `🖥 Ekranas kraunasi failus: ${x.n} iš ${x.total}` : `🖥 Ekranas paruoštas: ${x.n} iš ${x.total} failų ✔`);
  },
  main() {
    const S = this.S, r = S.round, d = (a, v, m) => () => this.do(a, v, m);
    const names = { lobby: 'Laukimo salė', wager: 'Statymai', question: 'Vyksta klausimas', reveal: 'Rodomas atsakymas', board: 'Lyderių lentelė', podium: `Podiumas ${S.podium_step}/3`, awards: 'Apdovanojimai', summary: 'Nuomonių suvestinė', finished: 'Žaidimas baigtas' };
    const last = S.pos >= S.total - 1;
    const next = { lobby: '▶ Pradėti žaidimą', wager: '▶ Rodyti klausimą', question: '⏹ Baigti klausimą dabar', reveal: last ? '🏆 Į finalą' : '▶ Toliau', board: '▶ Kitas klausimas', podium: S.podium_step < 3 ? `🥁 Atskleisti ${3 - S.podium_step} vietą` : '🎖 Apdovanojimai', awards: '▶ Toliau', summary: '🎄 Baigti žaidimą' }[S.phase];
    const nxt = S.queue[S.pos + 1];
    const fixable = r && ['single', 'tf', 'multi', 'number'].includes(r.type);
    return h('div.card.now', h('div.row', h('b.phase', names[S.phase]), S.pos >= 0 && S.pos < S.total && h('span.tag', `${S.pos + 1} / ${S.total}`), S.test && h('span.tag', 'bandomasis'), h('b', { id: 'ltime' }), h('span.muted', `Prisijungę: ${S.active}`)),
      r && h('div.cur', h('small', typeName(r), r.mult !== 1 && ` · ×${r.mult}`, r.voided && ' · ANULIUOTAS'), h('b', r.emoji && r.emoji + ' ', r.text), r.quote && h('i', `„${r.quote}“`), r.correct && h('p.good', '✔ ' + r.correct), r.hint && h('small', '💡 ' + r.hint)),
      S.phase === 'wager' && h('p', `Rizikuoja: ${S.wagered}`),
      next && b(next, d('next', null, { v: S.v }), 'primary big'),
      S.phase === 'finished' && b('Uždaryti ir kurti naują', async () => { this.id = 0; await refreshInit(); this.pick(); }, 'primary big'),
      S.phase !== 'finished' && nxt && S.phase !== 'question' && h('small.muted', `Kitas: ${nxt.emoji} ${nxt.text}`),
      h('div.row', S.paused_at ? b('▶ Tęsti', d('resume'), 'gold') : (S.phase === 'question' || S.phase === 'wager' || S.phase_ends) && b('⏸ Pauzė', d('pause')),
        S.phase === 'question' && [b('+10 s', d('time', 10)), b('−5 s', d('time', -5)), r.hint && b(r.hint_shown ? '💡 Slėpti užuominą' : '💡 Rodyti užuominą', d('hint'))],
        r?.audio && !S.paused_at && b('🎵 Paleisti dainą iš naujo', d('fx', 'song')), r?.audio && ['error', 'blocked'].includes(S.screen?.song) && h('small.bad', S.screen.song === 'error' ? 'Daina negroja' : 'Naršyklė neleidžia groti: spustelėk ekraną kompiuteryje'),
        S.phase !== 'question' && S.phase !== 'finished' && S.phase !== 'lobby' && b('🏅 Lentelė', d('board')),
        !['lobby', 'podium', 'awards', 'summary', 'finished'].includes(S.phase) && [b('⏭ Praleisti', async () => { if (S.phase !== 'question' || await ask('Šis klausimas bus anuliuotas ir iškart prasidės kitas.', 'Praleisti')) await this.do('skip'); }), S.pos >= 0 && b('🔁 Kartoti klausimą', async () => { if (await ask('Ankstesni šio klausimo atsakymai bus anuliuoti.', 'Kartoti')) await this.do('replay'); })],
        r?.closed && r.scored && b(r.voided ? 'Grąžinti taškus' : '🚫 Anuliuoti klausimą', d('void', r.id)), fixable && b('✏️ Taisyti teisingą', () => this.fix())),
      r && h('div.answers', h('div.row', h('b', `Atsakymai: ${S.answers.length}`), S.answers.some(a => a.hidden) && b('Rodyti visus', d('show_all_answers'), 'sm')), S.answers.map(a => h('div.ans', { class: a.hidden ? 'off' : '' }, h('span', a.avatar + ' ' + a.name), h('b', a.text), h('small', secs(a.ms), r.closed && r.scored && ` · ${signed(a.points)}`),
        ['open', 'cloud'].includes(r.type) && b(a.hidden ? 'Rodyti' : 'Slėpti', d('hide_answer', a.id), 'sm'), r.type === 'text' && r.closed && !a.ok && b('Užskaityti', d('accept_answer', a.id), 'sm')))));
  },
  fix() {
    const r = this.S.round; let val = [...r.correct_ids];
    const num1 = input(r.num, { inputmode: 'decimal', 'aria-label': 'Teisingas skaičius' });
    const d = modal('Taisyti teisingą atsakymą', h('p.muted', 'Taškai visiems bus perskaičiuoti.'), r.type === 'number' ? num1 : h('div.stackv', r.options.map(o => check(o.text, val.includes(o.id), v => { val = v ? [...val, o.id] : val.filter(x => x !== o.id); }))), b('Išsaugoti', async () => { await this.do('fix_correct', r.type === 'number' ? num1.value : val); d.close(); toast('Perskaičiuota'); }, 'primary'));
  },
  side() {
    const S = this.S;
    const url = new URL(BASE + 'ekranas/', location.href).href + `?k=${S.code}&s=${S.screen_key}`;
    return [h('div.card', h('div.row', h('span', 'Kodas'), h('b.code', S.code), h('a.b.primary', { href: url, target: '_blank', rel: 'noopener' }, '🖥 Atidaryti ekraną'), b('Kopijuoti nuorodą', async () => { await navigator.clipboard.writeText(url); toast('Nukopijuota'); }), b('🔍 Patikrinti', () => checkup({ game_id: this.id }))), this.screenLine(), h('small.muted', 'Ekraną atidaryk kompiuteryje, o šį pultą laikyk telefone – čia matosi teisingi atsakymai.')),
      this.showCard(),
      S.phase !== 'finished' && h('div.row', !['podium', 'awards', 'summary'].includes(S.phase) && b('🏆 Iškart į finalą', async () => { if (await ask('Likę klausimai nebus rodomi.', 'Į finalą')) await this.do('podium'); }), b('Baigti žaidimą', async () => { if (await ask('Žaidimas bus užbaigtas ir pateks į archyvą.', 'Baigti')) await this.do('finish'); }, 'ghost'), A.games.length > 1 && b('Kiti žaidimai', () => { this.id = 0; this.pick(); }, 'ghost'))];
  },
  /** Šou: efektai, garsai, užduotys, bonusai, pertraukos. Sąrašai ateina iš inc/show.php */
  showCard() {
    const S = this.S, C = A.show, d = (a, v) => () => this.do(a, v), brk = S.overlay?.type === 'break', inQ = S.phase === 'question' && !brk;
    const msg = input('', { placeholder: 'Žinutė visiems…', maxlength: 200, 'aria-label': 'Žinutė visiems' });
    const group = (g, title, ...kids) => h('details.shw', { 'data-g': g }, h('summary', title), h('div.stackv', kids));
    const fx = g => h('div.row', C.fx.filter(x => x[2] === g).map(([k, t]) => b(t, d('fx', k), '', { disabled: k === 'photo' && inQ })));
    const later = inQ && h('small.muted', 'Bus galima, kai baigsis klausimas.');
    const mult = [1, 2, 3, 5];
    const box = h('div.card', h('h3', 'Šou'),
      brk && h('div.brkbar', h('b', `${S.overlay.icon || '☕'} ${S.overlay.who ? S.overlay.who + ': ' : ''}${S.overlay.text}`), S.overlay.kind === 'task' && this.taskBar(), h('div.row', b('▶ Baigti ir tęsti', d('overlay_off'), 'gold'), b(S.overlay.ends ? '+1 min' : 'Įjungti 1 min', d('break_time')))),
      h('form.row.nowrap', { onsubmit: act(async () => { const t = msg.value; msg.value = ''; msg.blur(); await this.do('message', t); }) }, msg, h('button.b', 'Siųsti')),
      h('div.row', ['Telefonus į rankas!', 'Nesufleruojam! 🤫', 'Paskubėkit! ⏰', 'Tuoj pradedam!'].map(t => b(t, d('message', t), 'sm')), S.overlay?.type === 'message' && b('Paslėpti žinutę', d('overlay_off'), 'gold sm')),
      group('fx', '🎇 Efektai', fx('fx')), group('snd', '🔊 Garsai', fx('snd')),
      group('fun', '🎡 Ratas ir užduotys', later, h('div.row', b('🎡 Kam teks?', d('wheel'), '', { disabled: inQ }), C.tasks.map(([k, i, t]) => b(`${i} ${t}`, () => this.task(k), '', { disabled: inQ })), b('📋 Rinktis užduotį', () => this.taskPick(), '', { disabled: inQ })),
        h('label.row', h('span', 'Prizas'), select(this.prize, [[0, 'Be prizo'], ...[50, 100, 200, 300, 500, 1000].map(n => [n, '+' + n])], { 'aria-label': 'Prizas už užduotį', onchange: e => { this.prize = +e.target.value; e.target.blur(); } })),
        h('div.row', h('span', '⏱ Laikmatis'), [[0.5, '30 s'], [1, '1 min'], [2, '2 min'], [5, '5 min']].map(([m, t]) => b(t, d('timer', { min: m }), 'sm', { disabled: inQ })))),
      group('gift', '🎁 Bonusai', this.gifts()),
      group('brk', '☕ Pertraukos', h('small.muted', 'Pertrauka sustabdo žaidimą, o baigus jis tęsiasi iš tos pačios vietos.'), h('div.row', C.breaks.map(([k, i, t, , m]) => b(`${i} ${t}${m ? ` · ${m} min` : ''}`, d('break', { kind: k }))), b('✏️ Sava', () => this.breakOwn()))),
      h('div.row', b(`✨ Kitas klausimas: taškai ×${S.next_mult}`, d('next_mult', mult[(mult.indexOf(S.next_mult) + 1) % 4]), S.next_mult > 1 ? 'gold' : ''), b('⚡ Greitas klausimas', () => pickType(q => { q.quiz_id = S.quiz_id; editQ(q, () => this.load(), { insert_game: this.id }); })), h('small.muted', 'Greitą klausimą sukuri dabar, ir jis bus kitas.')));
    return box;
  },
  giftPts: 200,
  gifts() {
    const S = this.S, can = ['reveal', 'board'].includes(S.phase), ans = S.phase === 'reveal' && S.round?.scored && !S.round.voided;
    const g = (who, t, ok = can, more = {}) => b(t, async () => { await this.do('gift', { who, pts: this.giftPts, ...more }); toast('Bonusas įteiktas'); }, '', { disabled: !ok });
    return [!can && h('small.muted', 'Dalinti galima, kai rodomas atsakymas arba lyderių lentelė.'),
      h('label.row', h('span', 'Kiek taškų'), select(this.giftPts, [50, 100, 200, 300, 500, 1000].map(n => [n, '+' + n]), { 'aria-label': 'Kiek taškų', onchange: e => { this.giftPts = +e.target.value; e.target.blur(); } })),
      h('div.row', g('lucky', '🎡 Laimės ratas'), g('all', '🎁 Visiems'), g('last', '🌟 Atsiliekantiems'), g('streak', '🔥 Serijoms 3+'), g('fastest', '⚡ Greičiausiam', ans), g('right', '✅ Atspėjusiems', ans), g('wrong', '🤗 Neatspėjusiems', ans), S.teams?.map((t, i) => g('team', `👥 ${t}`, can, { team: i }))),
      S.gift && b(`↩ Atšaukti: ${S.gift.title} (+${S.gift.pts})`, async () => { if (await ask('Paskutinio bonuso taškai bus atimti.', 'Atšaukti bonusą')) await this.do('gift_undo'); }, 'ghost')];
  },
  prize: 200,
  players0() { return this.S.overlay?.kind === 'task' ? this.S.players.filter(p => !p.kicked).map(p => p.id) : 0; },
  task(mode, more = {}) { return this.do('task', { mode, pts: mode === 'all' ? 0 : this.prize, ...more }); },
  /** Vykstanti užduotis: kas pirmas paspaudė ir kam skirti taškus. */
  taskBar() {
    const S = this.S, o = S.overlay, val = o.pts || this.prize || 200, win = p => async () => { await this.do('task_win', { ids: [p.id], pts: val }); toast(`${p.name}: +${val}`); };
    if (['podium', 'awards', 'summary', 'finished'].includes(S.phase)) return null;
    const near = S.done?.length ? S.done.slice(0, 5) : (o.ids || []).map(i => S.players.find(p => p.id === i)).filter(Boolean);
    return h('div.stackv', o.mode === 'race' && !S.done?.length && h('small.muted', 'Kai kas nors telefone paspaus „✋ Padariau!“, čia matysi eilę.'),
      near.length > 0 && h('div.row', near.map((p, i) => b(`🏆 ${S.done?.length ? i + 1 + '. ' : ''}${p.avatar} ${p.name}${p.ms != null ? ` · ${secs(p.ms)}` : ''} · +${val}`, win(p), i ? '' : 'primary'))),
      h('div.row', b('🏆 Rinktis nugalėtoją', () => this.taskWin(val)), b('🔁 Kita užduotis', () => this.task(o.mode || 'race'))));
  },
  taskWin(val) {
    const ids = new Set(), l = this.S.players.filter(p => !p.kicked).sort((a, z) => a.name.localeCompare(z.name, 'lt')); let n = val;
    const d = modal('Kas laimėjo?', field('Taškai kiekvienam', select(n, [...new Set([50, 100, 200, 300, 500, 1000, val])].sort((a, z) => a - z).map(x => [x, '+' + x]), { onchange: e => { n = +e.target.value; } })), h('div.stackv', l.map(p => check(`${p.avatar} ${p.name}`, false, v => { v ? ids.add(p.id) : ids.delete(p.id); }))),
      b('Skirti taškus', async () => { if (!ids.size) return toast('Pažymėk bent vieną žaidėją', true); await this.do('task_win', { ids: [...ids], pts: n }); d.close(); toast('Taškai skirti'); }, 'primary'));
  },
  taskPick() {
    const own = input('', { placeholder: 'Sava užduotis…', maxlength: 200, 'aria-label': 'Sava užduotis' }), box = h('div.stackv'); let mode = 'race', min = 0;
    const go = async text => { if (!text) return toast('Įrašyk užduotį', true); await this.task(mode, { text, min }); d.close(); };
    const list = () => box.replaceChildren(...A.show.tasks.find(t => t[0] === mode)[3].map(t => b(t, () => go(t), 'long')));
    const d = modal('Užduotys', field('Rūšis', select(mode, A.show.tasks.map(([k, i, t]) => [k, `${i} ${t}`]), { onchange: e => { mode = e.target.value; list(); } })), field('Laikas', select(0, [[0, 'Be laiko'], [0.5, '30 s'], [1, '1 min'], [2, '2 min']], { onchange: e => { min = +e.target.value; } })), h('form.row.nowrap', { onsubmit: act(() => go(own.value.trim())) }, own, h('button.b.primary', 'Rodyti')), box);
    list();
  },
  breakOwn() {
    const text = input('', { placeholder: 'Pvz., Metas kūčiukams!', maxlength: 200 }); let kind = 'rest', min = 5;
    const d = modal('Sava pertrauka', field('Užrašas ekrane', text), field('Vaizdas', select(kind, A.show.breaks.map(([k, i, t]) => [k, `${i} ${t}`]), { onchange: e => { kind = e.target.value; } })), field('Trukmė', select(min, [[0, 'Be laiko'], ...[1, 2, 3, 5, 10, 15, 20, 30, 45, 60].map(m => [m, m + ' min'])], { onchange: e => { min = +e.target.value; } })), b('Pradėti pertrauką', async () => { await this.do('break', { kind, min, text: text.value }); d.close(); }, 'primary'));
  },
  players() {
    const S = this.S, l = [...S.players].sort((a, z) => a.kicked - z.kicked || (a.rank || 999) - (z.rank || 999));
    return [h('summary', `Žaidėjai (${l.filter(p => !p.kicked).length})`, ...['slow', 'off'].map(k => { const n = l.filter(p => !p.kicked && p.net === k).length; return n > 0 && ` · ${k === 'slow' ? '🟡 lėtas ryšys' : '🔴 dingę'}: ${n}`; })), S.teams && b('🔀 Išmaišyti komandas', () => this.do('teams_mix')), !l.length && h('p.muted', 'Dar niekas neprisijungė.'), h('div', l.map(p => h('div.prow', { class: p.kicked ? 'off' : '' }, h('span', { class: 'dot ' + p.net, title: NET[p.net] }), h('b.nr', p.rank || '–'), h('span.av', p.avatar), h('div.qmain', h('b', p.name, p.bot && ' 🤖'), h('small', p.net !== 'ok' && !p.kicked && h('b', NET[p.net], ' · '), pts(p.score), p.streak > 2 && ` · 🔥${p.streak}`, p.bonus !== 0 && ` · vedėjo ${signed(p.bonus)}`)),
      S.teams && select(p.team ?? 0, S.teams.map((t, i) => [i, t]), { 'aria-label': 'Komanda', onchange: act(e => { const v = +e.target.value; e.target.blur(); return this.do('team', p.id, { team: v }); }) }), h('div.row.tight', b('± taškai', () => this.bonus(p), 'sm'), b(p.kicked ? 'Grąžinti' : 'Šalinti', async () => { if (p.kicked || await ask(`Pašalinti „${p.name}“ iš žaidimo?`, 'Pašalinti')) await this.do('kick', p.id); }, 'sm')))))];
  },
  bonus(p) {
    const i = input('', { inputmode: 'text', placeholder: 'pvz., 200 arba -100', 'aria-label': 'Taškai' });
    const give = async n => { if (!n) return toast('Įrašyk skaičių', true); await this.do('bonus', p.id, { pts: n }); d.close(); };
    const d = modal(`${p.name}: ${pts(p.score)}`, h('div.row', [100, 250, 500, 1000, -100, -500].map(n => b(signed(n), () => give(n)))), h('form.row.nowrap', { onsubmit: act(() => give(parseInt(i.value, 10))) }, i, h('button.b.primary', 'Pridėti')));
  },
  queue() {
    const S = this.S, rest = S.queue.slice(S.pos + 1).map(q => q.id), set = ids => this.do('queue', ids);
    return [h('summary', `Klausimų eilė (liko ${rest.length})`), h('div', S.queue.map((q, i) => { const j = i - S.pos - 1, swap = k => () => { const a = [...rest]; [a[j], a[j + k]] = [a[j + k], a[j]]; return set(a); };
      return h('div.qrow', { class: i === S.pos ? 'cur' : q.done?.closed ? 'off' : '' }, h('b.nr', i + 1), h('div.qmain', h('b', q.emoji && q.emoji + ' ', q.text), h('small', typeName(q), q.wager ? ' · 🎲' : '', q.done?.voided && ' · anuliuotas')), h('div.row.tight', b('▶', async () => { if (await ask(`Rodyti dabar: „${q.text}“?`, 'Rodyti', false)) await this.do('goto', i); }, 'sm', { 'aria-label': 'Rodyti dabar' }), j >= 0 && [b('▲', swap(-1), 'sm', { disabled: j === 0, 'aria-label': 'Aukštyn' }), b('▼', swap(1), 'sm', { disabled: j === rest.length - 1, 'aria-label': 'Žemyn' }), b('✕', () => set(rest.filter((_, k) => k !== j)), 'sm', { 'aria-label': 'Išimti iš žaidimo' })], q.done?.closed && b(q.done.voided ? 'Grąžinti' : 'Anuliuoti', () => this.do('void', q.done.round), 'sm'))); }))];
  },
};
const NET = { ok: 'Ryšys geras', slow: 'Lėtas ryšys', off: 'Nėra ryšio' };

/* ---------- Pasiruošimo patikra ---------- */
async function checkup(what) {
  const box = h('div.stackv', { 'aria-live': 'polite' }), d = modal('Pasiruošimo patikra', box);
  const line = (level, ...kids) => h('div.chk', { class: level }, h('span', { ok: '✅', warn: '⚠️', bad: '❌' }[level]), h('div.qmain', ...kids));
  const pool = async (jobs, n) => { const out = [], q = [...jobs.entries()]; await Promise.all(Array.from({ length: n }, async () => { for (let x; (x = q.shift());) out[x[0]] = await x[1](); })); return out; };
  const run = async () => {
    box.replaceChildren(h('p', '⏳ Tikrinami klausimai ir failai…'));
    const r = await api('a_check', what, 20000), rows = r.server.map(x => line(x.level, x.msg));
    // Ar failus tikrai atiduoda serveris, o ne tik jie yra aplanke.
    // Pirma greitas klausimas (HEAD), tada tikras atsisiuntimas, galiausiai atsarginis kelias per PHP.
    const get = async (u, method) => { const c = new AbortController(), t = setTimeout(() => c.abort(), 15000); try { const x = await fetch(u, { method, cache: 'no-store', signal: c.signal }); c.abort(); return x.status; } catch { return 0; } finally { clearTimeout(t); } };
    const okay = s => s >= 200 && s < 300;
    const seen = await pool(r.files.map(f => async () => { let s = await get(media(f.file), 'HEAD'); if (!okay(s)) s = await get(media(f.file), 'GET'); return okay(s) ? null : { ...f, s, php: okay(await get(media2(f.file), 'GET')) }; }), 4);
    const miss = seen.filter(x => x && !x.php), slow = seen.filter(x => x?.php);
    if (r.probe) { let ok = false; try { ok = (await fetch(`${BASE}runtime/${r.probe}`, { cache: 'no-store' })).ok; } catch { /* nepasiekiama */ } if (!ok) rows.push(line('warn', 'Serveris neleidžia skaityti aplanko „runtime“. Žaidimas veiks, bet serveriui bus sunkiau.')); }
    if (!d.isConnected) return;
    box.replaceChildren(h('p', '⏳ Matuojamas serverio greitis…'));
    let fail = 0;
    const ping = async () => { const t = performance.now(); try { await api('a_ping', {}, 6000); } catch { fail++; } return performance.now() - t; };
    await ping(); fail = 0;
    const one = (await pool(Array(6).fill(ping), 1)).sort((a, z) => a - z)[3], many = (await pool(Array(40).fill(ping), 20)).sort((a, z) => a - z)[37];
    const lv = fail || many > 3000 ? 'bad' : one > 500 || many > 1500 ? 'warn' : 'ok';
    rows.unshift(line(lv, h('b', { ok: 'Serveris greitas', warn: 'Serveris lėtokas', bad: 'Serveris nespėja' }[lv]), h('small', `Įprasta užklausa ${secs(one)}, kai atsako daug žmonių vienu metu – ${secs(many)}${fail ? `, nepavyko ${fail} iš 46` : ''}. Matuota per šio įrenginio internetą.`)));
    rows.push(r.files.length === 0 ? line('ok', 'Nuotraukų ir garso failų nėra.') : miss.length ? line('bad', `Neatsidaro failų: ${miss.length} iš ${r.files.length}`) : line('ok', `Pasiekiami failai: ${r.files.length}`, slow.length > 0 && h('small', `Klausimų ${[...new Set(slow.map(f => f.nr))].join(', ')} failus serveris tiesiogiai atmeta (kodas ${[...new Set(slow.map(f => f.s || 'nėra ryšio'))].join(', ')}), todėl jie bus rodomi atsarginiu keliu. Daryti nieko nereikia.`)));
    for (const f of miss) rows.push(h('div.chk.bad', h('span', '❌'), h('div.qmain', h('b', `${f.nr}. ${f.text}`), h('small', `Failas neatsidaro (kodas ${f.s || 'nėra ryšio'}). Įkelk jį iš naujo.`)), b('Taisyti', () => editQ(f.q, run), 'sm')));
    rows.push(!r.total ? line('bad', 'Klausimų nėra.') : r.issues.length ? line(r.issues.some(x => x.level === 'bad') ? 'bad' : 'warn', `Klausimų: ${r.total}, pastabų: ${r.issues.length}`) : line('ok', `Klausimai tvarkingi: ${r.total}, su taškais ${r.scored}`));
    for (const x of r.issues) rows.push(h('div.chk', { class: x.level }, h('span', x.level === 'bad' ? '❌' : '⚠️'), h('div.qmain', h('b', `${x.nr}. ${x.text}`), h('small', x.msg)), x.q && b('Taisyti', () => editQ(x.q, run), 'sm')));
    if (d.isConnected) box.replaceChildren(...rows, b('Tikrinti dar kartą', run));
  };
  try { await run(); } catch (e) { box.replaceChildren(line('bad', e.message), b('Bandyti dar kartą', run)); }
}
setInterval(() => LiveCtl.time(), 250);
boot();
