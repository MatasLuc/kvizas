'use strict';
/* Bendros priemonės telefonui, ekranui ir admin pultui. */
const BASE = window.KAL.base;
const SYMBOLS = ['🎄', '⭐', '🔔', '🎁', '❄️', '🕯️', '🧦', '🍪'];
const TYPE_NAMES = {
  single: 'Vienas teisingas', multi: 'Keli teisingi', tf: 'Tiesa ar melas', number: 'Spėk skaičių', order: 'Išdėstyk eilės tvarka',
  pairs: 'Sujunk poras', text: 'Įrašyk atsakymą', majority: 'Atspėk daugumą', whowrote: 'Kas tai parašė?', poll: 'Apklausa',
  scale: 'Įvertink nuo 1 iki 5', mostlikely: 'Kas greičiausiai…?', cloud: 'Žodžių debesis', open: 'Laisvas atsakymas',
  image: 'Nuotraukos klausimas', reveal: 'Ryškėjanti nuotrauka', song: 'Atspėk dainą', emoji: 'Atspėk iš emoji', odd: 'Kuris nereikalingas?',
  twotruths: 'Dvi tiesos ir melas', wyr: 'Ką rinktumeisi?', knowme: 'Kaip gerai pažįsti…?',
};
const typeName = q => TYPE_NAMES[q.kind] || TYPE_NAMES[q.type] || '';

/** Sukuria elementą. Tekstas visada įterpiamas saugiai, be HTML. */
function h(tag, attrs, ...kids) {
  const [name, ...cls] = tag.split('.');
  const el = document.createElement(name || 'div');
  if (cls.length) el.className = cls.join(' ');
  if (attrs && (typeof attrs !== 'object' || attrs instanceof Node || Array.isArray(attrs))) { kids.unshift(attrs); attrs = null; }
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v == null || v === false) continue;
    if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
    else if (k === 'class') el.className += ' ' + v;
    else if (k === 'style') el.style.cssText = v;
    else if (k === 'value') el.value = v;
    else el.setAttribute(k, v === true ? '' : v);
  }
  for (const c of kids.flat(9)) if (c != null && c !== false) el.append(c instanceof Node ? c : String(c));
  return el;
}
const $app = document.getElementById('app');
const show = (...kids) => $app.replaceChildren(...kids.flat(9).filter(Boolean));
const num = n => Math.round(n).toLocaleString('lt-LT');
const secs = ms => (ms / 1000).toFixed(1).replace('.', ',') + ' s';
const signed = n => (n > 0 ? '+' : '') + num(n);
/** Lietuviška daugiskaita: plural(5, 'taškas', 'taškai', 'taškų') */
const plural = (n, a, b, c) => { const x = Math.abs(n) % 100, y = x % 10; return (x > 10 && x < 20) || y === 0 ? c : y === 1 ? a : b; };
const pts = n => num(n) + ' ' + plural(n, 'taškas', 'taškai', 'taškų');
const media = f => BASE + 'uploads/' + encodeURIComponent(f);
/** Tas pats failas per PHP – jei serveris jo neatiduoda tiesiogiai. */
const media2 = f => BASE + 'api.php?a=media&f=' + encodeURIComponent(f);
/** Nuotrauka, kuri nepavykus pati bandoma krauti iš naujo; kol nepavyksta, vietoj jos rodomas užrašas. */
function pic(file, attrs = {}, src = media(file), ready) {
  let n = 0, note = null;
  return h('img.qimg', { alt: '', ...attrs, src,
    onload: e => { note?.remove(); note = null; e.target.hidden = false; ready?.(); },
    onerror: e => {
      const i = e.target; i.hidden = true;
      if (!note && i.parentNode) i.after(note = h('p.sub.muted', '🖼️ Nuotrauka dar kraunama…'));
      if (n++ < 12) setTimeout(() => { if (i.isConnected || n < 2) i.src = n % 2 ? media2(file) : media(file) + '?r=' + Date.now(); }, Math.min(3000, 400 * n));
      else if (note) note.textContent = '🖼️ Nuotraukos parodyti nepavyko';
    } });
}
const sleep = ms => new Promise(r => setTimeout(r, ms));

class ApiError extends Error { constructor(m, status) { super(m); this.status = status; } }
async function api(action, data = {}, timeout = 8000) {
  const ctl = new AbortController(), t = setTimeout(() => ctl.abort(), timeout);
  let res, body;
  try {
    const form = data instanceof FormData;
    res = await fetch(BASE + 'api.php?a=' + action, { method: 'POST', credentials: 'same-origin', keepalive: action === 'answer', signal: ctl.signal, headers: form ? { 'X-Kal': '1' } : { 'X-Kal': '1', 'Content-Type': 'application/json' }, body: form ? data : JSON.stringify(data) });
    body = await res.json();
  } catch { throw new ApiError('Nėra ryšio su serveriu. Bandyk dar kartą.', 0); }
  finally { clearTimeout(t); }
  if (!res.ok) throw new ApiError(body.error || 'Klaida', res.status);
  return body;
}
function toast(msg, bad = false) {
  document.querySelector('.toast')?.remove();
  const t = h('div.toast', { class: bad ? 'bad' : '', role: 'status' }, msg);
  // Atidarytas dialogas uždengtų pranešimą, todėl dedame į jį.
  ([...document.querySelectorAll('dialog[open]')].pop() || document.body).append(t);
  setTimeout(() => t.remove(), 3500);
}
/** Mygtuko veiksmas: apsaugo nuo dvigubo paspaudimo ir parodo klaidą. */
function act(fn) {
  return async e => {
    e?.preventDefault?.();
    const b = e?.submitter || e?.currentTarget;
    if (b?.dataset?.busy) return;
    if (b?.dataset) b.dataset.busy = '1';
    try { await fn(e); } catch (x) { if (!(x instanceof ApiError)) console.error(x); toast(x.message, true); } finally { if (b?.dataset) delete b.dataset.busy; }
  };
}

/* ---------- Bendras laikrodis ---------- */
const Clock = {
  offset: 0, rtt: Infinity, at: 0,
  now() { return Date.now() + this.offset; },
  async sample() {
    const t0 = performance.now(), d0 = Date.now();
    const r = await fetch(BASE + 'api.php?a=time&' + t0, { cache: 'no-store' });
    const { now } = await r.json(), rtt = performance.now() - t0;
    // Tiksliausias – greičiausiai grįžęs matavimas; senas po minutės praranda pirmenybę.
    if (rtt <= this.rtt || Date.now() - this.at > 60000) { this.offset = now + rtt / 2 - (d0 + rtt); this.rtt = rtt; this.at = Date.now(); }
  },
  async sync(n = 5) { for (let i = 0; i < n; i++) { try { await this.sample(); } catch { /* bandysime vėliau */ } await sleep(60); } },
  reset() { this.rtt = Infinity; return this.sync(4); },
};
setInterval(() => { if (!document.hidden) Clock.sample().catch(() => {}); }, 20000);

/* ---------- Gyvas ryšys: tikrinama maža būsenos byla, pilna būsena imama tik pasikeitus ---------- */
class Live {
  constructor(code, load, jitter = 0) {
    Object.assign(this, { code, load, jitter, v: 0, due: null, fails: 0, php: false, busy: false, again: false, alive: true, tickAt: 0, rtt: [], seed: Math.random() * jitter });
    this.wake = () => { if (!document.hidden && this.alive) { Clock.reset(); this.refresh(); } };
    document.addEventListener('visibilitychange', this.wake);
    window.addEventListener('online', this.wake);
    this.refresh(); this.loop();
  }
  stop() { this.alive = false; document.removeEventListener('visibilitychange', this.wake); window.removeEventListener('online', this.wake); }
  /** Tipinis (medianinis) pastarųjų patikrinimų laikas; nepavykęs skaičiuojamas kaip labai lėtas. */
  get lag() { return [...this.rtt].sort((a, z) => a - z)[this.rtt.length >> 1] ?? null; }
  async pulse() {
    const ctl = new AbortController(), t = setTimeout(() => ctl.abort(), 5000);
    try {
      const url = this.php ? `${BASE}api.php?a=pulse&c=${this.code}&${Date.now()}` : `${BASE}runtime/${this.code}.json?${Date.now()}`;
      const r = await fetch(url, { cache: 'no-store', signal: ctl.signal });
      if (!r.ok) { if (!this.php) this.php = true; throw new Error('pulse ' + r.status); }
      return await r.json();
    } finally { clearTimeout(t); }
  }
  async loop() {
    while (this.alive) {
      const t0 = performance.now(), seen = !document.hidden;
      const mark = ms => { if (seen && !document.hidden) this.rtt = [...this.rtt.slice(-8), Math.round(ms)]; };
      try {
        const p = await this.pulse();
        mark(performance.now() - t0);
        if (this.fails >= 2) { net(true); this.refresh(); }
        this.fails = 0; this.due = p.due;
        if (p.v > this.v) this.refresh();
        // Laikas baigėsi, o būsena dar sena – paprašome serverio pereiti toliau.
        else if (p.due && Clock.now() > p.due + this.seed && Date.now() - this.tickAt > 1200) { this.tickAt = Date.now(); api('tick', { code: this.code }).catch(() => {}); }
      } catch { mark(5000); if (++this.fails === 2) net(false); }
      await sleep(document.hidden ? 2500 : 650 + Math.random() * 100);
    }
  }
  async refresh() {
    if (this.busy) { this.again = true; return; }
    this.busy = true;
    try {
      do {
        this.again = false;
        const s = await this.load();
        if (s && s.v >= this.v && this.alive) { this.v = s.v; this.onstate(s); }
      } while (this.again && this.alive);
    } catch (e) { if (this.alive) this.onerror?.(e); }
    finally { this.busy = false; }
  }
  onstate() {}
}
function net(ok) { document.getElementById('net').hidden = ok; }

/* ---------- Sniegas ---------- */
const Snow = {
  on: false, flakes: [], boost: 0,
  start() {
    const c = document.getElementById('snow');
    if (!c || this.on || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    this.on = true; c.hidden = false;
    const x = c.getContext('2d'), color = () => getComputedStyle(document.documentElement).getPropertyValue('--flake') || '#fff';
    let fill = color(); addEventListener('kal-theme', () => { fill = color(); });
    const size = () => { c.width = innerWidth; c.height = innerHeight; };
    size(); addEventListener('resize', size);
    const make = top => ({ x: Math.random() * c.width, y: top ? -10 : Math.random() * c.height, r: 0.8 + Math.random() * 2.4, big: Math.random() < 0.14 ? 6 + Math.random() * 6 : 0, s: 0.3 + Math.random() * 0.9, p: Math.random() * 7 });
    const base = Math.min(90, Math.round(innerWidth / 14));
    this.flakes = Array.from({ length: base }, () => make(false));
    let last = 0;
    const draw = t => {
      if (!this.on) { x.clearRect(0, 0, c.width, c.height); return; }
      requestAnimationFrame(draw);
      if (t - last < 30) return;
      last = t;
      const storm = t < this.boost, want = storm ? base * 5 : base;
      if (this.flakes.length < want) this.flakes.push(make(true), make(true), make(true));
      x.clearRect(0, 0, c.width, c.height); x.globalAlpha = 0.75; x.fillStyle = x.strokeStyle = fill; x.lineWidth = 1.3; x.beginPath();
      const stars = [];
      this.flakes = this.flakes.filter(f => {
        f.y += f.s * (storm ? 6 : 1.6); f.x += Math.sin(t / 1600 + f.p) * 0.5 + (storm ? 4 : 0);
        if (f.x > c.width + 5) f.x = -5;
        if (f.y > c.height + 5) { if (this.flakes.length > want) return false; Object.assign(f, make(true)); }
        if (f.big) { stars.push(f); return true; }
        x.moveTo(f.x + f.r, f.y); x.arc(f.x, f.y, f.r, 0, 7); return true;
      });
      x.fill(); x.beginPath();
      // Kelios didesnės šešiakampės snaigės, lėtai besisukančios.
      for (const f of stars) for (let i = 0; i < 3; i++) { const a = t / 3000 + f.p + i * Math.PI / 3, dx = Math.cos(a) * f.big, dy = Math.sin(a) * f.big; x.moveTo(f.x - dx, f.y - dy); x.lineTo(f.x + dx, f.y + dy); }
      x.stroke();
    };
    requestAnimationFrame(draw);
  },
  stop() { this.on = false; },
  storm(ms = 9000) { this.start(); this.boost = performance.now() + ms; },
};
