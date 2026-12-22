<?php
if (!defined('KAL')) { http_response_code(404); exit; }

/* Šou pultas: efektai, garsai, pertraukos, užduotys ir bonusai. Pats vaizdas – assets/js/screen-show.js */

/** kodas => [užrašas pulte, grupė] */
const SHOW_FX = [
    'confetti' => ['🎊 Konfeti', 'fx'], 'fireworks' => ['🎆 Fejerverkai', 'fx'], 'santa' => ['🛷 Senelis', 'fx'], 'snowstorm' => ['🌨 Pūga', 'fx'],
    'snowballs' => ['⛄ Sniego mūšis', 'fx'], 'gifts' => ['🎁 Dovanų lietus', 'fx'], 'mandarins' => ['🍊 Mandarinai', 'fx'], 'hearts' => ['❤️ Širdelės', 'fx'],
    'aurora' => ['🌌 Pašvaistė', 'fx'], 'disco' => ['🪩 Disko', 'fx'], 'cat' => ['🐈 Katė', 'fx'], 'photo' => ['📸 3, 2, 1, foto!', 'fx'],
    'music' => ['🎶 Muzika: groti / stabdyti', 'snd'], 'bells' => ['🔔 Varpeliai', 'snd'], 'drumroll' => ['🥁 Būgnai', 'snd'], 'applause' => ['👏 Plojimai', 'snd'], 'buzzer' => ['📯 Pypt!', 'snd'],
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
/** kodas => [ženklas, pavadinimas, užduotys]. race – telefonuose atsiranda „Padariau!“ */
const SHOW_TASKS = [
    'race' => ['⚡', 'Kas greitesnis', [
        'Kas pirmas atneš mandariną?', 'Kas pirmas parodys ką nors raudono?', 'Kas pirmas suras ir parodys ką nors su snaige?', 'Kas pirmas nusiims vieną kojinę ir pamojuos ja?',
        'Kas pirmas pastatys bokštą iš penkių daiktų nuo stalo?', 'Kas pirmas suras žmogų, gimusį tą patį mėnesį?', 'Kas pirmas iš servetėlės sulankstys eglutę?', 'Kas pirmas nuo eglutės parodys raudoną žaisliuką?',
        'Kas pirmas parodys telefone nuotrauką su sniegu?', 'Kas pirmas suras rašiklį ir ant popieriaus nupieš besmegenį?', 'Kas pirmas nulups mandariną taip, kad žievė liktų viena?', 'Kas pirmas pasakys abėcėlę nuo A iki Ž be klaidų?',
        'Kas pirmas suskaičiuos nuo 20 iki 1 atbulai?', 'Kas pirmas išvardys septynis Kūčių patiekalus?', 'Kas pirmas išvardys penkias kalėdines dainas?', 'Kas pirmas suras ką nors, kas kvepia Kalėdomis?',
        'Kas pirmas telefone parodys seniausią savo nuotrauką?', 'Kas pirmas užsidės kepurę ir šaliką?', 'Kas pirmas suras tris žvaigždes šiame kambaryje?', 'Kas pirmas iš šakučių sudėlios žodį „KALĖDOS“ arba bent raidę K?',
        'Kas pirmas surinks tris skirtingų spalvų saldainius ar daiktus?', 'Kas pirmas užriš gražų kaspiną ant bet kokio daikto?', 'Kas pirmas suras du vienodus daiktus?', 'Kas pirmas be klaidos pasakys „šešios žąsys su šešiais žąsyčiais“?',
    ]],
    'best' => ['🏅', 'Kas geriau', [
        'Kas geriausiai nusijuoks kaip Kalėdų Senelis?', 'Kas geriausiai pavaizduos elnią, kuris pavėlavo į darbą?', 'Kas ilgiausiai išstovės ant vienos kojos?', 'Kas ilgiausiai išbus nenusišypsojęs?',
        'Kas per minutę iš servetėlės padarys gražiausią snaigę?', 'Kas sugalvos juokingiausią pasiteisinimą, kodėl dovana be čekio?', 'Kas geriausiai pavaizduos katę, pirmą kartą pamačiusią eglutę?', 'Kas ilgiausiai trauks vieną natą?',
        'Kas užsimerkęs gražiausiai nupieš eglutę?', 'Kas arčiausiai atspės, kiek žaisliukų kabo ant eglutės?', 'Kas įdomiausiai papasakos keisčiausią gautą dovaną?', 'Kas sugalvos geriausią vardą šios šventės eglutei?',
        'Kas geriausiai pamėgdžios močiutę, siūlančią dar vieną porciją?', 'Kas užsimerkęs tiksliausiai pasakys, kada praėjo 30 sekundžių?', 'Kas surimuos geriausią dviejų eilučių eilėraštį apie silkę?', 'Kas ant galvos ilgiausiai išlaikys servetėlę?',
    ]],
    'duel' => ['⚔️', 'Dvikova', [
        'Akmuo, popierius, žirklės iki dviejų pergalių', 'Žiūrėkite vienas kitam į akis. Kas pirmas nusijuoks, pralaimi', 'Pakaitomis sakykite Kūčių patiekalus. Kas užstrigs, pralaimi', 'Pakaitomis sakykite Lietuvos miestus. Kas užstrigs, pralaimi',
        'Kas greičiau suvynios bet kokį daiktą į popierių ar servetėlę?', 'Kas geriau be žodžių parodys Kalėdų Senelį kamine? Sprendžia salė', 'Kas toliau nustums servetėlės kamuoliuką vienu pūstelėjimu?', 'Kas greičiau pasakys „geri vyrai geroj girioj gerą girą gėrė“ tris kartus?',
        'Pakaitomis sakykite žodžius iš raidės K. Kas užstrigs, pralaimi', 'Kas ilgiau išstovės ant vienos kojos užsimerkęs?', 'Šokių dvikova: po 15 sekundžių. Sprendžia plojimai', 'Kas sugalvos geresnį komplimentą šeimininkams? Sprendžia plojimai',
        'Pakaitomis sakykite, ką randame po eglute. Kas užstrigs, pralaimi', 'Kas greičiau sudės penkis daiktus nuo mažiausio iki didžiausio?',
    ]],
    'one' => ['🙋', 'Vienam žaidėjui', [
        'Be žodžių parodyk savo mėgstamiausią Kūčių patiekalą. Kiti spėja', 'Padainuok vieną bet kurios kalėdinės dainos eilutę', 'Pasakyk nuoširdų komplimentą žmogui iš dešinės', 'Pagirk šventės šeimininkus taip, kad jie nuraustų',
        'Parodyk, kaip atrodai, kai dovanų gauni trečias kojines', 'Papasakok geriausią savo vaikystės Kalėdų prisiminimą', 'Per 10 sekundžių pasakyk penkis lietuviškus miestus', 'Sudainuok „Tyli naktis“ kaip roko žvaigždė',
        'Pranešk orų prognozę Šiaurės ašigaliui kaip per televiziją', 'Per 20 sekundžių parduok salei seną kojinę', 'Be žodžių parodyk filmą. Kiti spėja', 'Prisistatyk kaip naujas Kalėdų Senelio nykštukas: vardas ir pareigos',
        'Pasakyk tostą arbatos puodeliui', 'Palinkėk visiems vieno dalyko kitiems metams', 'Papasakok pasaką apie ropę per 15 sekundžių', 'Pavaizduok, kaip neši per didelę eglutę pro duris',
    ]],
    'all' => ['🤝', 'Visi kartu', [
        'Visi kuo garsiau: „Su šventom Kalėdom!“', 'Pasakykite kaimynui iš dešinės nuoširdų komplimentą', 'Visi atsistokite ir apsisukite aplink savo kėdę', 'Visi padarykite kalėdinę asmenukę su kaimynu',
        'Pasikeiskite vietomis su žmogumi priešais', 'Visi suplokite „Jingle Bells“ ritmą', 'Padarykite bangą kaip stadione, tik tyliai kaip sniegas', 'Visi kartu pamojuokite Kalėdų Seneliui pro langą',
        'Išsirikiuokite pagal gimimo mėnesį nekalbėdami', 'Prisiminkite geriausią vaikystės dovaną ir papasakokite kaimynui', 'Visi užsimerkite ir dešimt sekundžių klausykite tylos', 'Kartu suskaičiuokite iki dešimties: vienu metu gali kalbėti tik vienas',
        'Visi parodykite savo linksmiausią kojinę', 'Visi kartu padainuokite vieno kalėdinio posmo pradžią',
    ]],
];

function show_catalog(): array {
    return ['fx' => array_map(fn($k, $x) => [$k, ...$x], array_keys(SHOW_FX), SHOW_FX), 'breaks' => array_map(fn($k, $x) => [$k, ...$x], array_keys(SHOW_BREAKS), SHOW_BREAKS), 'tasks' => array_map(fn($k, $x) => [$k, ...$x], array_keys(SHOW_TASKS), SHOW_TASKS)];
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
function bonus_give(array &$g, array $ids, int $pts, string $title, bool $names, string $fx): void {
    q('UPDATE kal_participants SET bonus=bonus+? WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')', [$pts]);
    recompute_game($g['id']);
    net_update($g['code'], function (array &$d) use ($ids, $pts, $title) { $d['gift'] = ['ids' => $ids, 'pts' => $pts, 'title' => $title]; });
    show_fx($g, $fx, ['title' => $title, 'ids' => $ids, 'names' => $names, 'pts' => $pts]);
}
/** Atsitiktinė užduotis; tame pačiame žaidime nesikartoja, kol nepasibaigia visos. */
function task_pick(array $g, string $mode): string {
    $all = SHOW_TASKS[$mode][2];
    $left = array_values(array_diff($all, net_read($g['code'])['tasks'] ?? [])) ?: $all;
    $t = $left[array_rand($left)];
    net_update($g['code'], function (array &$d) use ($t, $left, $all) { $d['tasks'] = array_values(array_unique([...(count($left) === count($all) ? array_diff($d['tasks'] ?? [], $all) : $d['tasks'] ?? []), $t])); });
    return $t;
}
/** Veiksmai iš šou kortelės. Grąžina null, jei veiksmas ne iš čia. */
function show_do(array &$g, ?array $r, string $act, mixed $v): ?bool {
    $a = is_array($v) ? $v : [];
    $busy = $g['phase'] === 'question' && !is_break($g);
    switch ($act) {
        case 'fx':
            if (!is_string($v) || !isset(SHOW_FX[$v])) fail('Nežinomas efektas.');
            if ($v === 'photo' && $busy) fail('Palauk, kol baigsis klausimas.');
            // Išjungus muziką nustatymuose, šis mygtukas ją vėl įjungia.
            if ($v === 'music' && !$g['settings']['music']) { $g['settings']['music'] = true; return true; }
            show_fx($g, $v); return true;
        case 'break':
            if (!$a && is_break($g)) { break_end($g); return true; }
            $k = is_string($a['kind'] ?? null) && isset(SHOW_BREAKS[$a['kind']]) ? $a['kind'] : 'rest';
            [$icon, , $text, $min] = SHOW_BREAKS[$k];
            break_start($g, $r, ['kind' => $k, 'icon' => $icon, 'text' => clean($a['text'] ?? '', 200) ?: $text, 'ends' => minutes_end($a['min'] ?? $min)]); return true;
        case 'task':
            if ($busy) fail('Palauk, kol baigsis klausimas.');
            $mode = is_string($a['mode'] ?? null) && isset(SHOW_TASKS[$a['mode']]) ? $a['mode'] : 'race';
            $need = ['one' => 1, 'duel' => 2][$mode] ?? 0;
            $ps = participants($g['id']);
            if (count($ps) < $need) fail($need > 1 ? 'Dvikovai reikia bent dviejų žaidėjų.' : 'Žaidėjų dar nėra.');
            shuffle($ps); $ps = array_slice($ps, 0, $need);
            $text = clean($a['text'] ?? '', 200) ?: task_pick($g, $mode);
            $pts = is_numeric($a['pts'] ?? null) ? max(0, min(2000, (int)$a['pts'])) : 0;
            break_start($g, $r, ['kind' => 'task', 'mode' => $mode, 'icon' => SHOW_TASKS[$mode][0], 'text' => $text, 'pts' => $pts, 'at' => now_ms(), 'ends' => minutes_end($a['min'] ?? 0)]
                + ($ps ? ['ids' => array_column($ps, 'id'), 'who' => implode(' ⚔️ ', array_map(fn($p) => $p['avatar'] . ' ' . $p['name'], $ps))] : [])); return true;
        case 'task_win':
            // Vedėjas patvirtina, kas laimėjo; užduotis tuo ir baigiasi.
            if (!is_break($g) || ($g['overlay']['kind'] ?? '') !== 'task') fail('Užduotis jau baigta.');
            if (in_array($g['phase'], ['podium', 'awards', 'summary', 'finished'], true)) fail('Finale taškai nebedalinami.');
            $ids = array_values(array_intersect(array_column(participants($g['id']), 'id'), array_map('intval', (array)($a['ids'] ?? []))));
            if (!$ids) fail('Pažymėk bent vieną žaidėją.');
            break_end($g);
            bonus_give($g, $ids, max(10, min(2000, (int)(is_numeric($a['pts'] ?? null) ? $a['pts'] : 200))), count($ids) > 1 ? 'Užduoties nugalėtojai' : 'Užduoties nugalėtojas', true, 'gift'); return true;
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
            bonus_give($g, $ids, $pts, $title, $names, $who === 'lucky' ? 'wheel' : 'gift'); return true;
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
