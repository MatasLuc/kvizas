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
        b('Sukurti žaidimą', async () => { const g = await api('a_game_create', { quiz_id: quiz, title: title.value, test, bots, shuffle }); await refreshInit(); this.id = g.id; this.view(this.el); }, 'primary big')] : h('p', 'Pirma sukurk kvizą skiltyje „Klausimai“.'))].filter(Boolean));
  },
  async open() {
    const run = ++this.run;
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
    this.part('main', [S.phase, S.v, S.answers, S.active, S.answered.length, S.wagered], () => this.main());
    this.part('side', [S.overlay, S.next_mult, S.phase, S.paused_at, S.code], () => this.side());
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
    const S = this.S, d = (a, v) => () => this.do(a, v), msg = input('', { placeholder: 'Žinutė visiems…', maxlength: 200, 'aria-label': 'Žinutė visiems' });
    const url = new URL(BASE + 'ekranas/', location.href).href + `?k=${S.code}&s=${S.screen_key}`;
    const fx = [['confetti', '🎊 Konfeti'], ['santa', '🛷 Senelis'], ['snowstorm', '🌨 Pūga'], ['bells', '🔔 Varpeliai'], ['drumroll', '🥁 Būgnai'], ['applause', '👏 Plojimai'], ['buzzer', '📯 Pypt!']];
    return [h('div.card', h('div.row', h('span', 'Kodas'), h('b.code', S.code), h('a.b.primary', { href: url, target: '_blank', rel: 'noopener' }, '🖥 Atidaryti ekraną'), b('Kopijuoti nuorodą', async () => { await navigator.clipboard.writeText(url); toast('Nukopijuota'); })), h('small.muted', 'Ekraną atidaryk kompiuteryje, o šį pultą laikyk telefone – čia matosi teisingi atsakymai.')),
      h('div.card', h('h3', 'Šou'), h('div.row', fx.map(([k, t]) => b(t, d('fx', k)))), h('form.row.nowrap', { onsubmit: act(async () => { const t = msg.value; msg.value = ''; msg.blur(); await this.do('message', t); }) }, msg, h('button.b', 'Siųsti')),
        h('div.row', b(S.overlay?.type === 'break' ? '▶ Baigti pertrauką' : '☕ Pertrauka', d('break'), S.overlay?.type === 'break' ? 'gold' : ''), S.overlay?.type === 'message' && b('Paslėpti žinutę', d('overlay_off'), 'gold'), b(`✨ Kitas klausimas: taškai ×${S.next_mult}`, d('next_mult', S.next_mult % 3 + 1), S.next_mult > 1 ? 'gold' : '')),
        h('div.row', b('⚡ Greitas klausimas', () => pickType(q => { q.quiz_id = S.quiz_id; editQ(q, () => this.load(), { insert_game: this.id }); })), h('small.muted', 'Sukuri dabar – jis bus kitas.'))),
      S.phase !== 'finished' && h('div.row', !['podium', 'awards', 'summary'].includes(S.phase) && b('🏆 Iškart į finalą', async () => { if (await ask('Likę klausimai nebus rodomi.', 'Į finalą')) await this.do('podium'); }), b('Baigti žaidimą', async () => { if (await ask('Žaidimas bus užbaigtas ir pateks į archyvą.', 'Baigti')) await this.do('finish'); }, 'ghost'), A.games.length > 1 && b('Kiti žaidimai', () => { this.id = 0; this.pick(); }, 'ghost'))];
  },
  players() {
    const S = this.S, l = [...S.players].sort((a, z) => a.kicked - z.kicked || (a.rank || 999) - (z.rank || 999));
    return [h('summary', `Žaidėjai (${l.filter(p => !p.kicked).length})`), S.teams && b('🔀 Išmaišyti komandas', () => this.do('teams_mix')), !l.length && h('p.muted', 'Dar niekas neprisijungė.'), h('div', l.map(p => h('div.prow', { class: p.kicked ? 'off' : '' }, h('span', { class: 'dot' + (p.online ? ' on' : ''), title: p.online ? 'Prisijungęs' : 'Nėra ryšio' }), h('b.nr', p.rank || '–'), h('span.av', p.avatar), h('div.qmain', h('b', p.name, p.bot && ' 🤖'), h('small', pts(p.score), p.streak > 2 && ` · 🔥${p.streak}`, p.bonus !== 0 && ` · vedėjo ${signed(p.bonus)}`)),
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
setInterval(() => LiveCtl.time(), 250);
boot();
