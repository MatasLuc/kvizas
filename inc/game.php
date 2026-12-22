<?php
if (!defined('KAL')) { http_response_code(404); exit; }

/** Kiek ms po pabaigos dar priimami laiku paspausti, bet pavėlavę atsakymai. */
const GRACE_MS = 1500;
/** Kiek ankstesniu už gavimą gali būti telefono praneštas paspaudimo laikas. */
const MAX_LAG_MS = 2500;
/** Žaidėjas laikomas aktyviu, jei matytas per tiek laiko. */
const ACTIVE_MS = 25000;
/** Telefonas praneša apie save kas 8 s; ilgiau tylintis arba lėčiau atsakantis žymimas geltonai. */
const QUIET_MS = 15000;
const SLOW_MS = 800;
const WAGER_MS = 15000;
const OPINION_TYPES = ['poll', 'scale', 'mostlikely', 'cloud', 'open'];
const OPTION_TYPES = ['single', 'multi', 'tf', 'poll', 'majority', 'mostlikely', 'whowrote'];

/* ================= Žaidimo įrašas ir versijos ================= */

function game_hydrate(array $g): array {
    $g['queue'] = array_map('intval', unjs($g['queue']));
    $g['settings'] = array_merge(settings_defaults(), settings_clean(unjs($g['settings'])));
    $g['overlay'] = unjs($g['overlay']);
    $g['fx'] = unjs($g['fx']);
    return $g;
}
function game_by_code(mixed $code): array {
    $code = strtoupper(clean($code, 8));
    $g = $code !== '' ? row('SELECT * FROM kal_games WHERE code=?', [$code]) : null;
    return $g ? game_hydrate($g) : fail('Tokio žaidimo nėra. Patikrink kodą.', 404);
}
function game_by_id(int $id): array {
    $g = row('SELECT * FROM kal_games WHERE id=?', [$id]);
    return $g ? game_hydrate($g) : fail('Žaidimas nerastas.', 404);
}

/**
 * Vienintelis kelias keisti žaidimo būseną: eilutė užrakinama, todėl du tuo pačiu metu
 * atėję „laikas baigėsi“ pranešimai klausimo neuždarys dukart.
 * $fn grąžina false, jei nieko nepakeitė.
 */
function game_tx(int $id, callable $fn): array {
    for ($try = 0; ; $try++) {
        db()->beginTransaction();
        try {
            $raw = row('SELECT * FROM kal_games WHERE id=? FOR UPDATE', [$id]) ?? fail('Žaidimas nerastas.', 404);
            $g = game_hydrate($raw);
            $changed = $fn($g) !== false;
            if ($changed) {
                $g['version']++;
                $data = [];
                foreach (['phase', 'version', 'pos', 'round_id', 'next_mult', 'podium_step', 'phase_ends', 'paused_at', 'finished_at', 'title'] as $k) $data[$k] = $g[$k];
                foreach (['queue', 'settings', 'overlay', 'fx'] as $k) $data[$k] = js($g[$k]);
                update('kal_games', $data, $id);
            }
            db()->commit();
        } catch (Throwable $e) {
            if (db()->inTransaction()) db()->rollBack();
            $deadlock = $e instanceof PDOException && in_array($e->errorInfo[1] ?? 0, [1213, 1205], true);
            if ($deadlock && $try < 3) { usleep(random_int(10000, 60000)); continue; }
            throw $e;
        }
        if ($changed) publish($g);
        return $g;
    }
}

/** Trumpa vieša būsena, kurią telefonai tikrina kas ~0,7 s. Teisingų atsakymų čia nėra. */
function pulse_data(array $g): array {
    $r = $g['round_id'] ? row('SELECT starts_at, ends_at FROM kal_rounds WHERE id=?', [$g['round_id']]) : null;
    $due = null;
    if (!$g['paused_at']) {
        if ($g['phase'] === 'question' && $r) $due = $r['ends_at'] + GRACE_MS;
        elseif (in_array($g['phase'], ['wager', 'reveal', 'board'], true)) $due = $g['phase_ends'];
    }
    return ['v' => $g['version'], 'due' => $due];
}
function publish(array $g): void {
    $dir = ROOT . '/runtime';
    $file = "$dir/{$g['code']}.json";
    try {
        $lock = @fopen("$dir/{$g['code']}.lock", 'c');
        if (!$lock) return; // Failų rašyti negalima – telefonai pereis prie api.php?a=pulse
        flock($lock, LOCK_EX);
        $old = is_file($file) ? unjs((string)@file_get_contents($file)) : [];
        if (($old['v'] ?? 0) < $g['version']) {
            $tmp = "$file." . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, js(pulse_data($g))) !== false) @rename($tmp, $file);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    } catch (Throwable $e) { error_log('publish: ' . $e->getMessage()); }
}

/**
 * Ryšio kokybė ir ekrano pasiruošimas – laikini duomenys mažame faile, kad nereikėtų keisti bazės.
 * Nepavykus įrašyti žaidimas veikia toliau, tik pultas rodo mažiau. $fn gauna ir pakeičia masyvą.
 */
function net_update(string $code, callable $fn): void {
    $f = @fopen(ROOT . "/runtime/$code.net", 'c+');
    if (!$f) return;
    if (flock($f, LOCK_EX)) {
        $d = unjs((string)stream_get_contents($f));
        $fn($d);
        ftruncate($f, 0); rewind($f); fwrite($f, js($d)); fflush($f);
        flock($f, LOCK_UN);
    }
    fclose($f);
}
function net_read(string $code): array {
    $f = @fopen(ROOT . "/runtime/$code.net", 'r');
    if (!$f) return [];
    flock($f, LOCK_SH); $d = unjs((string)stream_get_contents($f)); flock($f, LOCK_UN); fclose($f);
    return $d;
}
/** Žaidėjo ryšys pultui: ok, slow (lėtas arba trūkinėja), off. */
function net_level(array $p, array $net, int $now): string {
    if ($p['is_bot']) return 'ok';
    $ago = $now - $p['last_seen'];
    if ($ago > ACTIVE_MS) return 'off';
    return $ago > QUIET_MS || ($net['p'][$p['id']] ?? 0) > SLOW_MS ? 'slow' : 'ok';
}

/* ================= Klausimo paleidimas ================= */

function load_round(?int $id): ?array {
    if (!$id) return null;
    $r = row('SELECT * FROM kal_rounds WHERE id=?', [$id]);
    if ($r) $r['snap'] = unjs($r['snapshot']);
    return $r;
}
function game_rounds(int $gid, bool $onlyClosed = true): array {
    $l = rows('SELECT * FROM kal_rounds WHERE game_id=?' . ($onlyClosed ? ' AND closed=1' : '') . ' ORDER BY id', [$gid]);
    foreach ($l as &$r) $r['snap'] = unjs($r['snapshot']);
    return $l;
}
function participants(int $gid, bool $withKicked = false): array {
    return rows('SELECT * FROM kal_participants WHERE game_id=?' . ($withKicked ? '' : ' AND kicked=0') . ' ORDER BY id', [$gid]);
}
/** Vienoda „atsitiktinė“ tvarka pagal raktą – perkrovus puslapį nesikeičia. */
function seeded_shuffle(array $items, string $seed): array {
    usort($items, fn($a, $b) => strcmp(md5($seed . '|' . $a['id']), md5($seed . '|' . $b['id'])));
    return $items;
}

/** Klausimo kopija šiam parodymui. Variantų numeriai atsitiktiniai, kad jų neišduotų. */
function build_snapshot(array $qn, array $g): ?array {
    $d = unjs($qn['data']);
    $type = $qn['type'];
    $set = $g['settings'];
    $s = [
        'type' => $type, 'kind' => $qn['kind'], 'text' => $qn['text'], 'emoji' => $qn['emoji'],
        'image' => $qn['image'], 'blur' => (bool)$qn['image_blur'], 'audio' => $qn['audio'],
        'category' => $qn['category'], 'hint' => $qn['hint'], 'hint_shown' => false, 'fact' => $qn['fact'],
        'mult' => (int)$qn['mult'] * max(1, (int)$g['next_mult']),
        'scored' => !in_array($type, OPINION_TYPES, true),
        'rules' => ['speed' => $set['speed_bonus'], 'streak' => $set['streak_bonus'], 'catchup' => $set['catchup']],
    ];
    $ids = function (int $n): array { $r = range(1, max(1, $n)); shuffle($r); return $r; };

    if (in_array($type, ['single', 'multi', 'tf', 'poll', 'majority'], true)) {
        $opts = $d['options'] ?? [];
        if (count($opts) < 2) return null;
        $id = $ids(count($opts));
        $s['options'] = $s['correct'] = [];
        foreach ($opts as $i => $t) $s['options'][] = ['id' => $id[$i], 'text' => $t];
        foreach ($d['correct'] ?? [] as $c) if (isset($id[$c])) $s['correct'][] = $id[$c];
        if (in_array($type, ['single', 'multi'], true) && empty($d['keep_order'])) shuffle($s['options']);
    } elseif ($type === 'mostlikely') {
        $ps = participants($g['id']);
        if (count($ps) < 2) return null;
        $s['options'] = array_map(fn($p) => ['id' => $p['id'], 'text' => $p['name'], 'avatar' => $p['avatar']], $ps);
    } elseif ($type === 'whowrote') {
        $src = (int)($d['source_id'] ?? 0);
        $used = array_map(fn($r) => $r['snap']['quote_id'] ?? 0, game_rounds($g['id']));
        $cands = [];
        foreach (rows("SELECT a.id, a.value, p.id pid, r.snapshot, r.question_id FROM kal_answers a JOIN kal_rounds r ON r.id=a.round_id
                       JOIN kal_participants p ON p.id=a.participant_id
                       WHERE r.game_id=? AND r.closed=1 AND r.voided=0 AND a.hidden=0 AND p.kicked=0", [$g['id']]) as $a) {
            if ((unjs($a['snapshot'])['type'] ?? '') !== 'open' || ($src && $src !== (int)$a['question_id'])) continue;
            if (!in_array($a['id'], $used, true)) $cands[] = $a;
        }
        $ps = participants($g['id']);
        if (!$cands || count($ps) < 2) return null;
        $a = $cands[array_rand($cands)];
        $others = array_values(array_filter($ps, fn($p) => $p['id'] !== $a['pid']));
        shuffle($others);
        $pick = array_merge(array_filter($ps, fn($p) => $p['id'] === $a['pid']), array_slice($others, 0, 3));
        shuffle($pick);
        $s['options'] = array_map(fn($p) => ['id' => $p['id'], 'text' => $p['name'], 'avatar' => $p['avatar']], $pick);
        $s['correct'] = [$a['pid']];
        $s['quote'] = (string)json_decode($a['value'], true);
        $s['quote_id'] = $a['id'];
    } elseif ($type === 'number') {
        $s['number'] = ['min' => $d['min'] ?? null, 'max' => $d['max'] ?? null, 'step' => $d['step'] ?? 1, 'unit' => $d['unit'] ?? ''];
        $s['answer'] = (float)($d['answer'] ?? 0);
        $s['tolerance'] = (float)($d['tolerance'] ?? 0);
    } elseif ($type === 'order') {
        $items = $d['items'] ?? [];
        if (count($items) < 2) return null;
        $id = $ids(count($items));
        $s['options'] = [];
        foreach ($items as $i => $t) $s['options'][] = ['id' => $id[$i], 'text' => $t];
        $s['correct'] = array_column($s['options'], 'id');
    } elseif ($type === 'pairs') {
        $pairs = $d['pairs'] ?? [];
        if (count($pairs) < 2) return null;
        $l = $ids(count($pairs)); $r = $ids(count($pairs));
        $s['left'] = $s['right'] = $s['map'] = [];
        foreach ($pairs as $i => $p) {
            $s['left'][] = ['id' => $l[$i], 'text' => $p[0]];
            $s['right'][] = ['id' => $r[$i], 'text' => $p[1]];
            $s['map'][] = [$l[$i], $r[$i]];
        }
        usort($s['right'], fn($a, $b) => $a['id'] <=> $b['id']);
    } elseif ($type === 'text') {
        $s['accept'] = $d['accept'] ?? [];
        if (!$s['accept']) return null;
    } elseif ($type === 'scale') {
        $s['scale'] = ['min' => $d['min_label'] ?? '', 'max' => $d['max_label'] ?? ''];
    }
    return $s;
}

/** Pereina prie eilės vietos $pos (ar artimiausio tinkamo klausimo po jos). Nebelikus – į finalą. */
function goto_question(array &$g, int $pos, bool $wagerDone = false): void {
    for (; $pos < count($g['queue']); $pos++) {
        $qn = row('SELECT * FROM kal_questions WHERE id=?', [$g['queue'][$pos]]);
        if (!$qn) continue;
        if ($qn['wager'] && !$wagerDone && !in_array($qn['type'], OPINION_TYPES, true)) {
            q('UPDATE kal_participants SET wager=0 WHERE game_id=?', [$g['id']]);
            $g['phase'] = 'wager'; $g['pos'] = $pos; $g['round_id'] = null; $g['paused_at'] = null;
            $g['phase_ends'] = now_ms() + WAGER_MS;
            return;
        }
        $snap = build_snapshot($qn, $g);
        if (!$snap) { $wagerDone = false; continue; }
        if ($wagerDone) {
            $snap['wagers'] = [];
            foreach (participants($g['id']) as $p) if ($p['wager']) $snap['wagers'][$p['id']] = $p['wager'];
        }
        $sec = $qn['time_sec'] ?: $g['settings']['time_default'];
        $start = now_ms() + $g['settings']['lead_sec'] * 1000;
        $g['round_id'] = insert('kal_rounds', [
            'game_id' => $g['id'], 'question_id' => $qn['id'], 'pos' => $pos, 'snapshot' => js($snap),
            'starts_at' => $start, 'ends_at' => $start + $sec * 1000, 'duration_ms' => $sec * 1000,
        ]);
        $g['phase'] = 'question'; $g['pos'] = $pos; $g['phase_ends'] = null; $g['paused_at'] = null; $g['next_mult'] = 1;
        if ($g['is_test']) bots_answer($g, load_round($g['round_id']));
        return;
    }
    $g['pos'] = count($g['queue']);
    $g['phase'] = 'podium'; $g['podium_step'] = 0; $g['round_id'] = null; $g['phase_ends'] = null; $g['paused_at'] = null;
}

function close_round(array &$g): void {
    q('UPDATE kal_rounds SET closed=1 WHERE id=?', [$g['round_id']]);
    recompute_game($g['id']);
    $g['phase'] = 'reveal';
    $g['paused_at'] = null;
    $g['phase_ends'] = $g['settings']['auto_advance'] ? now_ms() + $g['settings']['reveal_sec'] * 1000 : null;
}

/** Pagrindinis mygtukas „Toliau“. */
function advance(array &$g): void {
    switch ($g['phase']) {
        case 'lobby': goto_question($g, 0); break;
        case 'wager': goto_question($g, $g['pos'], true); break;
        case 'question': close_round($g); break;
        case 'reveal':
            $every = $g['settings']['board_every'];
            $done = (int)val('SELECT COUNT(*) FROM kal_rounds WHERE game_id=? AND closed=1 AND voided=0', [$g['id']]);
            $last = $g['pos'] >= count($g['queue']) - 1;
            if ($every > 0 && $done > 0 && $done % $every === 0 && !$last && !$g['settings']['freeze_board']) show_board($g);
            else goto_question($g, $g['pos'] + 1);
            break;
        case 'board': goto_question($g, $g['pos'] + 1); break;
        case 'podium':
            if ($g['podium_step'] < 3) $g['podium_step']++;
            else $g['phase'] = 'awards';
            break;
        case 'awards': $g['phase'] = opinion_rounds($g['id']) ? 'summary' : 'finished'; break;
        case 'summary': $g['phase'] = 'finished'; break;
    }
    if ($g['phase'] === 'finished' && !$g['finished_at']) $g['finished_at'] = now_dt();
}
function show_board(array &$g): void {
    $g['phase'] = 'board';
    $g['phase_ends'] = $g['settings']['auto_advance'] ? now_ms() + $g['settings']['board_sec'] * 1000 : null;
}
function opinion_rounds(int $gid): array {
    return array_values(array_filter(game_rounds($gid), fn($r) => !$r['voided'] && !$r['snap']['scored']));
}

/**
 * Serveryje nėra nuolat veikiančio proceso, todėl pasibaigus laikui būseną pastumia
 * bet kuris pirmas ekranas ar telefonas. Sprendžia tik serverio laikrodis.
 */
function tick(int $gid): void {
    $due = function (array $g): bool {
        if ($g['paused_at']) return false;
        if ($g['phase'] === 'question') {
            $r = row('SELECT ends_at FROM kal_rounds WHERE id=?', [$g['round_id']]);
            return $r && (now_ms() > $r['ends_at'] + GRACE_MS || ($g['settings']['end_when_all'] && everyone_answered($g)));
        }
        return in_array($g['phase'], ['wager', 'reveal', 'board'], true) && $g['phase_ends'] && now_ms() >= $g['phase_ends'];
    };
    if (!$due(game_by_id($gid))) return;
    game_tx($gid, function (array &$g) use ($due) {
        if (!$due($g)) return false;
        advance($g);
    });
}
function everyone_answered(array $g): bool {
    $now = now_ms();
    $x = row('SELECT COUNT(*) n, COALESCE(SUM(a.id IS NOT NULL AND a.received_at<=?),0) done
              FROM kal_participants p LEFT JOIN kal_answers a ON a.participant_id=p.id AND a.round_id=?
              WHERE p.game_id=? AND p.kicked=0 AND (p.is_bot=1 OR p.last_seen>? OR a.id IS NOT NULL)', [$now, $g['round_id'], $g['id'], $now - ACTIVE_MS]);
    return $x['n'] > 0 && (int)$x['done'] >= (int)$x['n'];
}

/* ================= Atsakymai ================= */

/** Patikrina ir sutvarko telefono atsiųstą atsakymą; null – netinkamas. */
function clean_answer(array $s, mixed $v): mixed {
    $ids = array_column($s['options'] ?? [], 'id');
    switch ($s['type']) {
        case 'single': case 'tf': case 'poll': case 'majority': case 'mostlikely': case 'whowrote':
            return is_int($v) && in_array($v, $ids, true) ? $v : null;
        case 'multi':
            if (!is_array($v)) return null;
            $v = array_values(array_unique(array_filter($v, fn($x) => is_int($x) && in_array($x, $ids, true))));
            return $v ?: null;
        case 'order':
            if (!is_array($v) || count($v) !== count($ids)) return null;
            $a = array_values($v); $c = $a; sort($c); sort($ids);
            return $c === $ids ? $a : null;
        case 'pairs':
            if (!is_array($v)) return null;
            $l = array_column($s['left'], 'id'); $r = array_column($s['right'], 'id'); $out = []; $ul = $ur = [];
            foreach ($v as $p) {
                if (!is_array($p) || !in_array($p[0] ?? null, $l, true) || !in_array($p[1] ?? null, $r, true)) continue;
                if (isset($ul[$p[0]]) || isset($ur[$p[1]])) continue;
                $ul[$p[0]] = $ur[$p[1]] = 1; $out[] = [$p[0], $p[1]];
            }
            return $out ?: null;
        case 'number': return (is_int($v) || is_float($v)) && is_finite((float)$v) && abs($v) < 1e15 ? $v : null;
        case 'scale': return is_int($v) && $v >= 1 && $v <= 5 ? $v : null;
        case 'text': case 'cloud': case 'open':
            $t = clean($v, ['text' => 80, 'cloud' => 30, 'open' => 200][$s['type']]);
            return $t === '' ? null : $t;
    }
    return null;
}

function submit_answer(array $g, array $part, int $roundId, mixed $value, int $pressedAt): array {
    $got = now_ms();
    db()->beginTransaction();
    try {
        // Bendras užraktas: kol rašome atsakymą, klausimas negali būti uždarytas.
        $gg = game_hydrate(row('SELECT * FROM kal_games WHERE id=? LOCK IN SHARE MODE', [$g['id']]));
        $r = load_round($roundId);
        $old = $r ? row('SELECT * FROM kal_answers WHERE round_id=? AND participant_id=?', [$roundId, $part['id']]) : null;
        if (!$r || $r['game_id'] !== $gg['id']) fail('Klausimas nerastas.');
        if ($old && !$gg['settings']['allow_change']) { db()->commit(); return ['ok' => true, 'value' => json_decode($old['value'], true)]; }
        if ($gg['phase'] !== 'question' || $gg['round_id'] !== $roundId) fail('Laikas baigėsi.', 409);
        if ($gg['paused_at']) fail('Žaidimas pristabdytas.', 409);
        if ($got < $r['starts_at']) fail('Klausimas dar neprasidėjo.', 409);
        if ($got > $r['ends_at'] + GRACE_MS) fail('Laikas baigėsi.', 409);
        $v = clean_answer($r['snap'], $value);
        if ($v === null) fail('Pasirink arba įrašyk atsakymą.');
        // Telefono laiku tikime tik tiek, kiek realiai gali vėluoti tinklas.
        $at = max($got - MAX_LAG_MS, min($got, $pressedAt));
        $elapsed = max(0, min($r['duration_ms'], $at - $r['starts_at']));
        $hidden = $gg['settings']['moderate'] && in_array($r['snap']['type'], ['cloud', 'open'], true) ? 1 : 0;
        q('INSERT INTO kal_answers (round_id,participant_id,value,elapsed_ms,received_at,hidden) VALUES (?,?,?,?,?,?)
           ON DUPLICATE KEY UPDATE value=VALUES(value), elapsed_ms=VALUES(elapsed_ms), received_at=VALUES(received_at), hidden=VALUES(hidden)',
            [$roundId, $part['id'], js($v), $elapsed, $got, $hidden]);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
    q('UPDATE kal_participants SET last_seen=? WHERE id=?', [$got, $part['id']]);
    if ($gg['settings']['end_when_all']) tick($g['id']);
    return ['ok' => true, 'value' => $v];
}

/** Bandomojo režimo robotai atsako patys – galima išbandyti žaidimą vienam. */
function bots_answer(array $g, array $r): void {
    $s = $r['snap'];
    foreach (participants($g['id']) as $p) {
        if (!$p['is_bot'] || random_int(1, 20) === 1) continue;
        $good = random_int(1, 100) <= 55;
        $ids = array_column($s['options'] ?? [], 'id');
        $any = fn(array $a) => $a[array_rand($a)];
        $v = match ($s['type']) {
            'single', 'tf', 'whowrote' => $good && $s['correct'] ? $s['correct'][0] : $any($ids),
            'multi' => $good ? $s['correct'] : [$any($ids)],
            'poll', 'majority', 'mostlikely' => $any($ids),
            'order' => $good ? $s['correct'] : array_column(seeded_shuffle($s['options'], (string)$p['id']), 'id'),
            'pairs' => $good ? $s['map'] : [[$s['left'][0]['id'], $s['right'][0]['id']]],
            'number' => round($s['answer'] + ($good ? 0 : random_int(-100, 100) / 100 * max(1, tolerance_of($s)))),
            'text' => $good ? $s['accept'][0] : 'Nežinau',
            'scale' => random_int(1, 5),
            'cloud' => $any(['Mandarinai', 'Sniegas', 'Šeima', 'Dovanos', 'Kūčiukai', 'Eglutė', 'Ramybė']),
            'open' => $any(['Kai eglutė nugriuvo ant katės', 'Kai visi dainavome iki ryto', 'Kai tėtis buvo Kalėdų Senelis', 'Kai pritrūko silkės']),
            default => null,
        };
        $el = random_int(1500, max(1600, (int)($r['duration_ms'] * 0.6)));
        if ($v !== null) insert('kal_answers', ['round_id' => $r['id'], 'participant_id' => $p['id'], 'value' => js($v), 'elapsed_ms' => $el, 'received_at' => $r['starts_at'] + $el]);
    }
}

/* ================= Taškai ================= */

/** Nuokrypis, nuo kurio spėjimas nevertas nieko. */
function tolerance_of(array $s): float {
    if (($s['tolerance'] ?? 0) > 0) return (float)$s['tolerance'];
    $n = $s['number'];
    if ($n['min'] !== null && $n['max'] !== null && $n['max'] > $n['min']) return ($n['max'] - $n['min']) / 4;
    return max(1.0, abs($s['answer']) * 0.5);
}
function text_matches(string $a, array $accept): bool {
    $a = norm_text($a);
    if ($a === '') return false;
    foreach ($accept as $x) {
        $x = norm_text($x);
        if ($a === $x) return true;
        // Viena rašybos klaida ilgesniame žodyje atleidžiama; skaičiuose – ne.
        if (mb_strlen($x) >= 5 && !preg_match('/\d/', $x . $a) && strlen($a) < 200 && levenshtein($a, $x) <= 1) return true;
    }
    return false;
}
/** Atsakymo tikslumas nuo 0 iki 1. */
function accuracy(array $s, mixed $v): float {
    switch ($s['type']) {
        case 'single': case 'tf': case 'whowrote': case 'majority': return in_array($v, $s['correct'] ?? [], true) ? 1.0 : 0.0;
        case 'multi':
            $hit = count(array_intersect($v, $s['correct'])); $bad = count($v) - $hit;
            return max(0.0, ($hit - $bad) / max(1, count($s['correct'])));
        case 'order':
            $ok = 0; foreach ($s['correct'] as $i => $id) if (($v[$i] ?? null) === $id) $ok++;
            return $ok / count($s['correct']);
        case 'pairs':
            $m = array_column($s['map'], 1, 0); $ok = 0;
            foreach ($v as [$l, $r]) if ($m[$l] === $r) $ok++;
            return $ok / count($m);
        case 'number': return max(0.0, 1 - abs($v - $s['answer']) / tolerance_of($s));
        case 'text': return text_matches($v, $s['accept']) ? 1.0 : 0.0;
    }
    return 0.0;
}
/** Rikiuoja: taškai, tada daugiau teisingų, tada mažesnis laikas. Grąžina [id => vieta]. */
function rank_of(array $st): array {
    uasort($st, fn($a, $b) => [$b['score'], $b['correct'], $a['ms']] <=> [$a['score'], $a['correct'], $b['ms']]);
    $out = []; $i = 0; $prev = null; $rank = 0;
    foreach ($st as $id => $x) {
        $i++; $key = [$x['score'], $x['correct'], $x['ms']];
        if ($key !== $prev) $rank = $i;
        $prev = $key; $out[$id] = $rank;
    }
    return $out;
}

/**
 * Perskaičiuoja visą žaidimą nuo pirmo klausimo. Todėl anuliavus klausimą ar pataisius
 * teisingą atsakymą automatiškai susitvarko ir serijos, ir premijos, ir vietos.
 */
function recompute_game(int $gid): void {
    $parts = participants($gid, true);
    $st = [];
    foreach ($parts as $p) $st[$p['id']] = ['score' => $p['bonus'], 'correct' => 0, 'ms' => 0, 'streak' => 0, 'best' => 0, 'kicked' => $p['kicked']];
    $answers = [];
    foreach (rows('SELECT a.* FROM kal_answers a JOIN kal_rounds r ON r.id=a.round_id WHERE r.game_id=? AND r.closed=1', [$gid]) as $a) $answers[$a['round_id']][$a['participant_id']] = $a;
    $x2 = [];
    foreach (rows("SELECT j.* FROM kal_jokers j JOIN kal_rounds r ON r.id=j.round_id WHERE r.game_id=? AND j.kind='x2'", [$gid]) as $j) $x2[$j['round_id']][$j['participant_id']] = true;

    $alive = function () use (&$st) { return array_filter($st, fn($x) => !$x['kicked']); };
    $prev = [];
    foreach (game_rounds($gid) as $r) {
        $s = $r['snap']; $rid = $r['id'];
        $before = rank_of($alive());
        // Kol niekas neturi taškų, vietų pokyčio nėra.
        if (!$r['voided']) $prev = array_filter($st, fn($x) => $x['score'] !== 0) ? $before : [];
        $n = count($before);
        if ($s['type'] === 'majority') $s['correct'] = majority_ids($answers[$rid] ?? []);
        foreach ($st as $pid => &$x) {
            $a = $answers[$rid][$pid] ?? null;
            $acc = 0.0; $pts = 0; $extra = []; $ok = 0;
            if ($s['scored'] && !$r['voided']) {
                if ($a) $acc = accuracy($s, json_decode($a['value'], true));
                $ok = $acc >= ($s['type'] === 'number' ? 0.9 : 0.999) ? 1 : 0;
                $wager = (int)round(max(0, $x['score']) * ($s['wagers'][$pid] ?? 0) / 100);
                if ($acc > 0) {
                    $sp = $s['rules']['speed'] ? 1 - 0.5 * min(1, $a['elapsed_ms'] / $r['duration_ms']) : 1;
                    $pts = (int)round(1000 * $s['mult'] * $sp * $acc);
                    if ($s['rules']['catchup'] && $n >= 4 && ($before[$pid] ?? 0) > $n * 0.75) { $extra['catchup'] = (int)round($pts * 0.2); }
                    if (isset($x2[$rid][$pid])) $extra['x2'] = $pts;
                }
                if ($acc >= 0.5) {
                    $x['streak']++;
                    if ($s['rules']['streak'] && $s['mult'] > 0 && $x['streak'] >= 3) $extra['streak'] = min(300, ($x['streak'] - 2) * 100);
                    if ($wager) $extra['wager'] = $wager;
                } else {
                    $x['streak'] = 0;
                    if ($wager) $extra['wager'] = -$wager;
                }
                $x['best'] = max($x['best'], $x['streak']);
                $pts += array_sum($extra);
                // Pralaimėtas statymas galioja ir neatsakius.
                $x['score'] += $pts; $x['correct'] += $ok; $x['ms'] += $a ? $a['elapsed_ms'] : $r['duration_ms'];
            }
            if ($a) {
                $ej = $extra ? js($extra) : '';
                if ((int)$a['points'] !== $pts || (int)$a['is_correct'] !== $ok || abs((float)$a['acc'] - $acc) > 0.0001 || $a['extra'] !== $ej)
                    update('kal_answers', ['acc' => round($acc, 4), 'is_correct' => $ok, 'points' => $pts, 'extra' => $ej], $a['id']);
            }
        }
        unset($x);
    }
    $now = rank_of($alive());
    foreach ($parts as $p) {
        $x = $st[$p['id']];
        $new = ['score' => $x['score'], 'streak' => $x['streak'], 'best_streak' => $x['best'], 'correct' => $x['correct'], 'total_ms' => $x['ms'], 'rank_now' => $now[$p['id']] ?? 0, 'rank_prev' => $prev[$p['id']] ?? 0];
        if (array_diff_assoc($new, array_intersect_key($p, $new))) update('kal_participants', $new, $p['id']);
    }
}
function majority_ids(array $answers): array {
    $c = [];
    foreach ($answers as $a) { $v = json_decode($a['value'], true); $c[$v] = ($c[$v] ?? 0) + 1; }
    return $c ? array_keys($c, max($c), true) : [];
}

/* ================= Rezultatai rodymui ================= */

function fmt_num(float|int $n): string {
    return rtrim(rtrim(number_format((float)$n, 2, ',', ' '), '0'), ',');
}
/** Atsakymas žmogui suprantamu tekstu. */
function answer_text(array $s, mixed $v): string {
    $o = array_column($s['options'] ?? [], 'text', 'id');
    return match ($s['type']) {
        'single', 'tf', 'poll', 'majority', 'mostlikely', 'whowrote' => (string)($o[$v] ?? ''),
        'multi' => implode(', ', array_map(fn($i) => $o[$i] ?? '', $v)),
        'order' => implode(' → ', array_map(fn($i) => $o[$i] ?? '', $v)),
        'pairs' => implode('; ', array_map(fn($p) => (array_column($s['left'], 'text', 'id')[$p[0]] ?? '') . ' – ' . (array_column($s['right'], 'text', 'id')[$p[1]] ?? ''), $v)),
        'number' => trim(fmt_num($v) . ' ' . $s['number']['unit']),
        'scale' => $v . ' / 5',
        default => (string)$v,
    };
}
function correct_text(array $s, array $answers = []): string {
    return match ($s['type']) {
        'single', 'tf', 'whowrote', 'multi' => answer_text(['type' => 'multi'] + $s, $s['correct']),
        'majority' => answer_text(['type' => 'multi'] + $s, majority_ids($answers)),
        'order' => answer_text($s, $s['correct']),
        'pairs' => answer_text($s, $s['map']),
        'number' => answer_text($s, $s['answer']),
        'text' => (string)$s['accept'][0],
        default => '',
    };
}
/** Bendras klausimo rezultatas ekranui, telefonui ir istorijai. */
function round_result(array $r, bool $anonymous): array {
    $s = $r['snap'];
    $ans = rows('SELECT a.*, p.name, p.avatar FROM kal_answers a JOIN kal_participants p ON p.id=a.participant_id WHERE a.round_id=? AND p.kicked=0 ORDER BY a.elapsed_ms', [$r['id']]);
    $vals = array_map(fn($a) => json_decode($a['value'], true), $ans);
    $res = ['n' => count($ans), 'ok' => count(array_filter($ans, fn($a) => $a['is_correct'])), 'scored' => $s['scored'], 'voided' => (bool)$r['voided'], 'correct_text' => correct_text($s, $ans)];
    $t = $s['type'];
    if (in_array($t, OPTION_TYPES, true)) {
        $c = [];
        foreach ($vals as $v) foreach ((array)$v as $id) $c[$id] = ($c[$id] ?? 0) + 1;
        $right = $t === 'majority' ? majority_ids($ans) : ($s['correct'] ?? []);
        $res['options'] = array_map(fn($o) => $o + ['count' => $c[$o['id']] ?? 0, 'ok' => in_array($o['id'], $right, true)], $s['options']);
        if ($t === 'mostlikely') {
            usort($res['options'], fn($a, $b) => $b['count'] <=> $a['count']);
            $res['options'] = array_slice(array_values(array_filter($res['options'], fn($o) => $o['count'] > 0)), 0, 8);
        }
    } elseif ($t === 'number') {
        $near = $ans;
        usort($near, fn($a, $b) => [abs(json_decode($a['value'], true) - $s['answer']), $a['elapsed_ms']] <=> [abs(json_decode($b['value'], true) - $s['answer']), $b['elapsed_ms']]);
        $res['closest'] = array_map(fn($a) => ['name' => $a['name'], 'avatar' => $a['avatar'], 'text' => answer_text($s, json_decode($a['value'], true))], array_slice($near, 0, 5));
    } elseif ($t === 'order') {
        $o = array_column($s['options'], 'text', 'id');
        $res['order'] = array_map(fn($id) => $o[$id], $s['correct']);
    } elseif ($t === 'pairs') {
        $l = array_column($s['left'], 'text', 'id'); $rr = array_column($s['right'], 'text', 'id');
        $res['pairs'] = array_map(fn($p) => [$l[$p[0]], $rr[$p[1]]], $s['map']);
    } elseif ($t === 'scale') {
        $res['scale'] = array_fill(0, 5, 0);
        foreach ($vals as $v) $res['scale'][$v - 1]++;
        $res['avg'] = $vals ? round(array_sum($vals) / count($vals), 1) : null;
        $res['labels'] = $s['scale'];
    } elseif ($t === 'cloud' || $t === 'text') {
        $w = [];
        foreach ($ans as $i => $a) {
            if ($a['hidden']) continue;
            $k = norm_text($vals[$i]) ?: $vals[$i];
            $w[$k] ??= ['text' => $vals[$i], 'count' => 0, 'ok' => (bool)$a['is_correct']];
            $w[$k]['count']++;
            // Iš „seima“ ir „Šeima“ rodome variantą su lietuviškomis raidėmis.
            if (strlen($vals[$i]) > strlen($w[$k]['text'])) $w[$k]['text'] = $vals[$i];
        }
        usort($w, fn($a, $b) => $b['count'] <=> $a['count']);
        $res['words'] = array_slice($w, 0, 40);
    } elseif ($t === 'open') {
        $res['texts'] = [];
        foreach ($ans as $i => $a) if (!$a['hidden']) $res['texts'][] = ['text' => $vals[$i], 'name' => $anonymous ? '' : $a['name'], 'avatar' => $anonymous ? '' : $a['avatar']];
    }
    return $res;
}

function board(array $g, int $limit = 0): array {
    $l = participants($g['id']);
    usort($l, fn($a, $b) => [$a['rank_now'] ?: 9999, $a['id']] <=> [$b['rank_now'] ?: 9999, $b['id']]);
    $l = array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name'], 'avatar' => $p['avatar'], 'team' => $p['team'], 'score' => $p['score'], 'streak' => $p['streak'], 'correct' => $p['correct'], 'rank' => $p['rank_now'], 'up' => $p['rank_prev'] ? $p['rank_prev'] - $p['rank_now'] : 0], $l);
    return $limit ? array_slice($l, 0, $limit) : $l;
}
function team_board(array $g): array {
    if (!$g['settings']['teams']) return [];
    $t = array_map(fn($n) => ['name' => $n, 'sum' => 0, 'n' => 0], team_list($g['settings']));
    foreach (participants($g['id']) as $p) if ($p['team'] !== null && isset($t[$p['team']])) { $t[$p['team']]['sum'] += $p['score']; $t[$p['team']]['n']++; }
    $t = array_map(fn($x) => ['name' => $x['name'], 'n' => $x['n'], 'score' => $x['n'] ? (int)round($x['sum'] / $x['n']) : 0], $t);
    usort($t, fn($a, $b) => $b['score'] <=> $a['score']);
    return $t;
}

/** Linksmi apdovanojimai finalui. */
function awards(array $g): array {
    $ps = []; foreach (participants($g['id']) as $p) $ps[$p['id']] = $p + ['okms' => [], 'wrong' => 0, 'jump' => 0, 'last' => 0];
    if (!$ps) return [];
    $miracle = null;
    foreach (game_rounds($g['id']) as $r) {
        if ($r['voided'] || !$r['snap']['scored']) continue;
        $ans = rows('SELECT * FROM kal_answers WHERE round_id=?', [$r['id']]);
        $right = [];
        foreach ($ans as $a) {
            if (!isset($ps[$a['participant_id']])) continue;
            $p = &$ps[$a['participant_id']];
            if ($a['is_correct']) { $p['okms'][] = $a['elapsed_ms']; $right[] = $a['participant_id']; }
            elseif ((float)$a['acc'] < 0.5) $p['wrong']++;
            if ($r['duration_ms'] - $a['elapsed_ms'] < 2000) $p['last']++;
            unset($p);
        }
        if (count($right) === 1 && count($ans) >= 3 && (!$miracle || count($ans) > $miracle[1])) $miracle = [$right[0], count($ans), $r['snap']['text']];
    }
    $out = [];
    $best = function (string $icon, string $title, callable $score, callable $desc) use (&$out, $ps) {
        $top = null; $m = 0;
        foreach ($ps as $p) { $v = $score($p); if ($v > $m) { $m = $v; $top = $p; } }
        if ($top) $out[] = ['icon' => $icon, 'title' => $title, 'name' => $top['name'], 'avatar' => $top['avatar'], 'desc' => $desc($top)];
    };
    $avg = fn($p) => array_sum($p['okms']) / count($p['okms']) / 1000;
    $best('⚡', 'Greičiausias elnias', fn($p) => count($p['okms']) >= 2 ? 1000 / max(0.1, $avg($p)) : 0, fn($p) => 'Teisingai atsako vidutiniškai per ' . fmt_num(round($avg($p), 1)) . ' s');
    $best('🎯', 'Taikliausia snaigė', fn($p) => $p['correct'], fn($p) => 'Teisingų atsakymų: ' . $p['correct']);
    $best('🔥', 'Karščiausias židinys', fn($p) => $p['best_streak'] >= 2 ? $p['best_streak'] : 0, fn($p) => 'Iš eilės teisingai: ' . $p['best_streak']);
    if ($miracle) { $p = $ps[$miracle[0]]; $out[] = ['icon' => '🌟', 'title' => 'Kalėdų stebuklas', 'name' => $p['name'], 'avatar' => $p['avatar'], 'desc' => 'Vienintelis teisingas atsakymas: „' . mb_strimwidth($miracle[2], 0, 60, '…') . '“']; }
    $best('🧝', 'Užsispyręs nykštukas', fn($p) => $p['wrong'], fn($p) => 'Klydo, bet nepasidavė. Klaidų: ' . $p['wrong']);
    $best('⏰', 'Paskutinės sekundės herojus', fn($p) => $p['last'], fn($p) => 'Atsakymų per paskutines 2 s: ' . $p['last']);
    $best('🎉', 'Vakaro linksmuolis', fn($p) => $p['reactions'] >= 3 ? $p['reactions'] : 0, fn($p) => 'Išsiųsta reakcijų: ' . $p['reactions']);
    return $out;
}

/* ================= Būsena skirtingiems ekranams ================= */

function base_state(array $g): array {
    return [
        'v' => $g['version'], 'now' => now_ms(), 'code' => $g['code'], 'title' => $g['title'], 'phase' => $g['phase'],
        'test' => (bool)$g['is_test'], 'paused_at' => $g['paused_at'], 'phase_ends' => $g['phase_ends'], 'overlay' => $g['overlay'] ?: null,
        'pos' => $g['pos'], 'total' => count($g['queue']), 'podium_step' => $g['podium_step'],
        'teams' => $g['settings']['teams'] ? team_list($g['settings']) : null,
    ];
}
/** Tik simboliai telefone reikalauja, kad ekrane būtų tie patys simboliai ta pačia tvarka. */
function symbols_mode(array $set, array $s): bool {
    return $set['phone_options'] === 'symbols' && in_array($s['type'], ['single', 'multi', 'tf', 'poll', 'majority'], true);
}
function round_times(array $r): array {
    return ['id' => $r['id'], 'starts_at' => $r['starts_at'], 'ends_at' => $r['ends_at'], 'duration' => $r['duration_ms'], 'type' => $r['snap']['type'], 'kind' => $r['snap']['kind'], 'mult' => $r['snap']['mult'], 'scored' => $r['snap']['scored'], 'voided' => (bool)$r['voided'], 'category' => $r['snap']['category']];
}

function player_state(array $g, array $p): array {
    $set = $g['settings'];
    $st = base_state($g);
    $podiumHidden = $g['phase'] === 'podium' && $g['podium_step'] < 3;
    $showRank = $set['phone_rank'] && !$podiumHidden && !($set['freeze_board'] && in_array($g['phase'], ['wager', 'question', 'reveal', 'board'], true));
    $st['set'] = ['timer' => $set['phone_timer'], 'reactions' => $set['reactions'], 'change' => $set['allow_change'], 'jokers' => $set['jokers'], 'team_pick' => $set['teams'] && $set['team_pick'] && $g['phase'] === 'lobby'];
    $st['me'] = ['id' => $p['id'], 'name' => $p['name'], 'avatar' => $p['avatar'], 'team' => $p['team'], 'kicked' => (bool)$p['kicked'],
        'score' => $podiumHidden ? null : $p['score'], 'streak' => $p['streak'], 'rank' => $showRank && $p['rank_now'] && !($p['rank_now'] === 1 && $p['score'] <= 0) ? $p['rank_now'] : null, 'of' => (int)val('SELECT COUNT(*) FROM kal_participants WHERE game_id=? AND kicked=0', [$g['id']]), 'wager' => $p['wager']];
    if (is_race($g)) $st['done'] = ((int)array_search($p['id'], array_column(race_done($g), 'id'), true) + 1) * (int)in_array($p['id'], array_column(race_done($g), 'id'), true);
    // Ką tik gautas bonusas arba laimės rato pasirinkimas; ratas ekrane pirma turi sustoti.
    $f = $g['fx'];
    if (in_array($p['id'], $f['ids'] ?? [], true) && $f['at'] > now_ms() - 20000) $st['gift'] = ['id' => $f['id'], 'at' => $f['at'] + ($f['kind'] === 'wheel' ? 4500 : 800), 'pts' => $f['pts'], 'title' => $f['title']];
    $jk = rows('SELECT * FROM kal_jokers WHERE participant_id=?', [$p['id']]);
    $st['jokers'] = ['fifty' => true, 'x2' => true];
    foreach ($jk as $j) $st['jokers'][$j['kind']] = false;

    $r = load_round($g['round_id']);
    if ($r && in_array($g['phase'], ['question', 'reveal'], true)) {
        $s = $r['snap'];
        $o = round_times($r);
        $symbols = symbols_mode($set, $s);
        if ($set['phone_question']) { $o['text'] = $s['text']; $o['emoji'] = $s['emoji']; $o['quote'] = $s['quote'] ?? null; }
        if ($s['hint_shown'] && $s['hint']) $o['hint'] = $s['hint'];
        if ($set['phone_media'] && $s['image']) { $o['image'] = $s['image']; $o['blur'] = $s['blur']; }
        if (isset($s['options'])) {
            $opts = $s['options'];
            if ($s['type'] === 'order') $opts = order_scramble($s, $r['id'] . ($set['shuffle_options'] ? '|' . $p['id'] : ''));
            elseif ($set['shuffle_options'] && !$symbols) $opts = seeded_shuffle($opts, $r['id'] . '|' . $p['id']);
            $o['symbols'] = $symbols;
            // Simbolis ir spalva telefone: pagal vietą. Nemaišant ji sutampa su ekranu.
            $o['options'] = array_map(fn($x) => $symbols ? ['id' => $x['id']] : $x, $opts);
        }
        if ($s['type'] === 'pairs') {
            $o['left'] = $s['left'];
            $o['right'] = $set['shuffle_options'] ? seeded_shuffle($s['right'], $r['id'] . '|' . $p['id']) : $s['right'];
        }
        if ($s['type'] === 'number') $o['number'] = $s['number'];
        if ($s['type'] === 'scale') $o['scale'] = $s['scale'];
        foreach ($jk as $j) if ($j['round_id'] === $r['id']) {
            if ($j['kind'] === 'fifty') $o['removed'] = unjs($j['data']);
            if ($j['kind'] === 'x2') $o['x2'] = true;
        }
        $o['can_fifty'] = in_array($s['type'], ['single', 'whowrote'], true) && count($s['options']) >= 3;
        $a = row('SELECT * FROM kal_answers WHERE round_id=? AND participant_id=?', [$r['id'], $p['id']]);
        $v = $a ? json_decode($a['value'], true) : null;
        $o['answer'] = $v;
        $st['round'] = $o;
        if ($g['phase'] === 'reveal') {
            $res = round_result($r, $set['anonymous']);
            $st['result'] = [
                'answered' => (bool)$a, 'mine' => $a ? answer_text($s, $v) : null, 'scored' => $s['scored'], 'voided' => (bool)$r['voided'],
                'ok' => $a && $a['is_correct'], 'acc' => $a ? (float)$a['acc'] : 0.0, 'elapsed' => $a ? $a['elapsed_ms'] : null,
                'points' => $set['phone_points'] && $a ? $a['points'] : null, 'extra' => $set['phone_points'] && $a ? unjs($a['extra']) : [],
                'lost_wager' => !$a && !empty($s['wagers'][$p['id']]),
                'correct' => $set['phone_correct'] ? $res['correct_text'] : null, 'up' => $showRank && $p['rank_prev'] ? $p['rank_prev'] - $p['rank_now'] : 0,
                'fact' => $set['show_fact'] ? $s['fact'] : '',
            ];
            if (!$s['scored']) $st['result']['stats'] = array_intersect_key($res, array_flip(['n', 'options', 'scale', 'avg', 'labels']));
            elseif ($set['phone_correct']) $st['result']['same'] = $res['n'] ? (int)round(100 * $res['ok'] / $res['n']) : 0;
        }
    }
    if ($g['phase'] === 'finished' || $g['phase'] === 'awards' || $g['phase'] === 'summary') $st['card'] = player_card($g, $p);
    return $st;
}
function order_scramble(array $s, string $seed): array {
    $o = seeded_shuffle($s['options'], $seed);
    if (array_column($o, 'id') === $s['correct']) $o[] = array_shift($o);
    return $o;
}
function player_card(array $g, array $p): array {
    $x = row('SELECT COUNT(*) n, COALESCE(SUM(a.is_correct),0) ok, MIN(CASE WHEN a.is_correct=1 THEN a.elapsed_ms END) fast, AVG(a.elapsed_ms) av
              FROM kal_answers a JOIN kal_rounds r ON r.id=a.round_id WHERE a.participant_id=? AND r.closed=1 AND r.voided=0 AND r.snapshot LIKE ?', [$p['id'], '%"scored":true%']);
    $total = count(array_filter(game_rounds($g['id']), fn($r) => !$r['voided'] && $r['snap']['scored']));
    return ['title' => $g['title'], 'date' => substr($g['finished_at'] ?? $g['created_at'], 0, 10), 'name' => $p['name'], 'avatar' => $p['avatar'], 'score' => $p['score'], 'rank' => $p['rank_now'],
        'of' => (int)val('SELECT COUNT(*) FROM kal_participants WHERE game_id=? AND kicked=0', [$g['id']]),
        'ok' => (int)$x['ok'], 'total' => $total, 'fast' => $x['fast'], 'streak' => $p['best_streak'],
        'awards' => array_values(array_filter(awards($g), fn($a) => $a['name'] === $p['name']))];
}

function screen_state(array $g): array {
    $set = $g['settings'];
    $st = base_state($g);
    $st['set'] = array_intersect_key($set, array_flip(['screen_options', 'screen_counter', 'screen_names', 'show_fact', 'snow', 'sound', 'music', 'volume', 'board_size', 'freeze_board']));
    $st['players'] = array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name'], 'avatar' => $p['avatar'], 'team' => $p['team']], participants($g['id']));
    $r = load_round($g['round_id']);
    if ($r && in_array($g['phase'], ['question', 'reveal'], true)) {
        $s = $r['snap'];
        $o = round_times($r) + array_intersect_key($s, array_flip(['text', 'emoji', 'image', 'blur', 'audio', 'quote', 'number', 'scale']));
        if ($s['hint_shown'] && $s['hint']) $o['hint'] = $s['hint'];
        $symbols = symbols_mode($set, $s);
        if (isset($s['options']) && ($set['screen_options'] || $symbols) && $s['type'] !== 'mostlikely')
            $o['options'] = $s['type'] === 'order' ? order_scramble($s, (string)$r['id']) : $s['options'];
        if ($s['type'] === 'pairs' && $set['screen_options']) { $o['left'] = $s['left']; $o['right'] = $s['right']; }
        // Kai telefonuose tvarka sumaišyta, spalvos ekrane tik klaidintų.
        $o['neutral'] = $s['type'] === 'order' || ($set['shuffle_options'] && !$symbols);
        $st['round'] = $o;
        if ($g['phase'] === 'reveal') {
            $st['result'] = round_result($r, $set['anonymous']);
            $st['result']['fact'] = $set['show_fact'] ? $s['fact'] : '';
            $f = $s['scored'] && !$r['voided'] ? row('SELECT p.name, p.avatar, a.elapsed_ms FROM kal_answers a JOIN kal_participants p ON p.id=a.participant_id WHERE a.round_id=? AND a.is_correct=1 AND p.kicked=0 ORDER BY a.elapsed_ms LIMIT 1', [$r['id']]) : null;
            $st['result']['fastest'] = $f;
        }
    }
    if ($g['phase'] === 'wager') $st['wagered'] = (int)val('SELECT COUNT(*) FROM kal_participants WHERE game_id=? AND kicked=0 AND wager>0', [$g['id']]);
    if ($g['phase'] === 'board') { $st['board'] = $set['freeze_board'] ? null : board($g, $set['board_size']); $st['team_board'] = $set['freeze_board'] ? [] : team_board($g); }
    if (in_array($g['phase'], ['podium', 'finished'], true)) { $st['board'] = board($g, 10); $st['team_board'] = team_board($g); }
    if ($g['phase'] === 'awards') $st['awards'] = awards($g);
    if ($g['phase'] === 'summary') $st['summary'] = array_map(fn($r) => ['text' => $r['snap']['text'], 'type' => $r['snap']['type'], 'res' => round_result($r, $set['anonymous'])], opinion_rounds($g['id']));
    return $st;
}
/** „Kas greitesnis“ užduotis: paspaudimai „Padariau!“ saugomi tarp reakcijų su ženklu „done“. */
function is_race(array $g): bool { return ($g['overlay']['kind'] ?? '') === 'task' && ($g['overlay']['mode'] ?? '') === 'race'; }
function race_done(array $g): array {
    return array_map(fn($x) => ['id' => $x['id'], 'name' => $x['name'], 'avatar' => $x['avatar'], 'ms' => $x['at'] - $g['overlay']['at']], rows("SELECT p.id, p.name, p.avatar, MIN(r.at_ms) at FROM kal_reactions r JOIN kal_participants p ON p.id=r.participant_id WHERE r.game_id=? AND r.emoji='done' AND r.at_ms>=? AND p.kicked=0 GROUP BY p.id, p.name, p.avatar ORDER BY at, MIN(r.id)", [$g['id'], $g['overlay']['at']]));
}
/** Greitai kintantys dalykai ekranui: skaitiklis, reakcijos, efektai. */
function live_bits(array $g, int $after): array {
    $now = now_ms();
    $out = ['now' => $now, 'v' => $g['version'], 'fx' => $g['fx'] ?: null, 'answered' => [], 'active' => 0, 'reactions' => []];
    if ($g['phase'] === 'question') {
        $out['answered'] = array_map('intval', array_column(rows('SELECT a.participant_id FROM kal_answers a JOIN kal_participants p ON p.id=a.participant_id WHERE a.round_id=? AND a.received_at<=? AND p.kicked=0', [$g['round_id'], $now]), 'participant_id'));
    }
    if ($g['phase'] === 'wager') $out['wagered'] = (int)val('SELECT COUNT(*) FROM kal_participants WHERE game_id=? AND kicked=0 AND wager>0', [$g['id']]);
    if (is_race($g)) $out['done'] = race_done($g);
    $out['active'] = (int)val('SELECT COUNT(*) FROM kal_participants WHERE game_id=? AND kicked=0 AND (is_bot=1 OR last_seen>?)', [$g['id'], $now - ACTIVE_MS]);
    if ($after < 0) $out['last_reaction'] = (int)val('SELECT COALESCE(MAX(id),0) FROM kal_reactions WHERE game_id=?', [$g['id']]);
    else $out['reactions'] = rows('SELECT r.id, r.emoji, p.name FROM kal_reactions r JOIN kal_participants p ON p.id=r.participant_id WHERE r.game_id=? AND r.id>? AND r.emoji<>\'done\' ORDER BY r.id LIMIT 40', [$g['id'], $after]);
    return $out;
}
