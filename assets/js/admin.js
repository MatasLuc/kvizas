'use strict';
/* Admin pultas: klausimai, žaidėjai, nustatymai. Gyvas valdymas – admin-live.js */
let A = null, tab = 'live', quizId = 0, QS = [];
const TABS = [['live', '🎮', 'Žaidimas'], ['quiz', '❓', 'Klausimai'], ['ai', '🤖', 'DI'], ['players', '👥', 'Žaidėjai'], ['suggest', '💡', 'Pasiūlymai'], ['history', '📊', 'Istorija'], ['santa', '🎁', 'Slaptas Senelis'], ['settings', '⚙️', 'Nustatymai']];
const b = (text, fn, cls = '', attrs = {}) => h('button.b', { type: 'button', class: cls, onclick: act(fn), ...attrs }, text);
const field = (label, input, hint) => h('label.f', h('span', label), input, hint && h('small', hint));
const input = (value, attrs = {}) => h('input', { ...attrs, value: value ?? '' });
const area = (value, attrs = {}) => h('textarea', { rows: 2, ...attrs }, value ?? '');
const select = (value, opts, attrs = {}) => { const s = h('select', attrs, opts.map(([v, t]) => h('option', { value: v }, t))); s.value = String(value); return s; };
const check = (label, value, onchange, hint) => { const i = h('input', { type: 'checkbox', onchange: e => onchange?.(e.target.checked, e.target) }); i.checked = !!value; return h('label.check', i, h('i'), h('span', label, hint && h('small', hint))); };

function modal(title, ...body) {
  const d = h('dialog', h('div.mhead', h('h2', title), b('✕', () => d.close(), 'x', { 'aria-label': 'Uždaryti' })), ...body);
  d.addEventListener('close', () => d.remove());
  document.body.append(d); d.showModal(); return d;
}
function ask(text, yes = 'Taip', danger = true) {
  return new Promise(res => { let ok = false; const d = modal('Ar tikrai?', h('p', text), h('div.row', b(yes, () => { ok = true; d.close(); }, danger ? 'red' : 'primary'), b('Atšaukti', () => d.close()))); d.addEventListener('close', () => res(ok)); });
}

async function boot() {
  Clock.sync();
  try { A = await api('a_init'); }
  catch (e) {
    if (e.status !== 401 && e.status !== 403) { show(h('div.card', e.message, b('Bandyti dar kartą', boot))); return; }
    return show(h('form.card.login', { onsubmit: act(async ev => { const f = new FormData(ev.target); await api('login', { name: f.get('name'), pin: f.get('pin') }); await boot(); }) }, h('h1', '🎄 ' + window.KAL.title), h('p.muted', e.status === 403 ? 'Ši paskyra neturi admin teisių. Prisijunk kita.' : 'Admin pultas'), field('Vardas', h('input', { name: 'name', required: true })), field('PIN', h('input', { name: 'pin', inputmode: 'numeric', maxlength: 4, required: true, type: 'password' })), h('button.b.primary', 'Prisijungti')));
  }
  quizId = A.quizzes.some(z => z.id === quizId) ? quizId : A.quizzes[0]?.id || 0;
  tab = location.hash.slice(1) in VIEWS ? location.hash.slice(1) : 'live';
  frame();
}
const refreshInit = async () => { A = await api('a_init'); };
function frame() {
  const body = h('div', { id: 'body' });
  show(h('header.top', h('b.brand', '🎄 ', A.site.title), h('nav', TABS.map(([k, i, t]) => h('button', { type: 'button', class: k === tab ? 'on' : '', onclick: act(async () => { await refreshInit(); go(k); }) }, h('span', i), t, k === 'suggest' && A.suggestions > 0 && h('em', A.suggestions)))), h('a.b', { href: BASE }, 'Žaisti ↗')),
    A.me.weak_pin && h('div.card.warn', '⚠️ Tavo PIN vis dar 1111 – jį lengva atspėti. ', b('Pakeisti PIN', () => pinModal({ id: A.me.id, name: 'tavo paskyrai' }))), body);
  const on = document.querySelector('.top nav .on'); if (on) on.parentNode.scrollLeft = on.offsetLeft - on.parentNode.offsetLeft - 60;
  VIEWS[tab](body);
}
function go(k) { LiveCtl.stop(); tab = k; history.replaceState(null, '', '#' + k); frame(); }

/* ================= Klausimai ================= */
const TPL = [
  ['Su taškais', [['single', 'single', '🔘', 'Vienas iš kelių'], ['multi', 'multi', '☑️', 'Keli teisingi'], ['tf', 'tf', '⚖️', 'Tiesa ar melas'], ['number', 'number', '🔢', 'Spėk skaičių'], ['order', 'order', '📶', 'Eilės tvarka'], ['pairs', 'pairs', '🔗', 'Sujunk poras'], ['text', 'text', '✍️', 'Įrašyk atsakymą'], ['single', 'image', '🖼️', 'Nuotraukos klausimas'], ['single', 'reveal', '🌫️', 'Ryškėjanti nuotrauka'], ['single', 'song', '🎵', 'Atspėk dainą'], ['single', 'emoji', '😜', 'Atspėk iš emoji'], ['single', 'odd', '🧩', 'Kuris nereikalingas'], ['single', 'twotruths', '🤥', 'Dvi tiesos ir melas'], ['single', 'knowme', '💞', 'Kaip gerai pažįsti…'], ['majority', 'majority', '👥', 'Atspėk daugumą'], ['whowrote', 'whowrote', '🕵️', 'Kas tai parašė?']]],
  ['Nuomonės (be taškų)', [['scale', 'scale', '🌡️', 'Skalė 1–5'], ['poll', 'poll', '📊', 'Apklausa'], ['poll', 'wyr', '🤔', 'Ką rinktumeisi?'], ['mostlikely', 'mostlikely', '👀', 'Kas greičiausiai…?'], ['cloud', 'cloud', '💭', 'Žodžių debesis'], ['open', 'open', '📝', 'Laisvas atsakymas']]],
];
const PRESET = { odd: { text: 'Kuris nereikalingas?' }, twotruths: { text: 'Du teiginiai teisingi, vienas – melas. Kuris melas?' }, emoji: { text: 'Atspėk filmą' }, song: { text: 'Kokia tai daina?' }, wyr: { text: 'Ką rinktumeisi?' }, whowrote: { text: 'Kas tai parašė?' }, mostlikely: { text: 'Kas greičiausiai ' }, knowme: { text: 'Koks mėgstamiausias … patiekalas?' }, reveal: { text: 'Kas nuotraukoje?', image_blur: 1 } };

async function quizView(el) {
  QS = quizId ? (await api('a_questions', { quiz_id: quizId })).questions : [];
  const z = A.quizzes.find(x => x.id === quizId);
  const reload = async () => { await refreshInit(); await quizView(el); };
  const list = h('div.qlist');
  QS.forEach((q, i) => {
    const move = d => async () => { const ids = QS.map(x => x.id); [ids[i], ids[i + d]] = [ids[i + d], ids[i]]; await api('a_question_sort', { quiz_id: quizId, ids }); await reload(); };
    const row = h('div.qrow', { draggable: 'true', 'data-id': q.id },
      h('span.grip', '⠿'), h('b.nr', i + 1), h('div.qmain', { onclick: act(() => editQ(q, reload)) }, h('b', q.emoji && q.emoji + ' ', q.text), h('small', typeName(q), q.time_sec && ` · ${q.time_sec} s`, q.mult !== 1 && ` · ×${q.mult}`, !!q.wager && ' · 🎲 statymas', q.image && ' · 🖼️', q.audio && ' · 🎵', q.category && ` · ${q.category}`)),
      h('div.row.tight', b('▲', move(-1), 'sm', { disabled: i === 0, 'aria-label': 'Aukštyn' }), b('▼', move(1), 'sm', { disabled: i === QS.length - 1, 'aria-label': 'Žemyn' }), b('👁', () => preview(q), 'sm', { 'aria-label': 'Peržiūra' }), b('⧉', async () => { await api('a_question_copy', { id: q.id }); await reload(); }, 'sm', { 'aria-label': 'Dubliuoti' }), b('🗑', async () => { if (await ask(`Ištrinti klausimą „${q.text}“?`, 'Ištrinti')) { await api('a_question_delete', { id: q.id }); await reload(); } }, 'sm', { 'aria-label': 'Ištrinti' })));
    row.addEventListener('dragstart', e => { row.classList.add('drag'); e.dataTransfer.effectAllowed = 'move'; });
    row.addEventListener('dragend', act(async () => { row.classList.remove('drag'); const ids = [...list.children].map(x => +x.dataset.id); if (ids.some((x, j) => x !== QS[j].id)) { await api('a_question_sort', { quiz_id: quizId, ids }); await reload(); } }));
    list.append(row);
  });
  list.addEventListener('dragover', e => {
    const d = list.querySelector('.drag'); if (!d) return; e.preventDefault();
    const next = [...list.children].find(x => x !== d && e.clientY < x.getBoundingClientRect().top + x.offsetHeight / 2);
    list.insertBefore(d, next || null);
  });
  el.replaceChildren(
    h('div.card', h('div.row', A.quizzes.length > 0 && select(quizId, A.quizzes.map(x => [x.id, `${x.title} (${x.n})`]), { 'aria-label': 'Kvizas', onchange: e => { quizId = +e.target.value; quizView(el); } }),
      b('+ Naujas kvizas', () => nameModal('Naujas kvizas', '', async title => { quizId = (await api('a_quiz_save', { title })).id; await reload(); })),
      z && b('Pervadinti', () => nameModal('Pervadinti', z.title, async title => { await api('a_quiz_save', { id: z.id, title }); await reload(); })),
      z && b('Kopijuoti', async () => { quizId = (await api('a_quiz_copy', { id: z.id })).id; await reload(); }),
      z && b('Ištrinti', async () => { if (await ask(`Ištrinti kvizą „${z.title}“ su visais klausimais?`, 'Ištrinti')) { await api('a_quiz_delete', { id: z.id }); quizId = 0; await refreshInit(); quizId = A.quizzes[0]?.id || 0; await quizView(el); } }, 'ghost'))),
    z ? h('div.row', b('+ Pridėti klausimą', () => pickType(q => editQ(q, reload)), 'primary'), b('🤖 Su Claude', () => go('ai')), b('Importuoti CSV', () => importModal(reload)), h('a.b', { href: `${BASE}api.php?a=a_export_questions&id=${quizId}` }, 'Eksportuoti CSV'), h('span.muted', `Klausimų: ${QS.length} · apie ${Math.ceil(QS.reduce((s, q) => s + (q.time_sec || A.defaults.time_default) + 25, 0) / 60)} min.`)) : h('p.muted', 'Sukurk pirmą kvizą.'),
    list, z && !QS.length ? h('p.card', 'Klausimų dar nėra. Įklijuok turimus klausimus Claude skiltyje arba spausk „Pridėti klausimą“.') : '');
}
function nameModal(title, val, save) {
  const i = input(val, { required: true, maxlength: 120, 'aria-label': 'Pavadinimas' });
  const d = modal(title, h('form', { onsubmit: act(async () => { await save(i.value); d.close(); }) }, i, h('button.b.primary', 'Išsaugoti'))); i.focus();
}
function pickType(done) {
  const d = modal('Koks bus klausimas?', TPL.map(([g, l]) => [h('h3', g), h('div.tpl', l.map(([type, kind, icon, name]) => b([h('span', icon), name], () => { d.close(); done({ type, kind, text: '', data: {}, mult: 1, ...PRESET[kind] }); })))]));
}
function importModal(done) {
  const t = area('', { rows: 8, placeholder: 'single;Kiek patiekalų ant Kūčių stalo?;12;7|9|13;20', 'aria-label': 'CSV turinys' });
  const d = modal('Importuoti iš CSV', h('p.muted', 'Stulpeliai: tipas; klausimas; teisingi; neteisingi; laikas; faktas; užuomina; kategorija; emoji. Kelis atsakymus skirk ženklu |'),
    h('details', h('summary', 'Tipai ir pavyzdžiai'), h('pre', 'single;Klausimas?;Teisingas;Blogas|Blogas|Blogas\nmulti;Klausimas?;Geras|Geras;Blogas|Blogas\ntf;Teiginys;Tiesa\nnumber;Kiek?;364;0|1000|vnt.\norder;Išdėstyk;Pirmas|Antras|Trečias\npairs;Sujunk;Kairė=Dešinė|Kairė=Dešinė\ntext;Įrašyk;Atsakymas|Kitas tinkamas\npoll;Ką renkiesi?;;A|B|C\nmajority;Ką rinksis dauguma?;;A|B|C\nscale;Kaip vertini?;Blogai|Puikiai\nmostlikely;Kas greičiausiai…?\ncloud;Vienu žodžiu…\nopen;Papasakok…')),
    h('input', { type: 'file', accept: '.csv,text/csv,text/plain', 'aria-label': 'CSV failas', onchange: async e => { const f = e.target.files[0]; if (!f) return; const buf = await f.arrayBuffer(); try { t.value = new TextDecoder('utf-8', { fatal: true }).decode(buf); } catch { t.value = new TextDecoder('windows-1257').decode(buf); } } }), t,
    b('Importuoti', async () => { const r = await api('a_import', { quiz_id: quizId, csv: t.value }); d.close(); await done(); modal(`Pridėta klausimų: ${r.added}`, r.errors.length ? [h('p', 'Praleistos eilutės:'), h('ul', r.errors.map(e => h('li', e)))] : h('p', 'Viskas sėkmingai importuota.')); }, 'primary'));
}

/** Klausimo redaktorius */
function editQ(q0, done, extra = {}) {
  const q = structuredClone(q0), D = q.data || {}; q.data = D;
  const box = h('div.stackv'), dyn = h('div.stackv');
  const optsList = ['single', 'multi', 'poll', 'majority'];
  const rowsUi = (arr, draw, make, max, addText) => h('div.stackv', arr.map((_, i) => h('div.row.nowrap', make(i), b('✕', () => { arr.splice(i, 1); draw(); }, 'sm', { 'aria-label': 'Pašalinti' }))), arr.length < max && b(addText, () => { arr.push(Array.isArray(arr[0]) ? ['', ''] : ''); draw(); }));
  const draw = () => {
    let ui = [];
    if (optsList.includes(q.type)) {
      D.options ??= ['', '', ...(['wyr'].includes(q.kind) ? [] : ['', ''])].slice(0, q.kind === 'twotruths' ? 3 : 4); D.correct ??= q.type === 'single' ? [0] : [];
      const hasOk = q.type === 'single' || q.type === 'multi';
      ui = [hasOk && check('Gali būti keli teisingi', q.type === 'multi', v => { q.type = v ? 'multi' : 'single'; if (!v) D.correct = D.correct.slice(0, 1); draw(); }),
        h('b', hasOk ? 'Atsakymai (pažymėk teisingą)' : q.type === 'majority' ? 'Variantai (teisingas – populiariausias)' : 'Variantai'),
        h('div.stackv', D.options.map((t, i) => {
          const mark = hasOk && h('input', { type: q.type === 'single' ? 'radio' : 'checkbox', name: 'ok', 'aria-label': 'Teisingas', onchange: e => { if (q.type === 'single') D.correct = [i]; else D.correct = e.target.checked ? [...D.correct, i] : D.correct.filter(x => x !== i); } });
          if (mark) mark.checked = D.correct.includes(i);
          return h('div.row.nowrap', mark, input(t, { maxlength: 120, placeholder: `Variantas ${i + 1}`, 'aria-label': `Variantas ${i + 1}`, oninput: e => { D.options[i] = e.target.value; } }), D.options.length > 2 && b('✕', () => { D.options.splice(i, 1); D.correct = D.correct.filter(x => x !== i).map(x => x > i ? x - 1 : x); draw(); }, 'sm', { 'aria-label': 'Pašalinti' }));
        }), D.options.length < 8 && b('+ Variantas', () => { D.options.push(''); draw(); }))];
    } else if (q.type === 'tf') { D.correct ??= [0]; ui = [field('Teiginys yra', select(D.correct[0], [[0, 'Tiesa'], [1, 'Melas']], { onchange: e => { D.correct = [+e.target.value]; } }))]; }
    else if (q.type === 'number') ui = [h('div.grid', [['answer', 'Teisingas skaičius'], ['unit', 'Vienetai (pvz., kg)'], ['min', 'Mažiausias (slankikliui)'], ['max', 'Didžiausias (slankikliui)'], ['tolerance', 'Nuokrypis, nuo kurio 0 taškų']].map(([k, l]) => field(l, input(D[k] || (k === 'answer' || k === 'min' ? D[k] : ''), { required: k === 'answer', inputmode: k === 'unit' ? 'text' : 'decimal', oninput: e => { D[k] = e.target.value; } }))))];
    else if (q.type === 'order') { D.items ??= ['', '', '', '']; ui = [h('b', 'Įrašyk teisinga tvarka'), rowsUi(D.items, draw, i => input(D.items[i], { maxlength: 120, placeholder: `${i + 1}.`, 'aria-label': `${i + 1} elementas`, oninput: e => { D.items[i] = e.target.value; } }), 8, '+ Elementas')]; }
    else if (q.type === 'pairs') { D.pairs ??= [['', ''], ['', ''], ['', '']]; ui = [h('b', 'Poros'), rowsUi(D.pairs, draw, i => [0, 1].map(s => input(D.pairs[i][s], { maxlength: 80, 'aria-label': `${i + 1} pora`, oninput: e => { D.pairs[i][s] = e.target.value; } })), 6, '+ Pora')]; }
    else if (q.type === 'text') ui = [field('Tinkami atsakymai (kiekvienas naujoje eilutėje)', area((D.accept || []).join('\n'), { rows: 4, oninput: e => { D.accept = e.target.value.split('\n'); } }), 'Pirmas rodomas kaip teisingas. Didžiosios raidės, lietuviški ženklai ir viena rašybos klaida nesvarbu.')];
    else if (q.type === 'scale') ui = [h('div.grid', field('1 reiškia', input(D.min_label, { maxlength: 40, oninput: e => { D.min_label = e.target.value; } })), field('5 reiškia', input(D.max_label, { maxlength: 40, oninput: e => { D.max_label = e.target.value; } })))];
    else if (q.type === 'mostlikely') ui = [h('p.muted', 'Variantai – visi žaidėjai. Įsirašo automatiškai.')];
    else if (q.type === 'whowrote') { const l = QS.filter(x => x.type === 'open'); ui = [field('Iš kurio laisvo atsakymo klausimo imti atsakymą', select(D.source_id || 0, [[0, 'Bet kurio ankstesnio'], ...l.map(x => [x.id, x.text])], { onchange: e => { D.source_id = +e.target.value; } }), 'Prieš šį klausimą kvize turi būti „Laisvas atsakymas“. Jei atsakymų nebus, klausimas bus praleistas.')]; }
    dyn.replaceChildren(...ui.flat(9).filter(Boolean));
  };
  const file = (key, accept, label) => {
    const wrap = h('div.f');
    const paint = () => wrap.replaceChildren(h('span', label), q[key] ? h('div.row', key === 'image' ? h('img.thumb', { src: media(q[key]), alt: '' }) : h('audio', { src: media(q[key]), controls: true }), b('Pašalinti', () => { q[key] = ''; paint(); }, 'sm')) : h('input', { type: 'file', accept, 'aria-label': label, onchange: act(async e => {
      const inp = e.target; let f = inp.files[0]; if (!f) return;
      if (key === 'image') f = await shrink(f);
      const fd = new FormData(); fd.append('file', f, f.name || 'image.jpg'); toast('Įkeliama…');
      const r = await api('a_upload', fd, 120000);
      if (r.kind !== key) throw new Error('Netinkamas failo tipas'); q[key] = r.file; paint(); toast('Įkelta');
    }) }));
    paint(); return wrap;
  };
  draw();
  const bind = (k, f = x => x) => ({ oninput: e => { q[k] = f(e.target.value); } });
  box.append(field('Klausimas', area(q.text, { maxlength: 500, required: true, ...bind('text') })), field('Didelis emoji (nebūtina)', input(q.emoji, { maxlength: 60, ...bind('emoji') })), dyn);
  const media1 = h('details', { open: !!(q.image || q.audio || ['image', 'reveal', 'song'].includes(q.kind)) }, h('summary', 'Nuotrauka ir garsas'), file('image', 'image/*', 'Nuotrauka'), check('Nuotrauka pamažu ryškėja', q.image_blur, v => { q.image_blur = v; }), file('audio', '.mp3,.m4a,.aac,.wav,audio/*', 'Garso įrašas (gros kompiuteris)'));
  const more = h('details', { open: !!(q.time_sec || q.fact || q.hint || q.wager || q.mult !== 1) }, h('summary', 'Laikas, taškai, faktas'), h('div.grid', field('Laikas sekundėmis', input(q.time_sec, { inputmode: 'numeric', placeholder: A.defaults.time_default, ...bind('time_sec', Number) })), field('Taškai', select(q.mult, [[0, 'Be taškų'], [1, 'Įprasti'], [2, 'Dvigubi ✨'], [3, 'Trigubi ✨✨']], { onchange: e => { q.mult = +e.target.value; } })), field('Kategorija', input(q.category, { maxlength: 60, ...bind('category') }))),
    field('Užuomina (parodysi, kai norėsi)', input(q.hint, { maxlength: 300, ...bind('hint') })), field('Įdomus faktas po atsakymo', area(q.fact, { maxlength: 600, ...bind('fact') })), check('Prieš klausimą – statymas', q.wager, v => { q.wager = v; }, 'Tinka paskutiniam klausimui'));
  const d = modal((q.id ? 'Redaguoti: ' : 'Naujas: ') + typeName(q), h('form.stackv', { onsubmit: act(async () => { if (extra.save) await extra.save(q); else await api('a_question_save', { ...q, quiz_id: q.quiz_id || quizId, ...extra }); d.close(); toast('Išsaugota'); await done(); }) }, box, aiHelp(q, (n, note) => { d.close(); editQ(n, done, extra); toast(note || 'Pataisyta. Peržiūrėk ir išsaugok.'); }), media1, more, h('div.row.sticky', h('button.b.primary', 'Išsaugoti'), b('👁 Peržiūra', () => preview(q)))));
}
/** Nuotrauka sumažinama telefone / kompiuteryje, kad žaidime užsikrautų akimirksniu. */
async function shrink(f) {
  if (f.type === 'image/gif') return f;
  try {
    const img = await createImageBitmap(f), k = Math.min(1, 1600 / Math.max(img.width, img.height));
    const c = h('canvas', { width: Math.round(img.width * k), height: Math.round(img.height * k) }), x = c.getContext('2d');
    x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height);
    return await new Promise(r => c.toBlob(o => r(o ? new File([o], 'image.jpg', { type: 'image/jpeg' }) : f), 'image/jpeg', 0.85));
  } catch { return f; }
}
function preview(q) {
  const D = q.data || {}, s = A.defaults, opts = q.type === 'tf' ? ['Tiesa', 'Melas'] : D.options?.filter(Boolean) || D.items?.filter(Boolean) || (q.type === 'mostlikely' || q.type === 'whowrote' ? ['🎅 Žaidėjas 1', '🧝 Žaidėjas 2', '🦌 Žaidėjas 3'] : null);
  const neutral = s.shuffle_options && s.phone_options !== 'symbols';
  const body = h('div.pv', q.emoji && h('div.pe', q.emoji), q.image && h('img', { src: media(q.image), alt: '' }), h('b', q.text || '…'));
  const answers = phone => opts ? h('div.po', { class: phone ? 'one' : '' }, opts.map((t, i) => h('div', { style: phone || !neutral ? `background:${['#c92f3c', '#1c7f4e', '#b26a00', '#2468b4', '#7a45b8', '#0d7f86', '#b83278', '#6d5a45'][i % 8]}` : '' }, phone && s.phone_options === 'symbols' ? SYMBOLS[i % 8] : (phone || !neutral ? SYMBOLS[i % 8] + ' ' : '') + t))) : h('p.muted', { number: 'Skaičiaus laukelis', text: 'Teksto laukelis', cloud: 'Žodžio laukelis', open: 'Teksto laukelis', scale: '🥶 🙁 😐 🙂 🤩', pairs: 'Dvi kolonėlės sujungimui' }[q.type]);
  modal('Peržiūra', h('div.pvs', h('div', h('small', 'Ekranas'), h('div.ptv', body, s.screen_options && answers(false))), h('div', h('small', 'Telefonas'), h('div.pph', s.phone_question && h('b', q.text), answers(true)))), h('p.muted', 'Rodoma pagal numatytuosius nustatymus. Tikram bandymui paleisk bandomąjį žaidimą su robotais.'));
}

/* ================= Žaidėjai ================= */
async function playersView(el) {
  const { players } = await api('a_players'); const reload = () => playersView(el);
  const save = async d => { await api('a_player_save', d); await reload(); };
  const body = h('div.plist'); let hidden = true;
  const draw = f => body.replaceChildren(...players.filter(p => p.name.toLowerCase().includes(f.toLowerCase())).map(p => h('div.prow', { class: p.blocked ? 'off' : '' }, h('span.av', p.avatar), h('div.qmain', h('b', p.name, p.admin && ' ⭐'), h('small', `Žaidimų: ${p.games}`, p.last ? ` · matytas ${p.last.slice(0, 16)}` : '', p.admin && ' · administratorius', p.blocked && ' · užblokuotas')), h('code', hidden ? '••••' : p.pin),
    h('div.row.tight', b('PIN', () => pinModal(p, reload), 'sm'), b('Vardas', () => nameModal('Pervadinti', p.name, name => save({ id: p.id, name })), 'sm'), p.id !== A.me.id && [b(p.admin ? 'Atimti admin' : 'Daryti admin', async () => { if (p.admin || await ask(`${p.name} galės matyti visus PIN ir valdyti žaidimą.`, 'Suteikti', false)) await save({ id: p.id, admin: !p.admin }); }, 'sm'), b(p.blocked ? 'Atblokuoti' : 'Blokuoti', () => save({ id: p.id, blocked: !p.blocked }), 'sm'), b('🗑', async () => { if (await ask(`Ištrinti paskyrą „${p.name}“? Senų žaidimų rezultatai liks.`, 'Ištrinti')) { await api('a_player_delete', { id: p.id }); await reload(); } }, 'sm', { 'aria-label': 'Ištrinti' })]))));
  draw('');
  let f = '';
  el.replaceChildren(h('div.row', h('input', { placeholder: 'Ieškoti vardo', 'aria-label': 'Ieškoti vardo', oninput: e => { f = e.target.value; draw(f); } }), b('Rodyti PIN', e => { hidden = !hidden; e.currentTarget && (e.currentTarget.textContent = hidden ? 'Rodyti PIN' : 'Slėpti PIN'); draw(f); }), b('+ Naujas žaidėjas', () => {
    const n = input('', { required: true, maxlength: 20 }), p = input(String(Math.floor(1000 + Math.random() * 9000)), { required: true, maxlength: 4, inputmode: 'numeric' }); let adm = false;
    const d = modal('Naujas žaidėjas', h('form.stackv', { onsubmit: act(async () => { await api('a_player_save', { name: n.value, pin: p.value, admin: adm }); d.close(); await reload(); }) }, field('Vardas', n), field('PIN', p), check('Administratorius', false, v => { adm = v; }), h('button.b.primary', 'Sukurti')));
  }, 'primary')), h('p.muted', `Iš viso: ${players.length}`), body);
}
function pinModal(p, done) {
  const i = input('', { required: true, maxlength: 4, pattern: '[0-9]{4}', inputmode: 'numeric', placeholder: '4 skaitmenys', 'aria-label': 'Naujas PIN' });
  const d = modal('Naujas PIN: ' + p.name, h('form.stackv', { onsubmit: act(async () => { await api('a_player_save', { id: p.id, pin: i.value }); d.close(); toast('PIN pakeistas'); if (done) await done(); else { await refreshInit(); frame(); } }) }, i, h('button.b.primary', 'Išsaugoti')));
}

/* ================= Pasiūlymai, istorija, Slaptas Senelis, nustatymai ================= */
async function suggestView(el) {
  const { items } = await api('a_suggestions');
  let target = quizId;
  const done = async (s, accept) => { await api('a_suggestion', { id: s.id, accept, quiz_id: target }); toast(accept ? 'Pridėta į kvizą' : 'Atmesta'); await suggestView(el); };
  el.replaceChildren(items.length ? h('div.card', field('Priimtus dėti į kvizą', select(target, A.quizzes.map(z => [z.id, z.title]), { onchange: e => { target = +e.target.value; } }))) : h('p.card', 'Naujų pasiūlymų nėra. Žaidėjai klausimus siūlo savo telefone.'),
    ...items.map(s => h('div.card', h('small', `${s.avatar} ${s.name} · ${typeName(s)}`), h('b', s.text), h('ul', s.data.options.map((o, i) => h('li', s.data.correct.includes(i) ? '✅ ' : '', o))), h('div.row', b('Priimti', () => done(s, true), 'primary'), b('Atmesti', () => done(s, false))))));
}
async function historyView(el) {
  const { games, hard } = await api('a_history');
  el.replaceChildren(h('h2', 'Žaidimai'), games.length ? h('div.stackv', games.map(g => h('div.card', h('div.row', h('b', g.title), g.test && h('span.tag', 'bandomasis'), g.phase !== 'finished' && h('span.tag', 'vyksta'), h('small', `${g.date.slice(0, 16)} · žaidėjų: ${g.n}`)), g.top.length > 0 && h('p', g.top.map((p, i) => ['🥇', '🥈', '🥉'][i] + ' ' + p.name + ' ' + num(p.score)).join('   ')),
    h('div.row', b('Rezultatai', () => gameModal(g.id)), h('a.b', { href: `${BASE}api.php?a=a_export_results&id=${g.id}` }, 'CSV'), b('Ištrinti', async () => { if (await ask(`Ištrinti žaidimą „${g.title}“ su visais rezultatais?`, 'Ištrinti')) { await api('a_game_delete', { id: g.id }); await historyView(el); } }, 'ghost'))))) : h('p.card', 'Žaidimų dar nebuvo.'),
  h('h2', 'Sunkiausi klausimai'), hard.length ? h('div.card', hard.map(q => h('div.barline', h('span', q.text), h('b', Math.round(100 * q.ok / q.n) + ' %'), h('small', `vid. ${secs(q.ms)}`)))) : h('p.muted', 'Atsiras po pirmo tikro žaidimo.'));
}
async function gameModal(id) {
  const g = await api('a_history_game', { id });
  const res = r => r.options ? r.options.map(o => `${o.ok && r.scored ? '✅ ' : ''}${o.text}: ${o.count}`).join(' · ') : r.scale ? `Vidurkis ${r.avg ?? '–'} (${r.scale.join(' / ')})` : r.texts ? r.texts.map(t => t.text + (t.name ? ` (${t.name})` : '')).join(' · ') : r.words && !r.scored ? r.words.map(w => `${w.text} ×${w.count}`).join(' · ') : r.correct_text;
  modal(g.title, h('h3', 'Vietos'), h('ol', g.board.map(p => h('li', `${p.avatar} ${p.name} – ${pts(p.score)}, teisingų ${p.correct}`))), h('h3', 'Apdovanojimai'), h('ul', g.awards.map(a => h('li', `${a.icon} ${a.title}: ${a.name}`))), h('h3', 'Klausimai'), g.rounds.map(r => h('div.barline', h('span', h('b', r.text), h('small', res(r.res))), h('b', r.res.voided ? 'anuliuotas' : r.res.scored ? `${r.res.ok}/${r.res.n}` : `${r.res.n} ats.`))));
}
async function santaView(el) {
  const [{ players }, s] = await Promise.all([api('a_players'), api('a_santa')]);
  const pick = new Set(s.drawn.length ? s.drawn : players.map(p => p.id));
  el.replaceChildren(h('div.card', h('h2', '🎁 Slaptas Kalėdų Senelis'), h('p.muted', 'Kiekvienas savo telefone pamatys, kam ruošia dovaną, ir to žmogaus norus. Tu porų nematysi.'), s.drawn.length > 0 && h('p', `✅ Ištraukta ${s.at.slice(0, 16)}, dalyvių: ${s.drawn.length}`),
    h('div.chips', players.filter(p => !p.blocked).map(p => check(`${p.avatar} ${p.name}`, pick.has(p.id), v => { v ? pick.add(p.id) : pick.delete(p.id); }))),
    h('div.row', b(s.drawn.length ? 'Traukti iš naujo' : 'Traukti', async () => { if (s.drawn.length && !await ask('Dabartinės poros bus pakeistos naujomis.', 'Traukti iš naujo')) return; await api('a_santa_draw', { ids: [...pick] }); toast('Ištraukta!'); await santaView(el); }, 'primary'), s.drawn.length > 0 && b('Išvalyti', async () => { if (await ask('Visos poros bus panaikintos.', 'Išvalyti')) { await api('a_santa_clear'); await santaView(el); } }))));
}
/** Nustatymų forma – ir numatytiesiems, ir gyvam žaidimui. */
function settingsForm(vals, onchange) {
  const groups = {};
  for (const s of A.settings_def) (groups[s.group] ??= []).push(s);
  return Object.entries(groups).map(([g, l]) => h('details.card', { 'data-g': g }, h('summary', g), h('div.stackv', l.map(s => {
    const set = v => onchange(s.key, v);
    if (s.type === 'bool') return check(s.label, vals[s.key], async (v, el) => { try { await set(v); } catch (e) { el.checked = !v; toast(e.message, true); } }, s.hint);
    const save = act(e => set(s.type === 'number' ? +e.currentTarget.value : e.currentTarget.value));
    return field(s.label, s.type === 'select' ? select(vals[s.key], Object.entries(s.opt), { onchange: save }) : input(vals[s.key], s.type === 'number' ? { type: 'number', min: s.opt[0], max: s.opt[1], onchange: save } : { onchange: save }), s.hint);
  }))));
}
function settingsView(el) {
  const t = input(A.site.title, { maxlength: 60 });
  const saveSite = d => api('a_settings_save', d).then(() => toast('Išsaugota'));
  el.replaceChildren(h('div.card', h('h2', 'Svetainė'), field('Pavadinimas', t, 'Rodomas visur: skirtuke, telefone, ekrane.'), b('Išsaugoti pavadinimą', async () => { await saveSite({ title: t.value }); await refreshInit(); frame(); }, 'primary'), check('Leisti kurti naujas paskyras', A.site.allow_register, v => saveSite({ allow_register: v })), check('Leisti žaidėjams siūlyti klausimus', A.site.allow_suggest, v => saveSite({ allow_suggest: v }))),
    h('h2', 'Numatytieji žaidimo nustatymai'), h('p.muted', 'Galioja naujiems žaidimams. Vykstančio žaidimo nustatymus keisk skiltyje „Žaidimas“.'), ...settingsForm(A.defaults, async (k, v) => { await saveSite({ defaults: { [k]: v } }); A.defaults[k] = v; }));
}
const VIEWS = { ai: el => aiView(el), live: el => LiveCtl.view(el), quiz: quizView, players: playersView, suggest: suggestView, history: historyView, santa: santaView, settings: settingsView };
