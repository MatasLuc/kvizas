'use strict';
/* DI pagalbininkas: pokalbis su Claude ir jo pasiūlymų kortelės */
const AI = { info: null, chat: null, files: [], draft: '', running: false, abort: null };
const AI_TOOL = { get_quizzes: 'Žiūri kvizus', get_questions: 'Skaito klausimus', get_players: 'Žiūri žaidėjų vardus', get_results: 'Žiūri rezultatus', get_settings: 'Žiūri nustatymus', find_images: 'Ieško nuotraukų', propose_questions: 'Rašo klausimus', propose_edits: 'Rašo pakeitimus', propose_order: 'Dėlioja eilę', propose_settings: 'Renka nustatymus' };
const AI_START = [
  ['📋', 'Sutvarkyk įklijuotą tekstą', 'Paversk šį tekstą tvarkingais klausimais. Pridėk klaidingus variantus, kur trūksta, užuominą ir įdomų faktą:\n\n'],
  ['💡', 'Papildyk faktais', 'Peržiūrėk pasirinktą kvizą ir pasiūlyk faktus bei užuominas klausimams, kuriems jų trūksta.'],
  ['😜', 'Emoji klausimai', 'Sukurk 8 emoji klausimus: kalėdiniai filmai, dainos ir patiekalai.'],
  ['🎵', 'Dainų klausimai', 'Sukurk 6 klausimus apie kalėdines dainas, lietuviškas ir užsienio. Parašyk, kokias ištraukas man įkelti.'],
  ['🖼️', 'Nuotraukų klausimai', 'Sukurk 5 klausimus su nuotraukomis: Kalėdos įvairiuose miestuose. Surask tinkamas nuotraukas.'],
  ['🔍', 'Patikrink klaidas', 'Patikrink pasirinktą kvizą: faktus, rašybą, neaiškias formuluotes ir per lengvus variantus. Pasiūlyk pataisymus.'],
  ['🎄', 'Sukurk visą kvizą', 'Sukurk naują 20 klausimų Kalėdų kvizą šeimai: įvairūs tipai, nuo lengvų iki sunkių, pabaigoje – klausimas su statymu.'],
  ['📶', 'Sudėliok eilę', 'Sudėliok pasirinkto kvizo klausimus geriausia tvarka: tipai kaitaliojasi, sunkumas auga, pabaiga įsimintina.'],
];

/** Skaito srautą po eilutę. Grąžina paskutinį „done“, „q“ arba meta klaidą. */
async function aiStream(action, data, on, ctl = new AbortController()) {
  let res;
  try { res = await fetch(`${BASE}api.php?a=${action}`, { method: 'POST', credentials: 'same-origin', signal: ctl.signal, headers: { 'X-Kal': '1', 'Content-Type': 'application/json' }, body: JSON.stringify(data) }); }
  catch { throw new ApiError('Ryšys nutrūko.', 0); }
  if (!(res.headers.get('content-type') || '').includes('ndjson')) { const b = await res.json().catch(() => ({})); throw new ApiError(b.error || 'Serverio klaida. Bandyk dar kartą.', res.status); }
  const rd = res.body.getReader(), dec = new TextDecoder(); let buf = '', last = null;
  try {
    for (;;) {
      const { done, value } = await rd.read();
      if (done) break;
      const lines = (buf + dec.decode(value, { stream: true })).split('\n'); buf = lines.pop();
      for (const l of lines) { if (!l.trim()) continue; const x = JSON.parse(l); if (x.t === 'err') throw new ApiError(x.m, 500); if (x.t === 'done' || x.t === 'q') last = x; else on(x); }
    }
  } catch (e) { if (e instanceof ApiError) throw e; throw new ApiError('Ryšys nutrūko.', 0); }
  if (!last) throw new ApiError('Ryšys nutrūko.', 0);
  return last;
}

/** Saugus paprastas formatavimas: pastraipos, sąrašai, **paryškinimas**. */
function aiText(t) {
  const inline = s => s.split(/(\*\*[^*]+\*\*|`[^`]+`)/).map(x => x.startsWith('**') ? h('b', x.slice(2, -2)) : x.startsWith('`') && x.length > 2 ? h('i', x.slice(1, -1)) : x);
  const out = []; let ul = null;
  for (const l of t.split('\n')) {
    const m = l.match(/^\s*(?:[-*•]|\d+[.)])\s+(.*)/);
    if (m) { if (!ul) out.push(ul = h('ul')); ul.append(h('li', inline(m[1]))); continue; }
    ul = null; const s = l.replace(/^#+\s*/, '');
    if (s.trim()) out.push(h('p', s === l ? inline(s) : h('b', inline(s))));
  }
  return out;
}

/** Atsakymai pagal tipą */
function aiAns(q) {
  const D = q.data || {}, ok = i => (D.correct || []).includes(i);
  return q.type === 'tf' ? h('p.aok', '✅ ', D.correct?.[0] ? 'Melas' : 'Tiesa')
    : D.options ? h('ul.aopts', D.options.map((o, i) => h('li', { class: ok(i) ? 'aok' : '' }, ok(i) ? '✅ ' : '', o)))
    : q.type === 'number' ? h('p.aok', `✅ ${num2(D.answer)} ${D.unit || ''}`, D.min != null && D.max != null && h('small', ` nuo ${num2(D.min)} iki ${num2(D.max)}`))
    : D.items ? h('ol.aopts', D.items.map(x => h('li', x))) : D.pairs ? h('ul.aopts', D.pairs.map(p => h('li', `${p[0]} – ${p[1]}`)))
    : D.accept ? h('p.aok', '✅ ', D.accept.join(' / ')) : q.type === 'scale' ? h('p', `1 – ${D.min_label || '…'}, 5 – ${D.max_label || '…'}`) : null;
}
/** Klausimo turinys kortelėje */
function aiQ(q) {
  return h('div.aq', h('small', typeName(q), q.time_sec && ` · ${q.time_sec} s`, q.mult !== 1 && ` · ×${q.mult}`, !!q.wager && ' · 🎲 statymas', q.category && ` · ${q.category}`), q.emoji && h('div.pe', q.emoji), q.image && h('img.thumb', { src: media(q.image), alt: '' }), h('b', q.text), aiAns(q), q.hint && h('p', '💡 ', q.hint), q.fact && h('p', '✨ ', q.fact));
}
const num2 = n => Number(n).toLocaleString('lt-LT', { maximumFractionDigits: 6 });
/** Kas pasikeitė: tik skirtingi laukai */
function aiDiff(a, z) {
  const names = { text: 'Klausimas', emoji: 'Emoji', hint: 'Užuomina', fact: 'Faktas', category: 'Kategorija', time_sec: 'Laikas', mult: 'Taškai', wager: 'Statymas', image: 'Nuotrauka', image_blur: 'Ryškėjimas', type: 'Tipas', kind: 'Šablonas' };
  const L = q => { const n = aiAns(q), li = n?.querySelectorAll('li'); return li?.length ? [...li].map(x => x.textContent).join(' · ') : n?.textContent || ''; };
  const rows = Object.entries(names).filter(([k]) => String(a[k] ?? '') !== String(z[k] ?? '')).map(([k, n]) => [n, a[k], z[k]]);
  if (JSON.stringify(a.data) !== JSON.stringify(z.data)) rows.push(['Atsakymai', L(a), L(z)]);
  return rows.map(([n, o, w]) => h('div.diff', h('small', n), o !== '' && o != null && o !== 0 && h('del', String(o)), h('ins', w === '' || w == null ? '(tuščia)' : String(w))));
}

async function aiView(el) {
  AI.info = await api('a_ai_init'); A.ai = !!AI.info.key;
  if (!AI.info.key) return el.replaceChildren(aiKeyCard(el));
  const sel = select(AI.chat?.id || 0, [[0, '+ Naujas pokalbis'], ...AI.info.chats.map(c => [c.id, c.title || 'Pokalbis'])], { 'aria-label': 'Pokalbis', onchange: act(async e => { const id = +e.target.value; if (AI.running) { e.target.value = AI.chat?.id || 0; throw new ApiError('Palauk, kol Claude baigs, arba sustabdyk.', 0); } AI.chat = id ? await api('a_ai_chat', { id }) : null; await aiView(el); }) });
  const log = h('div.ailog', { 'aria-live': 'polite' }), live = h('div'), box = h('div.composer'), pickQ = h('label.row.nowrap.inl');
  AI.ui = { el, log, live, box, pickQ };
  el.replaceChildren(h('div.row', sel, pickQ, b('⚙️', () => aiSettings(el), '', { 'aria-label': 'DI nustatymai' })), log, live, box);
  aiQuiz(); aiLog(); aiBox();
  // Puslapis buvo uždarytas darbui nebaigus – tęsiame.
  if (AI.chat && !AI.running && (AI.chat.busy || AI.chat.status === 'step')) aiRun().catch(e => toast(e.message, true));
  else if (AI.running) aiLive(null);
}
/** Kvizas, apie kurį kalbama; sąrašas atsinaujina, kai Claude pasiūlytas kvizas sukuriamas. */
function aiQuiz() {
  AI.ui.pickQ.replaceChildren(...(A.quizzes.length ? [h('small', 'Kvizas'), select(quizId, A.quizzes.map(z => [z.id, `${z.title} (${z.n})`]), { onchange: e => { quizId = +e.target.value; if (!AI.running) aiLog(); } })] : []));
}
function aiKeyCard(el) {
  const i = input('', { type: 'password', autocomplete: 'off', placeholder: 'sk-ant-…', required: true });
  return h('form.card.aikey', { onsubmit: act(async () => { await api('a_ai_key', { key: i.value }, 40000); A.ai = true; toast('Claude prijungtas 🎉'); await aiView(el); }) }, h('h2', '🤖 Prijunk Claude'), h('p', 'Claude sutvarkys netvarkingai įklijuotus klausimus, papildys faktais, sukurs emoji, dainų, nuotraukų ir kitokius klausimus. Į kvizą nieko nepateks, kol nepatvirtinsi.'),
    h('ol', h('li', 'Atidaryk ', h('a', { href: 'https://platform.claude.com/', target: '_blank', rel: 'noopener' }, 'platform.claude.com'), ' ir susikurk paskyrą.'), h('li', 'Skiltyje „Billing“ papildyk sąskaitą. Už naudojimą moki pagal tai, kiek naudoji; „Claude Pro“ prenumerata čia negalioja.'), h('li', 'Skiltyje „API keys“ sukurk raktą ir įklijuok čia.')), field('API raktas', i, 'Saugomas užšifruotas tavo duomenų bazėje. Pulte daugiau nerodomas.'), h('button.b.primary', 'Patikrinti ir išsaugoti'));
}
function aiSettings(el) {
  const m = AI.info.models, d = modal('DI nustatymai', field('Modelis naujiems pokalbiams', select(AI.info.model, m.map(x => [x.id, x.name]), { onchange: act(async e => { await api('a_ai_model', { model: e.target.value }); toast('Išsaugota'); }) }), 'Kaina už milijoną žodžio dalių (skaitymas / rašymas): ' + m.map(x => `${x.name.split(' –')[0]} ${x.price}`).join(', ') + '.'),
    h('p.muted', `API raktas: ${AI.info.key}`), h('div.row', b('Pakeisti raktą', async () => { d.close(); el.replaceChildren(aiKeyCard(el)); }), b('Pašalinti raktą', async () => { if (await ask('Claude nebeveiks, kol neįrašysi naujo rakto.', 'Pašalinti')) { await api('a_ai_key', { key: '' }); AI.chat = null; d.close(); await aiView(el); } }, 'ghost'), AI.chat && b('Ištrinti šį pokalbį', async () => { if (await ask('Pokalbis bus ištrintas. Jau pridėti klausimai liks.', 'Ištrinti')) { await api('a_ai_delete', { id: AI.chat.id }); AI.chat = null; d.close(); await aiView(el); } }, 'ghost')));
}
function aiBox() {
  const { box } = AI.ui;
  const t = area(AI.draft, { rows: 3, 'aria-label': 'Žinutė Claude', placeholder: 'Parašyk, ko reikia, arba įklijuok klausimus – kad ir kokie netvarkingi', oninput: e => { AI.draft = e.target.value; }, onkeydown: e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); box.querySelector('.send').click(); } },
    // Tekstą įklijuoja pati naršyklė; čia tvarkomos tik nuotraukos ir failai (act() įprastą veiksmą atšaukia).
    onpaste: e => { const d = e.clipboardData, f = [...(d?.files || [])]; if (f.length && !d.getData('text/plain')) act(() => add(f))(e); } });
  const add = async fs => {
    for (const f of fs) {
      if (f.type.startsWith('image/')) {
        if (AI.files.length >= 8) throw new ApiError('Vienoje žinutėje – iki 8 nuotraukų.', 0);
        const s = await shrink(f), fd = new FormData(); fd.append('file', s, s.name || 'image.jpg'); AI.files.push((await api('a_upload', fd, 120000)).file);
      } else if (/\.(txt|csv|md|tsv)$/i.test(f.name) || f.type.startsWith('text/')) { const u = await f.arrayBuffer(); let s; try { s = new TextDecoder('utf-8', { fatal: true }).decode(u); } catch { s = new TextDecoder('windows-1257').decode(u); } AI.draft += (AI.draft && '\n\n') + s; }
      else throw new ApiError('Tinka nuotraukos ir tekstiniai failai (TXT, CSV). „Word“ ar PDF tekstą nukopijuok ir įklijuok.', 0);
    }
    aiBox();
  };
  const pick = h('input', { type: 'file', multiple: true, accept: 'image/*,.txt,.csv,.md,.tsv', hidden: true, onchange: act(e => add([...e.target.files])) });
  box.replaceChildren(...[AI.files.length > 0 && h('div.row', AI.files.map((f, i) => h('span.att', h('img', { src: media(f), alt: 'Priedas' }), b('✕', () => { AI.files.splice(i, 1); aiBox(); }, 'sm', { 'aria-label': 'Pašalinti priedą' })))), t, h('div.row', b('📎 Pridėti failą', () => pick.click(), '', { disabled: AI.running }), pick, AI.chat?.cost > 0 && h('small', `Šis pokalbis kainavo apie ${AI.chat.cost < 0.01 ? 'mažiau nei 0,01' : AI.chat.cost.toFixed(2).replace('.', ',')} $`), AI.running ? b('⏹ Stabdyti', async () => { await api('a_ai_stop', { id: AI.chat.id }); toast('Stabdoma…'); }, 'send red') : b('Siųsti ➤', aiSend, 'send primary'))].filter(Boolean));
}
async function aiSend() {
  if (!AI.draft.trim() && !AI.files.length) throw new ApiError('Įrašyk žinutę.', 0);
  const { id } = await api('a_ai_send', { id: AI.chat?.id || 0, quiz_id: quizId, text: AI.draft, files: AI.files }, 60000);
  AI.draft = ''; AI.files = []; AI.chat = await api('a_ai_chat', { id });
  aiLog(true); aiRun().catch(e => toast(e.message, true));
}
/** Kviečia serverį po vieną žingsnį, kol Claude baigia. Nutrūkus ryšiui laukia, ar serveris pabaigs pats. */
async function aiRun() {
  if (AI.running) return;
  const id = AI.chat.id; let err = null, drops = 0;
  AI.running = true; aiBox();
  try {
    for (;;) {
      AI.now = { text: '', state: 'Galvoja' }; aiLive(null);
      try { if (AI.chat.busy) throw new ApiError('', 0); await aiStream('a_ai_step', { id }, aiLive); }
      catch (e) {
        if (e.status) { err = e; }
        else {
          if (++drops > 6) throw e;
          for (let i = 0; i < 200; i++) { await sleep(2500); const c = await api('a_ai_chat', { id }).catch(() => null); if (c && !c.busy) break; }
        }
      }
      AI.chat = await api('a_ai_chat', { id }); aiLog(true);
      if (err || (AI.chat.status !== 'step' && !AI.chat.busy)) break;
    }
  } catch (e) { err = e; }
  finally { AI.running = false; AI.now = null; }
  if (tab === 'ai' && AI.ui) { AI.info.chats.some(c => c.id === id) || await aiView(AI.ui.el); aiBox(); AI.ui.live.replaceChildren(...(err ? [h('div.card.warn', err.message + ' ', AI.chat.status === 'step' && b('Bandyti dar kartą', () => { aiRun().catch(e => toast(e.message, true)); }))] : [])); }
}
function aiLive(x) {
  const n = AI.now; if (!n) return;
  if (x) {
    if (x.t === 'txt') { n.text += x.d; n.state = 'Rašo'; }
    if (x.t === 'think') n.state = 'Galvoja';
    if (x.t === 'search') n.state = 'Ieško internete';
    if (x.t === 'tool' || x.t === 'run') { n.state = AI_TOOL[x.name] || 'Dirba'; n.name = x.name; }
    if (x.t === 'count') n.state = `${AI_TOOL[n.name] || 'Rašo'}: ${x.n}`;
    if (x.t === 'beat') return;
  }
  if (tab !== 'ai' || !AI.ui) return;
  AI.ui.live.replaceChildren(h('div.msg.ai', aiText(n.text), h('p.working', h('span.bob', '🎄'), ` ${n.state}…`)));
  const e = document.scrollingElement; if (e.scrollHeight - e.scrollTop - innerHeight < 260) e.scrollTop = e.scrollHeight;
}
function aiLog(scroll = false) {
  if (tab !== 'ai' || !AI.ui) return;
  const { log, live } = AI.ui, items = AI.chat?.items || [];
  live.replaceChildren();
  log.replaceChildren(...(items.length ? items.map((x, i) => x.r === 'user' ? h('div.msg.me', x.files?.length > 0 && h('div.row', x.files.map(f => h('img.thumb', { src: media(f), alt: 'Priedas' }))), x.text.length > 700 ? h('details', h('summary', x.text.slice(0, 160) + '…'), h('div.pre', x.text)) : h('div.pre', x.text))
    : x.r === 'ai' ? h('div.msg.ai', aiText(x.text), x.links?.length > 0 && h('details', h('summary', `Šaltiniai (${x.links.length})`), h('ul', x.links.map(([u, t]) => h('li', h('a', { href: u, target: '_blank', rel: 'noopener noreferrer' }, t))))))
    : x.r === 'info' ? h('p.muted.mid', x.text) : aiProps(x, i))
    : [h('div.card', h('h2', '🤖 Ką darom?'), h('p.muted', 'Rašyk savais žodžiais arba pradėk nuo pavyzdžio – jį galėsi pakeisti prieš siųsdamas.'), h('div.tpl', AI_START.map(([ic, n, t]) => b([h('span', ic), n], () => { AI.draft = t; aiBox(); const a = AI.ui.box.querySelector('textarea'); a.focus(); a.setSelectionRange(t.length, t.length); a.scrollIntoView({ block: 'center' }); }))))]));
  if (scroll) requestAnimationFrame(() => { const e = document.scrollingElement; e.scrollTop = e.scrollHeight; });
}
function aiProps(x, at) {
  const chat = AI.chat.id, left = x.list.map((p, i) => i).filter(i => x.list[i].status === 'new');
  const target = x.new_quiz && !x.quiz ? -1 : x.quiz || quizId;
  let quiz = target;
  const send = async (act2, ids, extra = {}) => {
    const r = await api('a_ai_apply', { id: chat, at, do: act2, ids, quiz_id: quiz, ...extra }, 30000);
    if (act2 === 'yes') { toast(r.warn || (x.kind === 'add' ? `Pridėta: ${r.n}` : 'Pakeista')); if (x.kind === 'add' && r.quiz_id > 0) quizId = r.quiz_id; await refreshInit(); if (tab === 'ai') aiQuiz(); }
    if (AI.chat?.id === chat) { AI.chat.items[at] = r.item; if (act2 === 'yes' && x.new_quiz) AI.chat.items.forEach(y => { if (y.new_quiz === x.new_quiz) y.quiz = r.quiz_id; }); }
    // Atnaujinama tik ši grupė, kad puslapis nešokinėtų.
    if (!AI.running) { const y = scrollY; aiLog(); scrollTo(0, y); } else node.replaceWith(aiProps(r.item, at));
  };
  const yes = { add: 'Pridėti', edit: 'Pakeisti', order: 'Taikyti', settings: 'Taikyti' }[x.kind];
  const done = { add: '✅ Pridėta', edit: '✅ Pakeista', order: '✅ Pritaikyta', settings: '✅ Pritaikyta' }[x.kind];
  const node = h('div.card.props', h('div.row', h('h3', { add: '✨ Nauji klausimai', edit: '✏️ Siūlomi pakeitimai', order: '📶 Nauja eilė', settings: '⚙️ Nustatymai naujiems žaidimams' }[x.kind], x.title && `: ${x.title}`)),
    x.kind === 'add' && left.length > 0 && field('Pridėti į', select(target, [...(x.new_quiz && !x.quiz ? [[-1, `➕ Naujas: ${x.new_quiz}`]] : []), ...A.quizzes.map(z => [z.id, z.title])], { onchange: e => { quiz = +e.target.value; } })),
    x.list.map((p, i) => h('div.prop', { class: p.status === 'no' ? 'off' : '' },
      x.kind === 'add' ? aiQ(p.q) : x.kind === 'edit' ? h('div.aq', h('b', p.old.text), p.del ? h('p.bad', '🗑 Ištrinti šį klausimą') : aiDiff(p.old, p.q)) : x.kind === 'order' ? h('details', h('summary', `Klausimų: ${p.texts.length}`), h('ol', p.texts.map(t => h('li', t)))) : h('div.aq', p.rows.map(r => h('div.diff', h('small', r[0]), h('del', r[1]), h('ins', r[2])))),
      p.todo && h('p.todo', '📌 Tau liko: ', p.todo), p.note && h('p.anote', '💬 ', p.note),
      h('div.row', p.status === 'done' ? h('span.good', done) : p.status === 'no' ? b('Grąžinti', () => send('new', [i]), 'sm') : [b(yes, () => send('yes', [i]), 'sm primary'), p.q && b('Redaguoti', () => editQ({ ...p.q, id: 0 }, () => {}, { save: q => send('edit', [i], { question: q }) }), 'sm'), p.q && b('👁', () => preview(p.q), 'sm', { 'aria-label': 'Peržiūra' }), b('Atmesti', () => send('no', [i]), 'sm ghost')]))),
    left.length > 1 && h('div.row', b(`${yes} visus (${left.length})`, () => send('yes', left), 'primary'), b('Atmesti visus', () => send('no', left), 'ghost')),
    x.kind === 'add' && !left.length && x.list.some(p => p.status === 'done') && h('div.row', b('Atidaryti kvizą', () => go('quiz'))));
  return node;
}

/** Pagalba klausimo redaktoriuje. redo(q) iš naujo atidaro formą su pataisytu klausimu. */
function aiHelp(q, redo) {
  const i = input('', { placeholder: 'Pvz., padaryk sunkesnį', maxlength: 1000, 'aria-label': 'Prašymas Claude', onkeydown: e => { if (e.key === 'Enter') { e.preventDefault(); run(i.value); } } }), st = h('small');
  let busy = false;
  const run = act(async text => {
    if (!A.ai) throw new ApiError('Pirma skiltyje „🤖 DI“ prijunk Claude.', 0);
    if (busy || !String(text).trim()) return;
    busy = true; st.textContent = '🎄 Claude dirba…';
    try { const r = await aiStream('a_ai_fix', { question: q, ask: text }, () => {}); redo({ ...q, ...r.q, audio: q.audio }, r.note); } finally { busy = false; st.textContent = ''; }
  });
  return h('details', { open: !!A.ai && !q.id }, h('summary', '🤖 Claude pagalba'), h('div.row', [['✨ Faktas', 'Parašyk įdomų faktą, rodomą po atsakymo.'], ['💡 Užuomina', 'Parašyk užuominą, kuri padeda, bet neišduoda atsakymo.'], ['🎭 Klaidingi variantai', 'Sugalvok įtikinamus klaidingus variantus, teisingo atsakymo nekeisk.'], ['🪄 Pataisyk tekstą', 'Pataisyk rašybą ir formuluotę: trumpai, aiškiai, smagiai.'], ['😜 Emoji', 'Parink emoji, tinkančius šiam klausimui.']].map(([n, t]) => b(n, () => run(t), 'sm'))), h('div.row.nowrap', i, b('Prašyti', () => run(i.value))), st);
}
