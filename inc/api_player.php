<?php
if (!defined('KAL')) { http_response_code(404); exit; }

const AVATARS = ['🎅', '🤶', '🧝', '🦌', '⛄', '🎄', '⭐', '🔔', '🎁', '🍪', '🦊', '🐧', '🐻', '🐰', '🦉', '🐿️', '🕯️', '❄️', '🧦', '🧣', '🍊', '🍫', '🦆', '🐺'];
const REACTIONS = ['😂', '❤️', '🎉', '😱', '👏', '🎅', '🔥', '😭'];

function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }
function attempt_add(string $kind, string $key): void { insert('kal_attempts', ['kind' => $kind, 'name_key' => $key, 'ip' => client_ip(), 'at_ts' => time()]); }

function me_data(?array $p): array {
    $out = ['title' => site_title(), 'avatars' => AVATARS, 'reactions' => REACTIONS, 'me' => null, 'register' => setting_raw('allow_register', '1') === '1'];
    if (!$p) return $out;
    $out['me'] = ['id' => $p['id'], 'name' => $p['name'], 'avatar' => $p['avatar'], 'wish' => $p['wish'], 'admin' => (bool)$p['is_admin'],
        'weak_pin' => $p['is_admin'] && pin_decrypt($p['pin_enc']) === '1111'];
    $out['suggest'] = setting_raw('allow_suggest', '1') === '1';
    $out['game'] = val("SELECT g.code FROM kal_participants p JOIN kal_games g ON g.id=p.game_id WHERE p.player_id=? AND p.kicked=0 AND g.phase<>'finished' AND g.created_at>? ORDER BY g.id DESC LIMIT 1", [$p['id'], date('Y-m-d H:i:s', time() - 86400)]);
    $s = row('SELECT p.name, p.avatar, p.wish FROM kal_santa s JOIN kal_players p ON p.id=s.receiver_id WHERE s.giver_id=?', [$p['id']]);
    $out['santa'] = $s;
    return $out;
}
function api_me(array $in): array { return me_data(current_player()); }

function api_register(array $in): array {
    if (setting_raw('allow_register', '1') !== '1') fail('Registracija šiuo metu išjungta. Kreipkis į vedėją.', 403);
    $name = preg_replace('/\s+/u', ' ', clean($in['name'] ?? '', 20));
    if (mb_strlen($name) < 2) fail('Vardas turi būti bent 2 simbolių.');
    if (!preg_match('/[\p{L}\p{N}]/u', $name)) fail('Varde turi būti bent viena raidė.');
    $pin = check_pin_format($in['pin'] ?? '');
    if ((int)val("SELECT COUNT(*) FROM kal_attempts WHERE kind='register' AND ip=? AND at_ts>?", [client_ip(), time() - 3600]) >= 150) fail('Per daug registracijų. Bandyk vėliau.', 429);
    $av = in_array($in['avatar'] ?? '', AVATARS, true) ? $in['avatar'] : AVATARS[array_rand(AVATARS)];
    try {
        $id = insert('kal_players', ['name' => $name, 'name_key' => name_key($name), 'pin_enc' => pin_encrypt($pin), 'avatar' => $av, 'created_at' => now_dt()]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) === 1062) fail('Toks vardas jau užimtas. Jei tai tu – prisijunk, jei ne – pridėk pavardės raidę.', 409);
        throw $e;
    }
    attempt_add('register', '');
    login_player($id);
    return me_data(row('SELECT * FROM kal_players WHERE id=?', [$id]));
}
function api_login(array $in): array {
    $key = name_key(clean($in['name'] ?? '', 40));
    $pin = check_pin_format($in['pin'] ?? '');
    $t = time();
    // Per vakarėlį visi turi tą patį IP, todėl ribojama vardui, o ne visam tinklui.
    $here = (int)val("SELECT COUNT(*) FROM kal_attempts WHERE kind='login' AND name_key=? AND ip=? AND at_ts>?", [$key, client_ip(), $t - 300]);
    $all = (int)val("SELECT COUNT(*) FROM kal_attempts WHERE kind='login' AND name_key=? AND at_ts>?", [$key, $t - 3600]);
    if ($here >= 5 || $all >= 30) fail('Per daug klaidingų bandymų. Palauk 5 minutes arba paprašyk vedėjo pagalbos.', 429);
    $p = row('SELECT * FROM kal_players WHERE name_key=?', [$key]);
    if (!$p || !hash_equals((string)pin_decrypt($p['pin_enc']), $pin)) {
        attempt_add('login', $key);
        fail('Neteisingas vardas arba PIN.', 401);
    }
    if ($p['is_blocked']) fail('Ši paskyra užblokuota.', 403);
    q("DELETE FROM kal_attempts WHERE (kind='login' AND name_key=?) OR at_ts<?", [$key, $t - 86400]);
    login_player($p['id']);
    return me_data($p);
}
function api_logout(array $in): array {
    q('DELETE FROM kal_sessions WHERE token_hash=?', [hash('sha256', (string)($_COOKIE['kal_s'] ?? ''))]);
    set_auth_cookie('', 1);
    return ['ok' => true];
}
function api_profile(array $in): array {
    $p = need_player();
    $d = [];
    if (in_array($in['avatar'] ?? '', AVATARS, true)) $d['avatar'] = $in['avatar'];
    if (isset($in['wish'])) $d['wish'] = clean($in['wish'], 300);
    if (($in['pin'] ?? '') !== '') $d['pin_enc'] = pin_encrypt(check_pin_format($in['pin']));
    update('kal_players', $d, $p['id']);
    if (isset($d['avatar'])) q("UPDATE kal_participants pa JOIN kal_games g ON g.id=pa.game_id SET pa.avatar=? WHERE pa.player_id=? AND g.phase<>'finished'", [$d['avatar'], $p['id']]);
    return me_data(row('SELECT * FROM kal_players WHERE id=?', [$p['id']]));
}

/* ---------- Žaidimas ---------- */
function my_part(array $g): array {
    $p = need_player();
    $x = row('SELECT * FROM kal_participants WHERE game_id=? AND player_id=?', [$g['id'], $p['id']]) ?? fail('Pirma prisijunk prie žaidimo.', 404);
    if ($x['kicked']) fail('Vedėjas pašalino tave iš šio žaidimo.', 403);
    return $x;
}
function api_join(array $in): array {
    $p = need_player();
    $g = game_by_code($in['code'] ?? '');
    $x = row('SELECT * FROM kal_participants WHERE game_id=? AND player_id=?', [$g['id'], $p['id']]);
    if ($x && $x['kicked']) fail('Vedėjas pašalino tave iš šio žaidimo.', 403);
    if (!$x) {
        if ($g['phase'] === 'finished') fail('Šis žaidimas jau baigėsi.');
        if (!$g['settings']['allow_join']) fail('Prisijungimas prie žaidimo išjungtas.');
        game_tx($g['id'], function (array &$g) use ($p) {
            if (row('SELECT id FROM kal_participants WHERE game_id=? AND player_id=?', [$g['id'], $p['id']])) return false;
            insert('kal_participants', ['game_id' => $g['id'], 'player_id' => $p['id'], 'name' => $p['name'], 'avatar' => $p['avatar'], 'team' => smallest_team($g), 'last_seen' => now_ms()]);
        });
    }
    return ['code' => $g['code']];
}
function smallest_team(array $g): int {
    $n = array_fill(0, count(team_list($g['settings'])), 0);
    foreach (participants($g['id']) as $x) if ($x['team'] !== null && isset($n[$x['team']])) $n[$x['team']]++;
    return (int)array_search(min($n), $n, true);
}
function api_state(array $in): array {
    $g = game_by_code($in['code'] ?? '');
    $p = my_part($g);
    q('UPDATE kal_participants SET last_seen=? WHERE id=?', [now_ms(), $p['id']]);
    return player_state($g, $p);
}
function api_beat(array $in): array {
    $g = game_by_code($in['code'] ?? '');
    $id = my_part($g)['id'];
    q('UPDATE kal_participants SET last_seen=? WHERE id=?', [now_ms(), $id]);
    if (is_numeric($in['ms'] ?? null)) net_update($g['code'], function (array &$d) use ($id, $in) { $d['p'][$id] = max(0, min(9999, (int)$in['ms'])); });
    return ['v' => $g['version']];
}
function api_team(array $in): array {
    $g = game_by_code($in['code'] ?? '');
    $p = my_part($g);
    $t = (int)($in['team'] ?? -1);
    if (!$g['settings']['teams'] || !$g['settings']['team_pick'] || $g['phase'] !== 'lobby') fail('Komandos keisti dabar negalima.');
    if (!isset(team_list($g['settings'])[$t])) fail('Tokios komandos nėra.');
    game_tx($g['id'], function (array &$g) use ($p, $t) { update('kal_participants', ['team' => $t], $p['id']); });
    return ['ok' => true];
}
function api_answer(array $in): array {
    $g = game_by_code($in['code'] ?? '');
    return submit_answer($g, my_part($g), (int)($in['round'] ?? 0), $in['value'] ?? null, (int)($in['at'] ?? 0));
}
function api_wager(array $in): array {
    $g = game_by_code($in['code'] ?? '');
    $p = my_part($g);
    $w = (int)($in['pct'] ?? 0);
    if (!in_array($w, [0, 25, 50, 100], true)) fail('Netinkamas statymas.');
    if ($g['phase'] !== 'wager') fail('Statymų laikas baigėsi.', 409);
    update('kal_participants', ['wager' => $w], $p['id']);
    return ['ok' => true];
}
function api_joker(array $in): array {
    $g = game_by_code($in['code'] ?? '');
    $p = my_part($g);
    $kind = $in['kind'] ?? '';
    if (!$g['settings']['jokers']) fail('Dovanos išjungtos.');
    if ($g['phase'] !== 'question' || $g['paused_at']) fail('Dabar dovanos naudoti negalima.', 409);
    $r = load_round($g['round_id']);
    $now = now_ms(); $s = $r['snap'];
    if ($now < $r['starts_at'] || $now > $r['ends_at']) fail('Dabar dovanos naudoti negalima.', 409);
    if (!$s['scored']) fail('Šis klausimas be taškų – pasilik dovaną kitam.');
    if (row('SELECT id FROM kal_answers WHERE round_id=? AND participant_id=?', [$r['id'], $p['id']])) fail('Jau atsakei.');
    $data = [];
    if ($kind === 'fifty') {
        if (!in_array($s['type'], ['single', 'whowrote'], true) || count($s['options']) < 3) fail('50/50 šiam klausimui netinka.');
        $wrong = array_values(array_diff(array_column($s['options'], 'id'), $s['correct']));
        shuffle($wrong);
        $data = array_slice($wrong, 0, (int)floor(count($s['options']) / 2));
    } elseif ($kind !== 'x2') fail('Nežinoma dovana.');
    try { insert('kal_jokers', ['participant_id' => $p['id'], 'kind' => $kind, 'round_id' => $r['id'], 'data' => js($data)]); }
    catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) === 1062) fail('Šią dovaną jau panaudojai.'); throw $e; }
    return ['ok' => true, 'removed' => $data];
}
function api_react(array $in): array {
    $g = game_by_code($in['code'] ?? '');
    $p = my_part($g);
    if (!$g['settings']['reactions'] || !in_array($in['emoji'] ?? '', REACTIONS, true)) fail('Reakcijos išjungtos.');
    $now = now_ms();
    if ((int)val('SELECT COUNT(*) FROM kal_reactions WHERE participant_id=? AND at_ms>?', [$p['id'], $now - 3000]) >= 6) return ['ok' => false];
    insert('kal_reactions', ['game_id' => $g['id'], 'participant_id' => $p['id'], 'emoji' => $in['emoji'], 'at_ms' => $now]);
    q('UPDATE kal_participants SET reactions=reactions+1 WHERE id=?', [$p['id']]);
    return ['ok' => true];
}
/** „Padariau!“ – kas pirmas įvykdė užduotį. */
function api_done(array $in): array {
    $g = game_by_code($in['code'] ?? '');
    $p = my_part($g);
    if (!is_race($g)) fail('Užduotis jau baigta.', 409);
    if (!in_array($p['id'], array_column(race_done($g), 'id'), true)) insert('kal_reactions', ['game_id' => $g['id'], 'participant_id' => $p['id'], 'emoji' => 'done', 'at_ms' => now_ms()]);
    return ['place' => (int)array_search($p['id'], array_column(race_done($g), 'id'), true) + 1];
}
/** Atsarginis kelias failams, kurių serveris neatiduoda tiesiogiai (pvz., dėl teisių). */
function api_media(array $in): never {
    $f = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'wav' => 'audio/wav'];
    $path = ROOT . "/uploads/$f";
    if (!preg_match('/^[\w-]{1,90}\.([a-z0-9]{3})$/D', $f, $m) || !isset($types[$m[1]]) || !is_file($path) || !is_readable($path)) fail('Failo nėra.', 404);
    header('Content-Type: ' . $types[$m[1]]);
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=86400');
    while (ob_get_level()) ob_end_clean();
    readfile($path);
    exit;
}
/** Atsarginis kelias, jei hostingas neleidžia skaityti runtime/*.json. */
function api_pulse(array $in): array { return pulse_data(game_by_code($_GET['c'] ?? '')); }
function api_tick(array $in): array { tick(game_by_code($in['code'] ?? '')['id']); return ['ok' => true]; }

/* ---------- Didysis ekranas ---------- */
function screen_game(array $in): array {
    $p = current_player();
    $code = $in['code'] ?? '';
    if ($code === '' && $p && $p['is_admin']) {
        $code = val("SELECT code FROM kal_games WHERE phase<>'finished' ORDER BY id DESC LIMIT 1") ?? fail('Nėra vykstančio žaidimo. Sukurk jį admin pulte.', 404);
    }
    $g = game_by_code($code);
    $key = is_string($in['key'] ?? null) ? $in['key'] : '';
    if (!($p && $p['is_admin']) && !hash_equals($g['screen_key'], $key)) fail('Prisijunk kaip administratorius.', 401);
    return $g;
}
function api_screen_state(array $in): array { return screen_state(screen_game($in)); }
function api_screen_live(array $in): array {
    $g = screen_game($in);
    if ($g['phase'] === 'question') { tick($g['id']); $g = game_by_id($g['id']); }
    if (is_array($x = $in['ready'] ?? null)) net_update($g['code'], function (array &$d) use ($x) {
        $int = fn($k) => max(0, min(9999, is_numeric($x[$k] ?? null) ? (int)$x[$k] : 0));
        $d['screen'] = ['at' => now_ms(), 'n' => $int('n'), 'total' => $int('total'), 'bad' => array_map('intval', array_slice(array_filter((array)($x['bad'] ?? []), 'is_numeric'), 0, 50)), 'song' => in_array($x['song'] ?? '', ['playing', 'error', 'blocked'], true) ? $x['song'] : ''];
    });
    return live_bits($g, (int)($in['after'] ?? -1));
}

/** Dar neparodytų klausimų failai – ekranas juos parsisiunčia iš anksto. */
function api_screen_media(array $in): array {
    $g = screen_game($in);
    $ids = array_slice($g['queue'], max(0, $g['pos']));
    $qs = $ids ? array_column(rows('SELECT id, image, audio FROM kal_questions WHERE id IN (' . implode(',', $ids) . ')'), null, 'id') : [];
    $out = [];
    foreach ($ids as $i) foreach (['image', 'audio'] as $k) if (($qs[$i][$k] ?? '') !== '') $out[] = ['q' => $i, 'kind' => $k, 'file' => $qs[$i][$k]];
    return ['files' => $out];
}

/* ---------- Už žaidimo ribų ---------- */
function api_suggest(array $in): array {
    $p = need_player();
    if (setting_raw('allow_suggest', '1') !== '1') fail('Klausimų siūlymas išjungtas.');
    if ((int)val("SELECT COUNT(*) FROM kal_suggestions WHERE player_id=? AND status='new'", [$p['id']]) >= 20) fail('Jau pasiūlei daug klausimų. Palauk, kol vedėjas juos peržiūrės.');
    $text = clean($in['text'] ?? '', 500);
    if (mb_strlen($text) < 5) fail('Įrašyk klausimą.');
    if (($in['type'] ?? '') === 'tf') $d = ['options' => ['Tiesa', 'Melas'], 'correct' => [empty($in['truth']) ? 1 : 0]];
    else {
        $o = array_values(array_filter(array_map(fn($x) => clean($x, 120), array_slice((array)($in['options'] ?? []), 0, 4)), fn($x) => $x !== ''));
        if (count($o) < 2) fail('Įrašyk teisingą ir bent vieną neteisingą atsakymą.');
        $d = ['options' => $o, 'correct' => [0]];
    }
    insert('kal_suggestions', ['player_id' => $p['id'], 'type' => ($in['type'] ?? '') === 'tf' ? 'tf' : 'single', 'text' => $text, 'data' => js($d), 'created_at' => now_dt()]);
    return ['ok' => true];
}
function api_archive(array $in): array {
    $p = need_player();
    $out = [];
    foreach (rows("SELECT * FROM kal_games WHERE phase='finished' AND is_test=0 ORDER BY id DESC LIMIT 30") as $g) {
        $g = game_hydrate($g);
        $mine = row('SELECT * FROM kal_participants WHERE game_id=? AND player_id=? AND kicked=0', [$g['id'], $p['id']]);
        $out[] = ['title' => $g['title'], 'date' => substr($g['finished_at'], 0, 10), 'top' => board($g, 3), 'card' => $mine ? player_card($g, $mine) : null];
    }
    return ['games' => $out];
}
