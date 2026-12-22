<?php
if (!defined('KAL')) { http_response_code(404); exit; }
require_once __DIR__ . '/import.php';
require_once __DIR__ . '/show.php';

function int_in(array $in, string $k): int { return (int)(is_scalar($in[$k] ?? null) ? $in[$k] : 0); }

/* ================= Klausimai ================= */
function question_out(array $q): array { $q['data'] = unjs($q['data']) ?: new stdClass(); return $q; }

function api_a_init(array $in): array {
    return [
        'me' => ['id' => need_admin()['id'], 'weak_pin' => pin_decrypt(need_admin()['pin_enc']) === '1111'],
        'quizzes' => rows('SELECT z.*, (SELECT COUNT(*) FROM kal_questions q WHERE q.quiz_id=z.id) n FROM kal_quizzes z ORDER BY z.id DESC'),
        'games' => rows("SELECT id, title, code, is_test, phase, created_at FROM kal_games WHERE phase<>'finished' ORDER BY id DESC"),
        'settings_def' => array_map(fn($s) => ['key' => $s[0], 'group' => $s[1], 'label' => $s[2], 'type' => $s[3], 'hint' => $s[5], 'opt' => $s[6] ?? null], settings_def()),
        'defaults' => settings_global(),
        'show' => show_catalog(),
        'site' => ['title' => site_title(), 'allow_register' => setting_raw('allow_register', '1') === '1', 'allow_suggest' => setting_raw('allow_suggest', '1') === '1'],
        'ai' => setting_raw('ai_key') !== '',
        'suggestions' => (int)val("SELECT COUNT(*) FROM kal_suggestions WHERE status='new'"),
    ];
}
function api_a_quiz_save(array $in): array {
    $t = clean($in['title'] ?? '', 120) ?: fail('Įrašyk pavadinimą.');
    if ($id = int_in($in, 'id')) update('kal_quizzes', ['title' => $t], $id);
    else $id = insert('kal_quizzes', ['title' => $t, 'created_at' => now_dt()]);
    return ['id' => $id];
}
function api_a_quiz_delete(array $in): array {
    $id = int_in($in, 'id');
    if (val("SELECT id FROM kal_games WHERE quiz_id=? AND phase<>'finished' LIMIT 1", [$id])) fail('Šis kvizas naudojamas nebaigtame žaidime.');
    q('DELETE FROM kal_questions WHERE quiz_id=?', [$id]);
    q('DELETE FROM kal_quizzes WHERE id=?', [$id]);
    return ['ok' => true];
}
function api_a_quiz_copy(array $in): array {
    $z = row('SELECT * FROM kal_quizzes WHERE id=?', [int_in($in, 'id')]) ?? fail('Kvizas nerastas.');
    $new = insert('kal_quizzes', ['title' => mb_substr($z['title'] . ' (kopija)', 0, 120), 'created_at' => now_dt()]);
    $map = [];
    foreach (rows('SELECT * FROM kal_questions WHERE quiz_id=? ORDER BY sort, id', [$z['id']]) as $q) { $old = $q['id']; unset($q['id']); $q['quiz_id'] = $new; $map[$old] = insert('kal_questions', $q); }
    foreach (rows("SELECT * FROM kal_questions WHERE quiz_id=? AND type='whowrote'", [$new]) as $q) {
        $d = unjs($q['data']); $d['source_id'] = $map[$d['source_id'] ?? 0] ?? 0;
        update('kal_questions', ['data' => js($d)], $q['id']);
    }
    return ['id' => $new];
}
function api_a_questions(array $in): array {
    return ['questions' => array_map('question_out', rows('SELECT * FROM kal_questions WHERE quiz_id=? ORDER BY sort, id', [int_in($in, 'quiz_id')]))];
}
function api_a_question_save(array $in): array {
    $d = question_clean($in);
    $quiz = int_in($in, 'quiz_id');
    if ($id = int_in($in, 'id')) {
        row('SELECT id FROM kal_questions WHERE id=?', [$id]) ?? fail('Klausimas nerastas.');
        update('kal_questions', $d, $id);
    } else {
        row('SELECT id FROM kal_quizzes WHERE id=?', [$quiz]) ?? fail('Kvizas nerastas.');
        $id = question_insert($quiz, $d);
    }
    // „Greitas klausimas“: iškart įterpiamas į vykstantį žaidimą kaip kitas.
    if ($gid = int_in($in, 'insert_game')) game_tx($gid, function (array &$g) use ($id) {
        array_splice($g['queue'], max(0, min(count($g['queue']), $g['pos'] + 1)), 0, [$id]);
    });
    return ['id' => $id];
}
function api_a_question_delete(array $in): array { q('DELETE FROM kal_questions WHERE id=?', [int_in($in, 'id')]); return ['ok' => true]; }
function api_a_question_copy(array $in): array {
    $q = row('SELECT * FROM kal_questions WHERE id=?', [int_in($in, 'id')]) ?? fail('Klausimas nerastas.');
    q('UPDATE kal_questions SET sort=sort+1 WHERE quiz_id=? AND sort>?', [$q['quiz_id'], $q['sort']]);
    unset($q['id']); $q['sort']++;
    return ['id' => insert('kal_questions', $q)];
}
function api_a_question_sort(array $in): array {
    foreach (array_values((array)($in['ids'] ?? [])) as $i => $id) q('UPDATE kal_questions SET sort=? WHERE id=? AND quiz_id=?', [$i, (int)$id, int_in($in, 'quiz_id')]);
    return ['ok' => true];
}
function api_a_upload(array $in): array {
    $f = $_FILES['file'] ?? null;
    if (!$f || !is_uploaded_file($f['tmp_name'] ?? '')) fail(in_array($f['error'] ?? 0, [1, 2], true) ? 'Failas per didelis šiam serveriui (riba ' . ini_get('upload_max_filesize') . ').' : 'Failo įkelti nepavyko.');
    if ($f['size'] > 20 * 1048576) fail('Failas per didelis (iki 20 MB).');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $img = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $aud = ['audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'video/mp4' => 'm4a', 'audio/aac' => 'aac', 'audio/x-hx-aac-adts' => 'aac', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav'];
    $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    if ($mime === 'application/octet-stream' && $ext === 'mp3') $mime = 'audio/mpeg'; // MP3 su didele ID3 antrašte
    $kind = isset($img[$mime]) ? 'image' : (isset($aud[$mime]) ? 'audio' : fail('Tinka JPG, PNG, WEBP, GIF nuotraukos ir MP3, M4A, WAV garsas.'));
    $name = date('ymd') . '-' . bin2hex(random_bytes(8)) . '.' . ($img[$mime] ?? $aud[$mime]);
    if (!@move_uploaded_file($f['tmp_name'], ROOT . "/uploads/$name")) fail('Nepavyko išsaugoti. Patikrink, ar aplankas „uploads“ leidžia rašyti.', 500);
    @chmod(ROOT . "/uploads/$name", 0644); // kai kur įkeltą failą kitaip gali skaityti tik PHP
    return ['file' => $name, 'kind' => $kind];
}
function api_a_import(array $in): array { return import_csv(int_in($in, 'quiz_id'), is_string($in['csv'] ?? null) ? $in['csv'] : ''); }
function csv_out(string $name, array $lines): never {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    // Excel tekstą, prasidedantį = + - @, laikytų formule.
    foreach ($lines as $l) fputcsv($o, array_map(fn($x) => is_string($x) && preg_match('/^[=+\-@\t]/', $x) && !is_numeric($x) ? "'" . $x : $x, $l), ';', '"', '');
    exit;
}
function api_a_export_questions(array $in): never { csv_out('klausimai.csv', export_lines((int)($_GET['id'] ?? 0))); }
function api_a_export_results(array $in): never {
    $g = game_by_id((int)($_GET['id'] ?? 0));
    $rs = game_rounds($g['id']);
    $lines = [[...['Vieta', 'Vardas', 'Taškai', 'Teisingi', 'Bendras laikas (s)'], ...array_map(fn($r) => $r['snap']['text'] . ($r['voided'] ? ' (anuliuotas)' : ''), $rs)]];
    $ans = [];
    foreach ($rs as $r) foreach (rows('SELECT * FROM kal_answers WHERE round_id=?', [$r['id']]) as $a) $ans[$r['id']][$a['participant_id']] = answer_text($r['snap'], json_decode($a['value'], true)) . ($r['snap']['scored'] ? " [{$a['points']}]" : '');
    $anon = $g['settings']['anonymous'];
    foreach (board($g) as $b) {
        $ms = (int)val('SELECT total_ms FROM kal_participants WHERE id=?', [$b['id']]);
        $lines[] = [...[$b['rank'], $b['name'], $b['score'], $b['correct'], fmt_num($ms / 1000)], ...array_map(fn($r) => !$r['snap']['scored'] && $anon ? '(anonimiška)' : ($ans[$r['id']][$b['id']] ?? ''), $rs)];
    }
    csv_out('rezultatai.csv', $lines);
}

/* ================= Žaidėjai ================= */
function api_a_players(array $in): array {
    return ['players' => array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name'], 'pin' => pin_decrypt($p['pin_enc']) ?? '????', 'avatar' => $p['avatar'], 'admin' => (bool)$p['is_admin'], 'blocked' => (bool)$p['is_blocked'], 'created' => $p['created_at'], 'last' => $p['last_login'], 'games' => $p['n'], 'wish' => $p['wish']],
        rows('SELECT p.*, (SELECT COUNT(*) FROM kal_participants x WHERE x.player_id=p.id) n FROM kal_players p ORDER BY p.is_admin DESC, p.name'))];
}
function api_a_player_save(array $in): array {
    $me = need_admin();
    $id = int_in($in, 'id');
    $d = [];
    if (isset($in['name'])) {
        $n = preg_replace('/\s+/u', ' ', clean($in['name'], 20));
        if (mb_strlen($n) < 2) fail('Vardas per trumpas.');
        $d += ['name' => $n, 'name_key' => name_key($n)];
    }
    if (isset($in['pin'])) $d['pin_enc'] = pin_encrypt(check_pin_format($in['pin']));
    if (isset($in['admin'])) { if ($id === $me['id'] && !$in['admin']) fail('Pats sau admin teisių atimti negali.'); $d['is_admin'] = $in['admin'] ? 1 : 0; }
    if (isset($in['blocked'])) { if ($id === $me['id']) fail('Savęs užblokuoti negali.'); $d['is_blocked'] = $in['blocked'] ? 1 : 0; }
    try {
        if ($id) update('kal_players', $d, $id);
        else $id = insert('kal_players', $d + ['created_at' => now_dt()]);
    } catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) === 1062) fail('Toks vardas jau yra.'); throw $e; }
    if (isset($d['name'])) q("UPDATE kal_participants pa JOIN kal_games g ON g.id=pa.game_id SET pa.name=? WHERE pa.player_id=? AND g.phase<>'finished'", [$d['name'], $id]);
    if (isset($in['pin']) && $id !== $me['id']) q('DELETE FROM kal_sessions WHERE player_id=?', [$id]);
    // Pakeitus PIN nuimamas ir laikinas prisijungimo blokavimas.
    if (isset($in['pin'])) q("DELETE a FROM kal_attempts a JOIN kal_players p ON p.name_key=a.name_key WHERE a.kind='login' AND p.id=?", [$id]);
    return ['id' => $id];
}
function api_a_player_delete(array $in): array {
    $id = int_in($in, 'id');
    if ($id === need_admin()['id']) fail('Savęs ištrinti negali.');
    q('DELETE FROM kal_sessions WHERE player_id=?', [$id]);
    q('DELETE FROM kal_suggestions WHERE player_id=?', [$id]);
    q('DELETE FROM kal_santa WHERE giver_id=? OR receiver_id=?', [$id, $id]);
    q('UPDATE kal_participants SET player_id=NULL WHERE player_id=?', [$id]);
    q('DELETE FROM kal_players WHERE id=?', [$id]);
    return ['ok' => true];
}

/* ================= Pasiūlymai, Slaptas Senelis, nustatymai ================= */
function api_a_suggestions(array $in): array {
    return ['items' => array_map(function ($s) { $s['data'] = unjs($s['data']); return $s; }, rows("SELECT s.*, p.name, p.avatar FROM kal_suggestions s JOIN kal_players p ON p.id=s.player_id WHERE s.status='new' ORDER BY s.id"))];
}
function api_a_suggestion(array $in): array {
    $s = row("SELECT s.*, p.name FROM kal_suggestions s JOIN kal_players p ON p.id=s.player_id WHERE s.id=? AND s.status='new'", [int_in($in, 'id')]) ?? fail('Pasiūlymas jau peržiūrėtas.');
    if (!empty($in['accept'])) {
        row('SELECT id FROM kal_quizzes WHERE id=?', [int_in($in, 'quiz_id')]) ?? fail('Pasirink kvizą.');
        question_insert(int_in($in, 'quiz_id'), question_clean(['type' => $s['type'], 'text' => $s['text'], 'data' => unjs($s['data']), 'fact' => 'Klausimo autorius: ' . $s['name']]));
    }
    update('kal_suggestions', ['status' => empty($in['accept']) ? 'rejected' : 'accepted'], $s['id']);
    return ['ok' => true];
}
function api_a_santa(array $in): array {
    return ['drawn' => array_map('intval', array_column(rows('SELECT giver_id FROM kal_santa'), 'giver_id')), 'at' => val('SELECT MAX(created_at) FROM kal_santa')];
}
function api_a_santa_draw(array $in): array {
    $ids = array_values(array_unique(array_map('intval', (array)($in['ids'] ?? []))));
    $ids = array_values(array_filter($ids, fn($i) => val('SELECT id FROM kal_players WHERE id=?', [$i])));
    if (count($ids) < 3) fail('Reikia bent 3 dalyvių.');
    // Vienas ratas: niekas negauna savęs ir niekas nelieka be dovanos.
    for ($i = count($ids) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
    db()->beginTransaction();
    q('DELETE FROM kal_santa');
    foreach ($ids as $i => $id) insert('kal_santa', ['giver_id' => $id, 'receiver_id' => $ids[($i + 1) % count($ids)], 'created_at' => now_dt()]);
    db()->commit();
    return ['n' => count($ids)];
}
function api_a_santa_clear(array $in): array { q('DELETE FROM kal_santa'); return ['ok' => true]; }
function api_a_settings_save(array $in): array {
    if (isset($in['title'])) setting_save('title', clean($in['title'], 60) ?: DEFAULT_TITLE);
    foreach (['allow_register', 'allow_suggest'] as $k) if (isset($in[$k])) setting_save($k, $in[$k] ? '1' : '0');
    if (is_array($in['defaults'] ?? null)) setting_save('game_defaults', js(array_merge(settings_global(), settings_clean($in['defaults']))));
    return ['ok' => true];
}

/* ================= Žaidimo valdymas ================= */
function api_a_game_create(array $in): array {
    $quiz = int_in($in, 'quiz_id');
    $ids = array_column(rows('SELECT id FROM kal_questions WHERE quiz_id=? ORDER BY sort, id', [$quiz]), 'id');
    if (!$ids) fail('Šiame kvize dar nėra klausimų.');
    if (!empty($in['shuffle'])) shuffle($ids);
    $abc = 'ABCDEFGHJKLMNPRSTUVZ23456789';
    do { $code = ''; for ($i = 0; $i < 4; $i++) $code .= $abc[random_int(0, strlen($abc) - 1)]; } while (val('SELECT id FROM kal_games WHERE code=?', [$code]));
    $test = !empty($in['test']);
    $id = insert('kal_games', ['quiz_id' => $quiz, 'title' => clean($in['title'] ?? '', 120) ?: site_title(), 'code' => $code, 'screen_key' => bin2hex(random_bytes(10)), 'is_test' => $test ? 1 : 0,
        'queue' => js($ids), 'settings' => js(settings_global()), 'overlay' => '[]', 'fx' => '[]', 'created_at' => now_dt()]);
    if ($test) {
        $names = ['Rudolfas', 'Snieguolė', 'Besmegenis', 'Eglutė', 'Kūčiukas', 'Varpelis', 'Mandarinas', 'Žvaigždutė', 'Pūga', 'Imbierukas', 'Snaigė', 'Meduolis'];
        $av = ['🦌', '❄️', '⛄', '🎄', '🍪', '🔔', '🍊', '⭐', '🐧', '🍫', '🐰', '🎁'];
        for ($i = 0; $i < max(0, min(12, int_in($in, 'bots'))); $i++) insert('kal_participants', ['game_id' => $id, 'name' => $names[$i], 'avatar' => $av[$i], 'is_bot' => 1, 'team' => $i % 2]);
    }
    publish(game_by_id($id));
    return ['id' => $id, 'code' => $code];
}
function api_a_game_delete(array $in): array {
    $g = game_by_id(int_in($in, 'id'));
    q('DELETE a FROM kal_answers a JOIN kal_rounds r ON r.id=a.round_id WHERE r.game_id=?', [$g['id']]);
    q('DELETE j FROM kal_jokers j JOIN kal_participants p ON p.id=j.participant_id WHERE p.game_id=?', [$g['id']]);
    foreach (['kal_rounds', 'kal_participants', 'kal_reactions'] as $t) q("DELETE FROM $t WHERE game_id=?", [$g['id']]);
    q('DELETE FROM kal_games WHERE id=?', [$g['id']]);
    @unlink(ROOT . "/runtime/{$g['code']}.json"); @unlink(ROOT . "/runtime/{$g['code']}.lock"); @unlink(ROOT . "/runtime/{$g['code']}.net");
    return ['ok' => true];
}

/** Pasiruošimo patikra: klausimai, failai, serveris. Greitį ir failų pasiekiamumą matuoja naršyklė. */
function api_a_check(array $in): array {
    $gid = int_in($in, 'game_id');
    $g = $gid ? game_by_id($gid) : null;
    $all = $g ? ($g['queue'] ? rows('SELECT * FROM kal_questions WHERE id IN (' . implode(',', $g['queue']) . ')') : [])
        : rows('SELECT * FROM kal_questions WHERE quiz_id=? ORDER BY sort, id', [int_in($in, 'quiz_id')]);
    $by = array_column($all, null, 'id');
    $order = $g ? $g['queue'] : array_keys($by);
    $issues = $files = $texts = []; $open = []; $scored = 0;
    foreach ($order as $i => $id) {
        $nr = $i + 1; $q = $by[$id] ?? null;
        $add = function (string $level, string $msg) use (&$issues, $nr, $q) { $issues[] = ['level' => $level, 'nr' => $nr, 'msg' => $msg, 'text' => $q['text'] ?? '', 'q' => $q ? question_out($q) : null]; };
        if (!$q) { $add('bad', 'Klausimas ištrintas. Žaidime jis bus praleistas.'); continue; }
        $d = unjs($q['data']);
        try { question_clean(['data' => $d] + $q); } catch (UserError $e) { $add('bad', $e->getMessage()); }
        if (!in_array($q['type'], OPINION_TYPES, true) && $q['mult'] > 0) $scored++;
        foreach (['image' => 'Nuotraukos', 'audio' => 'Garso'] as $k => $label) {
            if ($q[$k] === '') continue;
            $path = ROOT . '/uploads/' . basename($q[$k]); $size = is_file($path) ? (int)filesize($path) : 0;
            if (!$size) { $add('bad', "$label failo serveryje nėra. Įkelk iš naujo."); continue; }
            if ($k === 'image' && !@getimagesize($path)) $add('bad', 'Nuotraukos failas sugadintas. Įkelk iš naujo.');
            if ($size > ($k === 'image' ? 4 : 12) * 1048576) $add('warn', "$label failas didelis (" . round($size / 1048576) . ' MB), ekranas jį krausis ilgiau.');
            if ((fileperms($path) & 0044) !== 0044) @chmod($path, 0644);
            $files[] = ['nr' => $nr, 'file' => $q[$k], 'text' => $q['text'], 'q' => question_out($q)];
        }
        if (in_array($q['kind'], ['image', 'reveal'], true) && $q['image'] === '') $add('warn', 'Nuotraukos klausimas be nuotraukos.');
        if ($q['kind'] === 'song' && $q['audio'] === '') $add('warn', 'Dainos klausimas be garso.');
        $o = array_map(fn($x) => mb_strtolower(trim((string)$x)), array_merge($d['options'] ?? [], $d['items'] ?? []));
        if (count($o) !== count(array_unique($o))) $add('bad', 'Du atsakymai vienodi.');
        if ($q['type'] === 'open') $open[] = (int)$q['id'];
        if ($q['type'] === 'whowrote' && (!$open || (!empty($d['source_id']) && !in_array((int)$d['source_id'], $open, true)))) $add('warn', 'Prieš „Kas tai parašė?“ turi eiti jo laisvo atsakymo klausimas, kitaip bus praleistas.');
        $t = norm_text($q['text']) . '|' . $q['emoji'] . '|' . $q['image'] . '|' . $q['audio'] . '|' . $q['data'];
        if (isset($texts[$t])) $add('warn', "Toks pat kaip {$texts[$t]} klausimas."); else $texts[$t] = $nr;
    }
    $server = [];
    $probe = null; $name = 'check-' . bin2hex(random_bytes(4)) . '.json';
    foreach (glob(ROOT . '/runtime/check-*.json') ?: [] as $old) if (filemtime($old) < time() - 60) @unlink($old);
    if (@file_put_contents(ROOT . "/runtime/$name", '{"ok":1}') !== false) $probe = $name;
    else $server[] = ['level' => 'warn', 'msg' => 'Aplankas „runtime“ neleidžia rašyti. Žaidimas veiks, bet serveriui bus sunkiau.'];
    if (!is_writable(ROOT . '/uploads')) $server[] = ['level' => 'warn', 'msg' => 'Aplankas „uploads“ neleidžia rašyti, naujų failų įkelti nepavyks.'];
    $lead = ($g ? $g['settings'] : settings_global())['lead_sec'];
    if ($lead < 3) $server[] = ['level' => 'warn', 'msg' => "Atgalinis skaičiavimas tik $lead s. Nustatymuose rinkis bent 3–4 s."];
    return ['total' => count($order), 'scored' => $scored, 'issues' => $issues, 'files' => $files, 'server' => $server, 'probe' => $probe];
}
/** Greičio matavimui: panašus darbas kaip telefono užklausos. */
function api_a_ping(array $in): array { val('SELECT COUNT(*) FROM kal_games'); return ['ok' => true]; }

/** Viskas, ko reikia vedėjo pultui, įskaitant teisingus atsakymus. */
function api_a_live(array $in): array {
    $id = int_in($in, 'id');
    tick($id);
    $g = game_by_id($id);
    $st = base_state($g) + live_bits($g, PHP_INT_MAX);
    $st['id'] = $g['id']; $st['settings'] = $g['settings']; $st['next_mult'] = $g['next_mult']; $st['screen_key'] = $g['screen_key']; $st['quiz_id'] = $g['quiz_id'];
    $now = now_ms(); $net = net_read($g['code']);
    $st['gift'] = isset($net['gift']) ? ['title' => $net['gift']['title'], 'pts' => $net['gift']['pts'], 'n' => count($net['gift']['ids'])] : null;
    $st['screen'] = isset($net['screen']) ? ['on' => $net['screen']['at'] > $now - 15000] + array_diff_key($net['screen'], ['at' => 0]) : null;
    $st['players'] = array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name'], 'avatar' => $p['avatar'], 'team' => $p['team'], 'bot' => (bool)$p['is_bot'], 'kicked' => (bool)$p['kicked'], 'score' => $p['score'], 'rank' => $p['rank_now'], 'streak' => $p['streak'], 'bonus' => $p['bonus'], 'net' => net_level($p, $net, $now)], participants($g['id'], true));
    $r = load_round($g['round_id']);
    if ($r) {
        $s = $r['snap'];
        $ans = rows('SELECT a.*, p.name, p.avatar FROM kal_answers a JOIN kal_participants p ON p.id=a.participant_id WHERE a.round_id=? AND a.received_at<=? ORDER BY a.elapsed_ms', [$r['id'], $now]);
        $st['round'] = round_times($r) + ['closed' => (bool)$r['closed'], 'question_id' => $r['question_id'], 'text' => $s['text'], 'emoji' => $s['emoji'], 'image' => $s['image'], 'audio' => $s['audio'], 'quote' => $s['quote'] ?? null, 'hint' => $s['hint'], 'hint_shown' => $s['hint_shown'], 'fact' => $s['fact'],
            'correct' => correct_text($s, $ans), 'correct_ids' => $s['correct'] ?? [], 'options' => $s['options'] ?? null, 'accept' => $s['accept'] ?? null, 'num' => $s['answer'] ?? null];
        $anon = $g['settings']['anonymous'] && !$s['scored'];
        $st['answers'] = array_map(fn($a) => ['id' => $a['id'], 'name' => $anon ? 'Anonimas' : $a['name'], 'avatar' => $anon ? '🎭' : $a['avatar'], 'text' => answer_text($s, json_decode($a['value'], true)), 'ms' => $a['elapsed_ms'], 'points' => $a['points'], 'ok' => (bool)$a['is_correct'], 'acc' => (float)$a['acc'], 'hidden' => (bool)$a['hidden']], $ans);
    }
    $done = [];
    foreach (game_rounds($g['id'], false) as $x) $done[$x['question_id']] = ['round' => $x['id'], 'voided' => (bool)$x['voided'], 'closed' => (bool)$x['closed']];
    $qs = $g['queue'] ? array_column(rows('SELECT id, type, kind, text, emoji, mult, wager, time_sec FROM kal_questions WHERE id IN (' . implode(',', $g['queue']) . ')'), null, 'id') : [];
    $st['queue'] = array_map(fn($i) => ($qs[$i] ?? ['id' => $i, 'type' => '', 'kind' => '', 'text' => '(ištrintas klausimas)', 'emoji' => '', 'mult' => 1, 'wager' => 0, 'time_sec' => null]) + ['done' => $done[$i] ?? null], $g['queue']);
    return $st;
}

/** Visi gyvi vedėjo veiksmai. Senos versijos „Toliau“ ignoruojamas – dvigubas paspaudimas nieko nepraleis. */
function api_a_do(array $in): array {
    $act = is_string($in['act'] ?? null) ? $in['act'] : '';
    $v = $in['val'] ?? null;
    $n = is_numeric($v) ? (int)$v : 0;
    game_tx(int_in($in, 'id'), function (array &$g) use ($act, $v, $n, $in) {
        $r = $g['round_id'] ? load_round($g['round_id']) : null;
        $inQ = $g['phase'] === 'question' && $r;
        $saveSnap = fn(array $s) => update('kal_rounds', ['snapshot' => js($s)], $r['id']);
        // Einant toliau pertrauka baigiasi pati.
        if (in_array($act, ['next', 'goto', 'skip', 'replay', 'board', 'podium', 'finish'], true) && is_break($g) && !($act === 'next' && isset($in['v']) && (int)$in['v'] !== $g['version'])) { if (!empty($g['overlay']['held'])) $g['paused_at'] = null; $g['overlay'] = []; }
        $done = show_do($g, $r, $act, $v);
        if ($done !== null) return $done;
        switch ($act) {
            case 'next':
                if (isset($in['v']) && (int)$in['v'] !== $g['version']) return false;
                advance($g); break;
            case 'goto': goto_question_safe($g, $r); goto_question($g, max(0, $n)); break;
            case 'skip': goto_question_safe($g, $r); goto_question($g, $g['pos'] + 1); break;
            case 'replay':
                if ($g['pos'] < 0 || !isset($g['queue'][$g['pos']])) fail('Nėra ko kartoti.');
                if ($r) { q('UPDATE kal_rounds SET voided=1, closed=1 WHERE id=?', [$r['id']]); q('DELETE FROM kal_jokers WHERE round_id=?', [$r['id']]); recompute_game($g['id']); }
                goto_question($g, $g['pos'], true); break;
            case 'void':
                $x = $n ? load_round($n) : $r;
                if (!$x || $x['game_id'] !== $g['id'] || !$x['closed']) fail('Anuliuoti galima tik jau parodytą klausimą.');
                q('UPDATE kal_rounds SET voided=1-voided WHERE id=?', [$x['id']]); recompute_game($g['id']); break;
            case 'pause':
                if ($g['paused_at']) return false;
                if (!$inQ && $g['phase'] !== 'wager' && !$g['phase_ends']) fail('Dabar nėra ko stabdyti.');
                if ($inQ && now_ms() > $r['ends_at']) fail('Laikas jau baigėsi.');
                $g['paused_at'] = now_ms(); break;
            case 'resume':
                if (!$g['paused_at']) return false;
                if (is_break($g)) $g['overlay'] = [];
                game_resume($g); break;
            case 'time':
                if (!$inQ) fail('Laiką keisti galima tik klausimo metu.');
                $ref = $g['paused_at'] ?? now_ms();
                if ($ref > $r['ends_at']) fail('Laikas jau baigėsi.');
                $end = max(max($ref, $r['starts_at']) + 2000, $r['ends_at'] + max(-60, min(120, $n)) * 1000);
                q('UPDATE kal_rounds SET ends_at=?, duration_ms=? WHERE id=?', [$end, $end - $r['starts_at'], $r['id']]); break;
            case 'hint':
                if (!$inQ || !$r['snap']['hint']) fail('Šis klausimas neturi užuominos.');
                $s = $r['snap']; $s['hint_shown'] = !$s['hint_shown']; $saveSnap($s); break;
            case 'board': if ($inQ) fail('Pirma užbaik klausimą.'); $g['round_id'] = null; show_board($g); $g['phase_ends'] = null; break;
            case 'podium': goto_question_safe($g, $r); $g['phase'] = 'podium'; $g['podium_step'] = 0; $g['round_id'] = null; $g['phase_ends'] = null; $g['paused_at'] = null; break;
            case 'finish': goto_question_safe($g, $r); $g['phase'] = 'finished'; $g['round_id'] = null; $g['paused_at'] = null; $g['finished_at'] = now_dt(); break;
            case 'next_mult': $g['next_mult'] = in_array($n, [1, 2, 3, 5], true) ? $n : 1; break;
            case 'settings': $g['settings'] = array_merge($g['settings'], settings_clean((array)$v)); if (!$g['settings']['auto_advance'] && in_array($g['phase'], ['reveal', 'board'], true)) $g['phase_ends'] = null; break;
            case 'message': $t = clean($v, 200); if (is_break($g)) { if ($t !== '') $g['overlay']['text'] = $t; break; } $g['overlay'] = $t === '' ? [] : ['type' => 'message', 'text' => $t]; break;
            case 'overlay_off': if (is_break($g)) break_end($g); else $g['overlay'] = []; break;
            case 'kick': q('UPDATE kal_participants SET kicked=1-kicked WHERE id=? AND game_id=?', [$n, $g['id']]); recompute_game($g['id']); break;
            case 'bonus':
                q('UPDATE kal_participants SET bonus=bonus+? WHERE id=? AND game_id=?', [max(-100000, min(100000, int_in($in, 'pts'))), $n, $g['id']]); recompute_game($g['id']); break;
            case 'team':
                $t = int_in($in, 'team'); if (!isset(team_list($g['settings'])[$t])) fail('Tokios komandos nėra.');
                q('UPDATE kal_participants SET team=? WHERE id=? AND game_id=?', [$t, $n, $g['id']]); break;
            case 'teams_mix':
                $ps = participants($g['id']); shuffle($ps); $c = count(team_list($g['settings']));
                foreach ($ps as $i => $p) q('UPDATE kal_participants SET team=? WHERE id=?', [$i % $c, $p['id']]); break;
            case 'queue':
                // Keičiama tik dar neparodytų klausimų eilė.
                $keep = array_slice($g['queue'], 0, max(0, $g['pos'] + 1));
                $rest = array_values(array_unique(array_map('intval', (array)$v)));
                $g['queue'] = array_merge($keep, array_values(array_filter($rest, fn($i) => val('SELECT id FROM kal_questions WHERE id=?', [$i])))); break;
            case 'hide_answer':
                q('UPDATE kal_answers a JOIN kal_rounds r ON r.id=a.round_id SET a.hidden=1-a.hidden WHERE a.id=? AND r.game_id=?', [$n, $g['id']]); break;
            case 'show_all_answers': if ($r) q('UPDATE kal_answers SET hidden=0 WHERE round_id=?', [$r['id']]); break;
            case 'accept_answer':
                // Užskaito žaidėjo įrašytą variantą visiems, kas parašė taip pat.
                $a = row('SELECT * FROM kal_answers WHERE id=?', [$n]);
                if (!$r || !$a || $a['round_id'] !== $r['id'] || $r['snap']['type'] !== 'text') fail('Užskaityti galima tik įrašomą atsakymą.');
                $s = $r['snap']; $s['accept'][] = (string)json_decode($a['value'], true); $saveSnap($s);
                if ($r['closed']) recompute_game($g['id']); break;
            case 'fix_correct':
                if (!$r) fail('Nėra klausimo.');
                $s = $r['snap'];
                if (in_array($s['type'], ['single', 'tf', 'multi'], true)) {
                    $ids = array_values(array_intersect(array_column($s['options'], 'id'), array_map('intval', (array)$v)));
                    if (!$ids) fail('Pažymėk bent vieną teisingą.');
                    $s['correct'] = $ids;
                } elseif ($s['type'] === 'number') $s['answer'] = (float)str_replace(',', '.', (string)$v);
                else fail('Šio tipo klausimui taisymas negalimas. Gali jį anuliuoti.');
                $saveSnap($s);
                if ($r['closed']) recompute_game($g['id']); break;
            default: fail('Nežinomas veiksmas.');
        }
    });
    return ['ok' => true];
}
/** Prieš šokant į kitą klausimą nebaigtas klausimas anuliuojamas. */
function goto_question_safe(array &$g, ?array $r): void {
    if ($r && !$r['closed']) {
        q('UPDATE kal_rounds SET closed=1, voided=1 WHERE id=?', [$r['id']]);
        q('DELETE FROM kal_jokers WHERE round_id=?', [$r['id']]);
        recompute_game($g['id']);
    }
}

/* ================= Istorija ================= */
function api_a_history(array $in): array {
    $gs = array_map(fn($g) => ['id' => $g['id'], 'title' => $g['title'], 'code' => $g['code'], 'date' => $g['created_at'], 'phase' => $g['phase'], 'test' => (bool)$g['is_test'], 'n' => (int)val('SELECT COUNT(*) FROM kal_participants WHERE game_id=? AND kicked=0', [$g['id']]), 'top' => board($g, 3)], array_map('game_hydrate', rows('SELECT * FROM kal_games ORDER BY id DESC LIMIT 60')));
    $hard = [];
    foreach (rows('SELECT r.question_id, r.snapshot, COUNT(a.id) n, SUM(a.is_correct) ok, AVG(a.elapsed_ms) ms FROM kal_rounds r JOIN kal_games g ON g.id=r.game_id JOIN kal_answers a ON a.round_id=r.id WHERE r.closed=1 AND r.voided=0 AND g.is_test=0 GROUP BY r.id ORDER BY r.id DESC LIMIT 300') as $x) {
        $s = unjs($x['snapshot']); if (!$s['scored']) continue;
        $h = &$hard[$x['question_id']]; $h ??= ['text' => $s['text'], 'n' => 0, 'ok' => 0, 'ms' => 0.0];
        $h['ms'] = ($h['ms'] * $h['n'] + $x['ms'] * $x['n']) / ($h['n'] + $x['n']); $h['n'] += $x['n']; $h['ok'] += (int)$x['ok'];
        unset($h);
    }
    usort($hard, fn($a, $b) => $a['ok'] / $a['n'] <=> $b['ok'] / $b['n']);
    return ['games' => $gs, 'hard' => array_slice($hard, 0, 15)];
}
function api_a_history_game(array $in): array {
    $g = game_by_id(int_in($in, 'id'));
    return ['title' => $g['title'], 'board' => board($g), 'awards' => awards($g), 'rounds' => array_map(fn($r) => ['id' => $r['id'], 'text' => $r['snap']['text'], 'type' => $r['snap']['type'], 'res' => round_result($r, $g['settings']['anonymous'])], game_rounds($g['id']))];
}
