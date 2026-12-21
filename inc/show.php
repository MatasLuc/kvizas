<?php
if (!defined('KAL')) { http_response_code(404); exit; }

/* Šou pultas: efektai, garsai, pertraukos, užduotys ir bonusai. Pats vaizdas – assets/js/screen-show.js */

/** kodas => [užrašas pulte, grupė] */
const SHOW_FX = [
    'confetti' => ['🎊 Konfeti', 'fx'], 'fireworks' => ['🎆 Fejerverkai', 'fx'], 'santa' => ['🛷 Senelis', 'fx'], 'snowstorm' => ['🌨 Pūga', 'fx'],
    'snowballs' => ['⛄ Sniego mūšis', 'fx'], 'gifts' => ['🎁 Dovanų lietus', 'fx'], 'mandarins' => ['🍊 Mandarinai', 'fx'], 'hearts' => ['❤️ Širdelės', 'fx'],
    'aurora' => ['🌌 Pašvaistė', 'fx'], 'disco' => ['🪩 Disko', 'fx'], 'cat' => ['🐈 Katė', 'fx'], 'photo' => ['📸 3, 2, 1, foto!', 'fx'],
    'bells' => ['🔔 Varpeliai', 'snd'], 'drumroll' => ['🥁 Būgnai', 'snd'], 'applause' => ['👏 Plojimai', 'snd'], 'buzzer' => ['📯 Pypt!', 'snd'],
    'tada' => ['🎺 Ta-dam!', 'snd'], 'sad' => ['😢 Liūdnas trombonas', 'snd'], 'crickets' => ['🦗 Svirpliai', 'snd'], 'suspense' => ['😱 Įtampa', 'snd'],
    'magic' => ['✨ Stebuklas', 'snd'], 'boing' => ['🤪 Boing', 'snd'], 'whistle' => ['😗 Švilpukas', 'snd'], 'cuckoo' => ['🐦 Gegutė', 'snd'],
    'song' => ['', ''],
];
/** kodas => [ženklas, pavadinimas, užrašas ekrane, minutės (0 – be laiko)] */
const SHOW_BREAKS = [
    'rest' => ['☕', 'Pertrauka', 'Pertrauka! Metas mandarinams 🍊', 5],
    'food' => ['🍽️', 'Vaišės', 'Metas vaišėms! Mišrainė pati savęs nesuvalgys', 15],
    'photo' => ['📸', 'Bendra nuotrauka', 'Visi prie eglutės! Darome bendrą nuotrauką', 0],
    'dance' => ['💃', 'Šokiai', 'Šokių pertrauka! Kojinės šiandien slysta geriausiai', 3],
    'gifts' => ['🎁', 'Dovanos', 'Metas dovanoms! Kas čia šnara maišelyje?', 10],
    'air' => ['❄️', 'Grynas oras', 'Einam įkvėpti žiemos! Kepures pasiimam visi', 5],
    'move' => ['🤸', 'Mankšta', 'Kalėdinė mankšta', 2],
    'charge' => ['🔋', 'Pakraunam telefonus', 'Pakraukime telefonus ir save', 5],
    'tech' => ['🔧', 'Tuoj grįšime', 'Nykštukai kažką suka. Tuoj grįšime!', 0],
];
const SHOW_TASKS = [
    'Pasakykite kaimynui iš dešinės nuoširdų komplimentą',
    'Visi kartu kuo garsiau: „Su šventom Kalėdom!“',
    'Visi atsistokite ir apsisukite aplink savo kėdę',
    'Kas ilgiausiai išbus nenusišypsojęs?',
    'Parodykite geriausią savo Kalėdų Senelio juoką',
    'Pasikeiskite vietomis su žmogumi priešais',
    'Visi padarykite kalėdinę asmenukę su kaimynu',
    'Prisiminkite geriausią vaikystės Kalėdų dovaną ir papasakokite kaimynui',
    'Kas pirmas atneš mandariną?',
    'Pavaizduokite elnią, kuris pavėlavo į darbą',
    'Pavaizduokite katę, kuri pirmą kartą pamatė eglutę',
    'Be žodžių parodykite savo mėgstamiausią Kūčių patiekalą',
    'Pasakykite „šešios žąsys su šešiais žąsyčiais“ tris kartus iš eilės',
    'Padainuokite vieną bet kurios kalėdinės dainos eilutę',
    'Pagirkite šventės šeimininkus taip, kad jie nuraustų',
    'Išvardykite penkis elnius arba penkis lietuviškus miestus per 10 sekundžių',
    'Pasakykite tostą arbatos puodeliui',
    'Parodykite, kaip atrodote, kai dovanų gaunate trečias kojines',
    'Suplokite „Jingle Bells“ ritmą, o kiti tegul prisijungia',
    'Palinkėkite visiems vieno dalyko kitiems metams',
];

function show_catalog(): array {
    return ['fx' => array_map(fn($k, $x) => [$k, ...$x], array_keys(SHOW_FX), SHOW_FX), 'breaks' => array_map(fn($k, $x) => [$k, ...$x], array_keys(SHOW_BREAKS), SHOW_BREAKS), 'tasks' => SHOW_TASKS];
}
function show_fx(array &$g, string $kind, array $more = []): void {
    $g['fx'] = ['id' => bin2hex(random_bytes(4)), 'kind' => $kind, 'at' => now_ms()] + $more;
    // Automatiniame režime palaukiame, kol visi pamatys.
    if ($more && $g['phase_ends'] && !$g['paused_at']) $g['phase_ends'] = max($g['phase_ends'], now_ms() + 10000);
}
/** Tęsia sustabdytą žaidimą; viena papildoma sekundė, kad visi telefonai spėtų tai pamatyti. */
function game_resume(array &$g): void {
    if (!$g['paused_at']) return;
    $shift = now_ms() - $g['paused_at'] + 1000;
    if ($g['phase'] === 'question') q('UPDATE kal_rounds SET starts_at=starts_at+?, ends_at=ends_at+? WHERE id=?', [$shift, $shift, $g['round_id']]);
    if ($g['phase_ends']) $g['phase_ends'] += $shift;
    $g['paused_at'] = null;
}
function is_break(array $g): bool { return ($g['overlay']['type'] ?? '') === 'break'; }
/** Pertrauka pati sustabdo žaidimą, o pasibaigusi – paleidžia, jei sustabdė ji. */
function break_start(array &$g, ?array $r, array $o): void {
    if (is_break($g)) $held = !empty($g['overlay']['held']);
    else {
        $can = $g['phase'] === 'question' ? $r && now_ms() <= $r['ends_at'] : (bool)$g['phase_ends'];
        if ($held = $can && !$g['paused_at']) $g['paused_at'] = now_ms();
    }
    $g['overlay'] = ['type' => 'break', 'held' => $held] + $o;
}
function break_end(array &$g): void {
    if (!is_break($g)) return;
    $held = !empty($g['overlay']['held']);
    $g['overlay'] = [];
    if ($held) game_resume($g);
}
function minutes_end(mixed $min): ?int { $m = is_numeric($min) ? max(0, min(120, (float)$min)) : 0; return $m > 0 ? now_ms() + (int)($m * 60000) : null; }

/** Kam skiriami bonusai: grąžina [žaidėjų id, užrašas ekrane, ar rodyti vardus]. */
function bonus_targets(array $g, ?array $r, string $who, int $team): array {
    $ps = participants($g['id']);
    $ids = fn(array $l) => array_values(array_map(fn($p) => $p['id'], $l));
    if (in_array($who, ['fastest', 'right', 'wrong'], true)) {
        if (!$r || $g['phase'] !== 'reveal' || !$r['snap']['scored'] || $r['voided']) fail('Šis bonusas galimas, kai rodomas klausimo su taškais atsakymas.');
        $ok = array_column(rows('SELECT participant_id id FROM kal_answers WHERE round_id=? AND is_correct=1 ORDER BY elapsed_ms, id', [$r['id']]), 'id');
        $right = array_values(array_intersect($ok, $ids($ps)));
        return match ($who) {
            'fastest' => [array_slice($right, 0, 1), 'Greičiausias pirštas', true],
            'right' => [$right, 'Teisingai atsakiusiems', true],
            'wrong' => [array_values(array_diff($ids($ps), $right)), 'Paguodos prizas neatspėjusiems', false],
        };
    }
    switch ($who) {
        case 'all': return [$ids($ps), 'Dovana visiems!', false];
        case 'lucky': return [$ps ? [$ps[array_rand($ps)]['id']] : [], 'Laimės ratas', true];
        case 'last':
            usort($ps, fn($a, $b) => $a['score'] <=> $b['score']);
            return [$ids(array_slice($ps, 0, min(3, max(1, intdiv(count($ps), 2))))), 'Kalėdų stebuklas atsiliekantiems', false];
        case 'streak': return [$ids(array_filter($ps, fn($p) => $p['streak'] >= 3)), 'Karštos serijos: 3 ir daugiau iš eilės', true];
        case 'team':
            $t = team_list($g['settings'])[$team] ?? null;
            if (!$g['settings']['teams'] || $t === null) fail('Pasirink komandą.');
            return [$ids(array_filter($ps, fn($p) => (int)$p['team'] === $team && $p['team'] !== null)), "Komanda „{$t}“", false];
    }
    fail('Nežinomas bonusas.');
}
/** Veiksmai iš šou kortelės. Grąžina null, jei veiksmas ne iš čia. */
function show_do(array &$g, ?array $r, string $act, mixed $v): ?bool {
    $a = is_array($v) ? $v : [];
    $busy = $g['phase'] === 'question' && !is_break($g);
    switch ($act) {
        case 'fx':
            if (!is_string($v) || !isset(SHOW_FX[$v])) fail('Nežinomas efektas.');
            if ($v === 'photo' && $busy) fail('Palauk, kol baigsis klausimas.');
            show_fx($g, $v); return true;
        case 'break':
            if (!$a && is_break($g)) { break_end($g); return true; }
            $k = is_string($a['kind'] ?? null) && isset(SHOW_BREAKS[$a['kind']]) ? $a['kind'] : 'rest';
            [$icon, , $text, $min] = SHOW_BREAKS[$k];
            break_start($g, $r, ['kind' => $k, 'icon' => $icon, 'text' => clean($a['text'] ?? '', 200) ?: $text, 'ends' => minutes_end($a['min'] ?? $min)]); return true;
        case 'task':
            if ($busy) fail('Palauk, kol baigsis klausimas.');
            $text = clean($a['text'] ?? '', 200) ?: SHOW_TASKS[array_rand(SHOW_TASKS)];
            $o = ['kind' => 'task', 'icon' => '🎯', 'text' => $text, 'ends' => minutes_end($a['min'] ?? 0)];
            if (!empty($a['one'])) {
                $ps = participants($g['id']); if (!$ps) fail('Žaidėjų dar nėra.');
                $p = $ps[array_rand($ps)]; $o['who'] = $p['avatar'] . ' ' . $p['name'];
            }
            break_start($g, $r, $o); return true;
        case 'timer':
            if ($busy) fail('Palauk, kol baigsis klausimas.');
            break_start($g, $r, ['kind' => 'timer', 'icon' => '⏱️', 'text' => clean($a['text'] ?? '', 200) ?: 'Laikas eina!', 'ends' => minutes_end(max(0.1, (float)(is_numeric($a['min'] ?? null) ? $a['min'] : 1)))]); return true;
        case 'break_time':
            if (!is_break($g)) return false;
            $g['overlay']['ends'] = max(now_ms(), $g['overlay']['ends'] ?? 0) + 60000; return true;
        case 'wheel':
            if ($busy) fail('Palauk, kol baigsis klausimas.');
            break_end($g);
            [$ids] = bonus_targets($g, $r, 'lucky', 0);
            if (!$ids) fail('Žaidėjų dar nėra.');
            show_fx($g, 'wheel', ['title' => 'Kam šį kartą teks?', 'ids' => $ids, 'names' => true, 'pts' => 0]); return true;
        case 'gift':
            if (!in_array($g['phase'], ['reveal', 'board'], true)) fail('Bonusus dalink, kai rodomas atsakymas arba lyderių lentelė.');
            $pts = is_numeric($a['pts'] ?? null) ? max(10, min(2000, (int)$a['pts'])) : 100;
            $who = is_string($a['who'] ?? null) ? $a['who'] : '';
            [$ids, $title, $names] = bonus_targets($g, $r, $who, is_numeric($a['team'] ?? null) ? (int)$a['team'] : -1);
            if (!$ids) fail('Šįkart nėra kam skirti šio bonuso.');
            break_end($g);
            q('UPDATE kal_participants SET bonus=bonus+? WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')', [$pts]);
            recompute_game($g['id']);
            net_update($g['code'], function (array &$d) use ($ids, $pts, $title) { $d['gift'] = ['ids' => $ids, 'pts' => $pts, 'title' => $title]; });
            show_fx($g, $who === 'lucky' ? 'wheel' : 'gift', ['title' => $title, 'ids' => $ids, 'names' => $names, 'pts' => $pts]); return true;
        case 'gift_undo':
            $last = net_read($g['code'])['gift'] ?? null;
            if (!$last) fail('Nėra ko atšaukti.');
            q('UPDATE kal_participants SET bonus=bonus-? WHERE game_id=? AND id IN (' . implode(',', array_map('intval', $last['ids'])) . ')', [(int)$last['pts'], $g['id']]);
            recompute_game($g['id']);
            net_update($g['code'], function (array &$d) { unset($d['gift']); });
            $g['fx'] = []; return true;
    }
    return null;
}
