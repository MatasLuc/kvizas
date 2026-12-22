'use strict';
/* Garsai sintezuojami naršyklėje – jokių failų ir autorių teisių. Melodijos liaudiškos arba seniai laisvos. */
const Sound = {
  ctx: null, out: null, set: { sound: true, music: true, volume: 60 }, playing: null, timer: null,
  unlock() {
    if (!this.ctx) { this.ctx = new (window.AudioContext || window.webkitAudioContext)(); this.out = this.ctx.createGain(); this.out.connect(this.ctx.destination); }
    this.ctx.resume(); this.apply(this.set);
    // Naršyklė garsą kartais pristabdo pati (pvz., persijungus televizoriui) – pažadiname.
    if (!this.guard) { const up = () => { if (this.ctx.state !== 'running') this.ctx.resume().catch(() => {}); }; this.guard = setInterval(up, 2000); document.addEventListener('click', up); }
  },
  apply(s) { this.set = { ...this.set, ...s }; if (this.out) this.out.gain.value = this.set.volume / 100 * 0.7; if (!this.set.music) this.stop(); },
  tone(f, t = 0, len = 0.3, vol = 0.3, type = 'triangle', to = null, music = false) {
    if (!this.ctx || !(music ? this.set.music : this.set.sound)) return;
    const a = this.ctx.currentTime + t, o = this.ctx.createOscillator(), g = this.ctx.createGain();
    o.type = type; o.frequency.setValueAtTime(f, a); if (to) o.frequency.exponentialRampToValueAtTime(to, a + len);
    g.gain.setValueAtTime(0.0001, a); g.gain.linearRampToValueAtTime(vol, a + 0.012); g.gain.exponentialRampToValueAtTime(0.0001, a + len);
    o.connect(g).connect(this.out); o.start(a); o.stop(a + len + 0.05);
  },
  bell(f, t = 0, vol = 0.22, len = 1.1, music = false) { this.tone(f, t, len, vol, 'sine', null, music); this.tone(f * 2.76, t, len * 0.5, vol * 0.3, 'sine', null, music); this.tone(f * 5.4, t, len * 0.25, vol * 0.12, 'sine', null, music); },
  noise(t = 0, len = 0.1, vol = 0.2, freq = 1000, type = 'bandpass') {
    if (!this.ctx || !this.set.sound) return;
    const a = this.ctx.currentTime + t, n = Math.ceil(this.ctx.sampleRate * len), b = this.ctx.createBuffer(1, n, this.ctx.sampleRate), d = b.getChannelData(0);
    for (let i = 0; i < n; i++) d[i] = (Math.random() * 2 - 1) * (1 - i / n);
    const s = this.ctx.createBufferSource(), f = this.ctx.createBiquadFilter(), g = this.ctx.createGain();
    s.buffer = b; f.type = type; f.frequency.value = freq; g.gain.value = vol; s.connect(f).connect(g).connect(this.out); s.start(a);
  },
  beep() { this.tone(660, 0, 0.12, 0.25); },
  go() { [523, 659, 784, 1047].forEach((f, i) => this.bell(f, i * 0.07)); },
  tick(hot) { this.noise(0, 0.03, hot ? 0.5 : 0.2, hot ? 2400 : 1600); if (hot) this.tone(880, 0, 0.07, 0.14, 'square'); },
  gong() { this.tone(180, 0, 1.6, 0.4, 'sine', 120); this.bell(360, 0, 0.15, 1.6); },
  reveal() { [523, 659, 784, 1047, 1319].forEach((f, i) => this.bell(f, i * 0.09, 0.2)); },
  join() { this.bell(988, 0, 0.12, 0.5); this.bell(1319, 0.08, 0.12, 0.6); },
  drumroll(len = 2.5) { for (let t = 0; t < len; t += 0.055) this.noise(t, 0.06, 0.15 + 0.35 * t / len, 220, 'lowpass'); this.noise(len, 0.9, 0.5, 6000, 'highpass'); },
  fanfare() { [[523, 0], [523, 0.15], [523, 0.3], [698, 0.45], [880, 0.75], [784, 0.95], [880, 1.1], [1047, 1.25]].forEach(([f, t]) => { this.tone(f, t, 0.35, 0.22, 'sawtooth'); this.tone(f / 2, t, 0.35, 0.16); }); },
  bells() { for (let i = 0; i < 16; i++) { this.noise(i * 0.15, 0.1, 0.25, 7500); this.bell(2093 + (i % 2) * 260, i * 0.15, 0.06, 0.3); } },
  applause() { for (let i = 0; i < 170; i++) this.noise(Math.random() * 3.2, 0.03, 0.1 + Math.random() * 0.25, 900 + Math.random() * 1500); },
  buzzer() { this.tone(140, 0, 0.9, 0.35, 'sawtooth', 110); this.tone(147, 0, 0.9, 0.3, 'square', 113); },
  santa() { this.bells(); [220, 196, 175].forEach((f, i) => this.tone(f, 0.5 + i * 0.42, 0.34, 0.4, 'sawtooth', f * 0.75)); },
  tada() { [[392, 0, 0.14], [392, 0.16, 0.14], [523, 0.32, 0.9], [659, 0.32, 0.9], [784, 0.32, 0.9]].forEach(([f, t, l]) => this.tone(f, t, l, 0.2, 'sawtooth')); },
  sad() { [[294, 0], [277, 0.4], [262, 0.8]].forEach(([f, t]) => this.tone(f, t, 0.36, 0.25, 'sawtooth')); for (let i = 0; i < 6; i++) this.tone(i % 2 ? 240 : 250, 1.2 + i * 0.16, 0.2, 0.25, 'sawtooth', i % 2 ? 230 : 236); },
  crickets() { for (let k = 0; k < 6; k++) for (let i = 0; i < 4; i++) this.tone(4300 + (k % 2) * 250, k * 0.65 + i * 0.06, 0.045, 0.09, 'sine'); },
  suspense() { for (let i = 0; i < 14; i++) { const t = i * (0.42 - i * 0.018); this.tone(i % 2 ? 87 : 82, t, 0.22, 0.45, 'sawtooth'); } this.tone(110, 0, 3.6, 0.12, 'triangle', 330); },
  magic() { for (let i = 0; i < 14; i++) this.bell(1047 * 2 ** ([0, 2, 4, 7, 9][i % 5] / 12 + Math.floor(i / 5)), i * 0.06, 0.1, 0.7); },
  boing() { this.tone(160, 0, 0.18, 0.4, 'sine', 620); this.tone(620, 0.18, 0.5, 0.35, 'sine', 180); },
  whistle() { this.tone(900, 0, 0.35, 0.22, 'sine', 2100); this.tone(900, 0.5, 0.3, 0.22, 'sine', 1800); this.tone(1800, 0.8, 0.45, 0.22, 'sine', 750); },
  cuckoo() { for (let i = 0; i < 3; i++) { this.tone(784, i * 1.1, 0.3, 0.3, 'sine'); this.tone(622, i * 1.1 + 0.38, 0.45, 0.3, 'sine'); } },
  firework() { this.tone(400, 0, 0.25, 0.06, 'sine', 1400); this.noise(0.2, 0.7, 0.45, 300, 'lowpass'); this.noise(0.3, 0.6, 0.12, 5000, 'highpass'); },
  splat() { this.noise(0, 0.14, 0.5, 700, 'lowpass'); }, shutter() { this.noise(0, 0.05, 0.6, 3500); this.noise(0.12, 0.08, 0.5, 2200); },
  meow() { this.tone(520, 0.1, 0.25, 0.16, 'sawtooth', 880); this.tone(880, 0.34, 0.45, 0.16, 'sawtooth', 430); },
  disco() { for (let i = 0; i < 28; i++) { const t = i * 0.26; if (i % 2 === 0) this.tone(130, t, 0.16, 0.5, 'sine', 45); else this.noise(t, 0.07, 0.25, 7000, 'highpass'); this.tone([110, 110, 131, 147][Math.floor(i / 4) % 4] * (i % 2 ? 2 : 1), t, 0.18, 0.16, 'square'); } },
  // [pustonis nuo do, trukmė ketvirčiais]
  songs: [
    { bpm: 180, n: '4 1,4 1,4 2,4 1,4 1,4 2,4 1,7 1,0 1.5,2 .5,4 4,5 1,5 1,5 1.5,5 .5,5 1,4 1,4 1,4 .5,4 .5,4 1,2 1,2 1,4 1,2 2,7 2,4 1,4 1,4 2,4 1,4 1,4 2,4 1,7 1,0 1.5,2 .5,4 4,5 1,5 1,5 1.5,5 .5,5 1,4 1,4 1,4 .5,4 .5,7 1,7 1,5 1,2 1,0 4' },
    { bpm: 150, n: '-5 1,0 1,0 .5,2 .5,0 .5,-1 .5,-3 1,-3 1,-3 1,2 1,2 .5,4 .5,2 .5,0 .5,-1 1,-5 1,-5 1,4 1,4 .5,5 .5,4 .5,2 .5,0 1,-3 1,-5 .5,-5 .5,-3 1,2 1,-1 1,0 3' },
    { bpm: 170, n: '7 1.5,5 .5,4 1,2 1,0 1,2 1,4 1,0 1,2 .5,4 .5,5 .5,2 .5,4 1.5,2 .5,0 1,-1 1,0 2,7 1.5,5 .5,4 1,2 1,0 1,2 1,4 1,0 1,2 .5,4 .5,5 .5,2 .5,4 1.5,2 .5,0 1,-1 1,0 2' },
    { bpm: 96, n: '7 1.5,9 .5,7 1,4 3,7 1.5,9 .5,7 1,4 3,14 2,14 1,11 3,12 2,12 1,7 3,9 2,9 1,12 1.5,11 .5,9 1,7 1.5,9 .5,7 1,4 3,14 2,14 1,17 1.5,14 .5,11 1,12 3,16 3,12 1.5,7 .5,4 1,7 1.5,5 .5,2 1,0 4' },
  ],
  music(name = 'lobby') {
    if (this.playing === name || !this.ctx || !this.set.music) return;
    if (this.ctx.state !== 'running') this.ctx.resume();
    this.stop(); this.playing = name;
    let k = Math.floor(Math.random() * this.songs.length);
    const play = () => {
      if (this.playing !== name) return;
      const s = this.songs[k++ % this.songs.length], q = 60 / s.bpm; let t = 0.1;
      for (const part of s.n.split(',')) {
        const [p, d] = part.split(' ').map(Number), f = 523.25 * 2 ** (p / 12);
        this.bell(f, t, 0.13, 0.9, true); this.tone(f / 2, t, d * q * 0.95, 0.05, 'triangle', null, true); t += d * q;
      }
      this.timer = setTimeout(play, (t + 1.5) * 1000);
    };
    play();
  },
  stop() {
    if (!this.playing) return;
    this.playing = null; clearTimeout(this.timer);
    // Jau suplanuotas natas nutildome pakeisdami išėjimą.
    const old = this.out; old.gain.setTargetAtTime(0, this.ctx.currentTime, 0.15); setTimeout(() => old.disconnect(), 900);
    this.out = this.ctx.createGain(); this.out.gain.value = this.set.volume / 100 * 0.7; this.out.connect(this.ctx.destination);
  },
};
