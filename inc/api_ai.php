<?php
if (!defined('KAL')) { http_response_code(404); exit; }
require_once __DIR__ . '/ai.php';

/* DI pokalbiai. Viena naršyklės užklausa = viena Claude užklausa, todėl ilgi darbai
   netelpa į hostingo laiko ribas tik po dalį, o nutrūkus ryšiui tęsiama nuo tos pačios vietos. */

function ai_chat(array $in): array {
    ai_schema();
    return row('SELECT * FROM kal_ai WHERE id=? AND player_id=?', [int_in($in, 'id'), need_admin()['id']]) ?? fail('Pokalbis nerastas.', 404);
}
function ai_lock(int $id) {
    $f = @fopen(ROOT . "/runtime/ai-$id.lock", 'c') ?: fail('Aplankas „runtime“ neleidžia rašyti.', 500);
    return flock($f, LOCK_EX | LOCK_NB) ? $f : null;
}
/** Pakeičia pokalbį užrakinus eilutę, kad kortelės patvirtinimas ir nauja žinutė vienas kito neperrašytų. */
function ai_change(int $id, callable $fn): array {
    db()->beginTransaction();
    try {
        $c = row('SELECT * FROM kal_ai WHERE id=? FOR UPDATE', [$id]) ?? fail('Pokalbis ištrintas.', 404);
        $c['messages'] = json_decode($c['messages']); $c['items'] = unjs($c['items']);
        $r = $fn($c);
        update('kal_ai', ['title' => $c['title'], 'status' => $c['status'], 'steps' => $c['steps'], 'base' => $c['base'], 'cost' => $c['cost'], 'messages' => js($c['messages']), 'items' => js($c['items']), 'updated_at' => now_dt()], $id);
        db()->commit();
        return is_array($r) ? $r : ['ok' => true];
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
}

function api_a_ai_init(array $in): array {
    ai_schema();
    $k = ai_key();
    return [
        'key' => $k === '' ? '' : '…' . substr($k, -4), 'model' => ai_model(),
        'models' => array_map(fn($id, $m) => ['id' => $id, 'name' => $m[0], 'price' => "$$m[1] / $$m[2]"], array_keys(AI_MODELS), AI_MODELS),
        'chats' => rows('SELECT id, title, updated_at FROM kal_ai WHERE player_id=? ORDER BY updated_at DESC, id DESC LIMIT 40', [need_admin()['id']]),
    ];
}
/** Raktas prieš išsaugant patikrinamas (modelio aprašo užklausa nieko nekainuoja) ir užšifruojamas. */
function api_a_ai_key(array $in): array {
    $k = preg_replace('/\s+/', '', is_string($in['key'] ?? null) ? $in['key'] : '');
    if ($k !== '') {
        if (!str_starts_with($k, 'sk-ant-') || strlen($k) > 300) fail('Raktas turi prasidėti „sk-ant-“.');
        try { ai_client($k)->models->retrieve(ai_model()); } catch (Throwable $e) { fail(ai_error($e)); }
    }
    setting_save('ai_key', $k === '' ? '' : pin_encrypt($k));
    return api_a_ai_init([]);
}
function api_a_ai_model(array $in): array {
    if (!is_string($in['model'] ?? null) || !isset(AI_MODELS[$in['model']])) fail('Nežinomas modelis.');
    setting_save('ai_model', $in['model']);
    return ['ok' => true];
}
function api_a_ai_chat(array $in): array {
    $c = ai_chat($in); $l = ai_lock($c['id']);
    return ['id' => $c['id'], 'title' => $c['title'], 'model' => AI_MODELS[$c['model']][0] ?? $c['model'], 'status' => $c['status'], 'busy' => !$l, 'cost' => $c['cost'], 'items' => unjs($c['items'])];
}
function api_a_ai_delete(array $in): array {
    $id = ai_chat($in)['id'];
    q('DELETE FROM kal_ai WHERE id=?', [$id]); @unlink(ROOT . "/runtime/ai-$id.lock"); @unlink(ROOT . "/runtime/ai-$id.stop");
    return ['ok' => true];
}
function api_a_ai_stop(array $in): array { @touch(ROOT . '/runtime/ai-' . ai_chat($in)['id'] . '.stop'); return ['ok' => true]; }

/** Priima admino žinutę. Atsakymą kuria a_ai_step. */
function api_a_ai_send(array $in): array {
    ai_schema();
    if (ai_key() === '') fail('Pirma įrašyk Claude API raktą.');
    $text = clean($in['text'] ?? '', 100000);
    $files = []; $blocks = [];
    if (count((array)($in['files'] ?? [])) > 8) fail('Vienoje žinutėje – iki 8 priedų.');
    foreach ((array)($in['files'] ?? []) as $f) {
        if (!is_string($f) || !preg_match('/^[\w-]+\.(jpg|png|webp|gif)$/D', $f, $m) || !is_file(ROOT . "/uploads/$f")) fail('Netinkamas priedas.');
        if (filesize(ROOT . "/uploads/$f") > 3.5 * 1048576) fail('Nuotrauka per didelė (iki 3,5 MB).');
        $files[] = $f;
        $blocks[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/' . ($m[1] === 'jpg' ? 'jpeg' : $m[1]), 'data' => base64_encode(file_get_contents(ROOT . "/uploads/$f"))]];
    }
    if ($text === '' && !$files) fail('Įrašyk žinutę.');
    $id = int_in($in, 'id');
    if ($id) ai_chat($in);
    else {
        // Seni pokalbiai su nuotraukomis užima vietos, todėl laikoma 40 naujausių.
        $id = insert('kal_ai', ['player_id' => need_admin()['id'], 'title' => mb_substr(strtok($text, "\n") ?: 'Nuotraukos', 0, 60), 'model' => ai_model(), 'messages' => '[]', 'items' => '[]', 'updated_at' => now_dt()]);
        foreach (array_slice(array_column(rows('SELECT id FROM kal_ai WHERE player_id=? ORDER BY updated_at DESC, id DESC', [need_admin()['id']]), 'id'), 40) as $old) q('DELETE FROM kal_ai WHERE id=?', [$old]);
    }
    $lock = ai_lock($id) ?? fail('Claude dar rašo atsakymą. Palauk arba sustabdyk.');
    ai_change($id, function (array &$c) use ($text, $files, $blocks, $in) {
        $z = row('SELECT id, title FROM kal_quizzes WHERE id=?', [int_in($in, 'quiz_id')]);
        $info = ['Šiandien ' . date('Y-m-d') . '.', $z ? "Pasirinktas kvizas: id $z[id], „{$z['title']}“, klausimų: " . val('SELECT COUNT(*) FROM kal_questions WHERE quiz_id=?', [$z['id']]) . '.' : 'Kvizų dar nėra: siūlydamas klausimus nurodyk new_quiz_title.'];
        if ($files) $info[] = 'Priedai (failų vardai iš eilės): ' . implode(', ', $files) . '.';
        foreach ($c['items'] as &$it) {
            if ($it['r'] !== 'props') continue;
            foreach ($it['list'] as &$p) {
                if ($p['status'] === ($p['told'] ?? 'new')) continue;
                $p['told'] = $p['status'];
                $info[] = 'Pasiūlymas „' . mb_substr($p['q']['text'] ?? $p['old']['text'] ?? ($it['kind'] === 'order' ? 'klausimų eilė' : 'nustatymai'), 0, 70) . '“: ' . ['done' => 'patvirtintas' . (isset($p['saved']) && $it['kind'] === 'add' ? " (klausimo id $p[saved])" : ''), 'no' => 'atmestas', 'new' => 'grąžintas laukti'][$p['status']] . '.';
            }
            unset($p);
        }
        unset($it);
        $c['base'] = count($c['messages']); $c['steps'] = 0; $c['status'] = 'step';
        $c['messages'][] = ['role' => 'user', 'content' => [...$blocks, ['type' => 'text', 'text' => '[' . implode(' ', $info) . "]\n\n" . $text]]];
        if (strlen(js($c['messages'])) > AI_MAX_BYTES) fail('Pokalbis per ilgas. Pradėk naują.');
        $c['items'][] = ['r' => 'user', 'text' => $text, 'files' => $files];
    });
    flock($lock, LOCK_UN);
    return ['id' => $id];
}

/** Atidaro srautą: kiekviena eilutė – atskiras JSON, kad tarpiniai serveriai nelaikytų ryšio tuščiu. */
function ai_stream_open(): callable {
    @set_time_limit(900); ignore_user_abort(true); @ini_set('zlib.output_compression', '0');
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/x-ndjson; charset=utf-8'); header('Cache-Control: no-store, no-transform'); header('X-Accel-Buffering: no'); header('X-Content-Type-Options: nosniff');
    $out = function (array $x) { echo js($x), "\n"; flush(); };
    echo str_repeat(' ', 4096), "\n"; flush();
    return $out;
}
function api_a_ai_step(array $in): never {
    $c = ai_chat($in); $id = $c['id']; $flag = ROOT . "/runtime/ai-$id.stop";
    $lock = ai_lock($id) ?? fail('Claude dar rašo atsakymą.', 409);
    if ($c['status'] !== 'step') fail('Nėra ko tęsti.', 409);
    @unlink($flag);
    $out = ai_stream_open(); $next = false;
    try {
        $stop = function () use ($flag) { clearstatcache(true, $flag); return is_file($flag); };
        $r = ai_request($c['model'], ai_system(), ai_tools(), json_decode($c['messages']), $out, $stop);
        db(true);
        $info = fn(string $t) => ['r' => 'info', 'text' => $t];
        // Įrankiai vykdomi tik kai Claude baigė rašyti – nutrūkęs kvietimas gali būti nepilnas.
        $results = []; $cards = []; $text = ''; $links = [];
        foreach ($r['content'] ?? [] as $b) {
            if ($b->type === 'text') { $text .= $b->text; foreach ($b->citations ?? [] as $x) if (isset($x->url) && preg_match('~^https?://~', $x->url)) $links[$x->url] = clean($x->title ?? '', 120) ?: $x->url; }
            if ($b->type === 'tool_use' && $r['stop'] === 'tool_use') {
                $out(['t' => 'run', 'name' => $b->name]);
                try { [$say, $card] = ai_tool($b->name, json_decode(js($b->input), true)); if ($card) $cards[] = $card; $results[] = ['type' => 'tool_result', 'tool_use_id' => $b->id, 'content' => $say]; }
                catch (UserError $e) { $results[] = ['type' => 'tool_result', 'tool_use_id' => $b->id, 'content' => $e->getMessage(), 'is_error' => true]; }
            }
        }
        ai_change($id, function (array &$c) use ($r, $results, $cards, $text, $links, $info, &$next) {
            $c['status'] = 'idle';
            if (!$r) { $c['items'][] = $info('Sustabdyta.'); return; }
            $c['cost'] += $r['cost']; $c['steps']++;
            if ($r['stop'] === 'refusal') {
                // Atmestas prašymas pašalinamas, kad netrukdytų tolesniam pokalbiui.
                array_splice($c['messages'], $c['base']);
                $c['items'][] = $info('Claude šio prašymo atsisakė. Pabandyk suformuluoti kitaip.'); return;
            }
            $cut = $r['stop'] === 'max_tokens' || $r['stop'] === 'model_context_window_exceeded';
            if ($cut && array_filter($r['content'], fn($b) => $b->type === 'tool_use') || !$r['content']) { $c['items'][] = $info('Atsakymas netilpo ir nutrūko. Paprašyk mažesnės dalies.'); return; }
            $c['messages'][] = ['role' => 'assistant', 'content' => $r['content']];
            if (trim($text) !== '') $c['items'][] = ['r' => 'ai', 'text' => trim($text), 'links' => array_map(fn($u, $t) => [$u, $t], array_keys($links), $links)];
            foreach ($cards as $x) $c['items'][] = $x;
            if ($results) $c['messages'][] = ['role' => 'user', 'content' => $results];
            if ($results || $r['stop'] === 'pause_turn') {
                if ($c['steps'] >= AI_MAX_STEPS) $c['items'][] = $info('Darbas užtruko per ilgai, todėl sustojau. Parašyk „tęsk“.');
                else { $c['status'] = 'step'; $next = true; }
            }
            if ($cut) $c['items'][] = $info('Atsakymas nutrūko, nes buvo per ilgas. Parašyk „tęsk“.');
        });
        $out(['t' => 'done', 'next' => $next]);
    } catch (Throwable $e) { $out(['t' => 'err', 'm' => ai_error($e)]); }
    @unlink($flag); flock($lock, LOCK_UN);
    exit;
}

/** Patvirtina, atmeta arba pataiso pasiūlymus. */
function api_a_ai_apply(array $in): array {
    $id = ai_chat($in)['id']; $at = int_in($in, 'at'); $do = $in['do'] ?? '';
    return ai_change($id, function (array &$c) use ($in, $at, $do) {
        $it = &$c['items'][$at]; if (($it['r'] ?? '') !== 'props') fail('Pasiūlymas nerastas.');
        $n = 0; $quiz = int_in($in, 'quiz_id'); $err = '';
        foreach (array_unique(array_map('intval', (array)($in['ids'] ?? []))) as $i) {
            if (!isset($it['list'][$i])) continue;
            $p = &$it['list'][$i];
            if ($p['status'] === 'done') { unset($p); continue; }
            if ($do === 'no' || $do === 'new') { $p['status'] = $do; unset($p); continue; }
            if ($do === 'edit') { $d = question_clean((array)($in['question'] ?? [])); $d['data'] = unjs($d['data']) ?: new stdClass(); $p['q'] = $d; $p['status'] = 'new'; unset($p); continue; }
            if ($do !== 'yes') fail('Nežinomas veiksmas.');
            switch ($it['kind']) {
                case 'add':
                    // -1 – pirmą kartą pridedant sukuriamas Claude pasiūlytas kvizas; kitos dalys su tuo pačiu pavadinimu keliauja į jį.
                    if ($quiz === -1) {
                        $quiz = 0;
                        foreach ($c['items'] as $x) if (($x['new_quiz'] ?? '') === $it['new_quiz'] && !empty($x['quiz']) && val('SELECT id FROM kal_quizzes WHERE id=?', [$x['quiz']])) $quiz = $x['quiz'];
                        $quiz = $quiz ?: insert('kal_quizzes', ['title' => $it['new_quiz'] ?: 'Naujas kvizas', 'created_at' => now_dt()]);
                        $it['quiz'] = $quiz;
                    }
                    row('SELECT id FROM kal_quizzes WHERE id=?', [$quiz]) ?? fail('Pasirink kvizą.');
                    $p['saved'] = question_insert($quiz, question_clean($p['q'])); break;
                case 'edit':
                    if (!val('SELECT id FROM kal_questions WHERE id=?', [$p['id']])) { $err = 'Dalis klausimų jau ištrinti.'; $p['status'] = 'no'; unset($p); continue 2; }
                    if ($p['del']) q('DELETE FROM kal_questions WHERE id=?', [$p['id']]); else update('kal_questions', question_clean($p['q']), $p['id']);
                    break;
                case 'order': foreach ($p['ids'] as $k => $x) q('UPDATE kal_questions SET sort=? WHERE id=? AND quiz_id=?', [$k, $x, $p['quiz_id']]); break;
                case 'settings': setting_save('game_defaults', js(array_merge(settings_global(), settings_clean($p['set'])))); break;
            }
            $p['status'] = 'done'; $n++; unset($p);
        }
        return ['n' => $n, 'quiz_id' => $quiz, 'warn' => $err, 'item' => $it];
    });
}

/** Pagalba klausimo lange: vienas klausimas įeina, pataisytas grįžta į formą. Neįrašoma. */
function api_a_ai_fix(array $in): never {
    $ask = clean($in['ask'] ?? '', 1000) ?: fail('Parašyk, ką padaryti.');
    $q = is_array($in['question'] ?? null) ? $in['question'] : [];
    if (ai_key() === '') fail('Pirma skiltyje „DI“ įrašyk Claude API raktą.');
    $q = array_intersect_key($q, array_flip(['type', 'kind', 'text', 'data', 'emoji', 'image', 'image_blur', 'hint', 'fact', 'category', 'time_sec', 'mult', 'wager']));
    if (js($q) === '[]' || strlen(js($q)) > 30000) fail('Netinkamas klausimas.');
    $tools = [['name' => 'return_question', 'description' => 'Grąžina visą sutvarkytą klausimą į redaktorių.', 'inputSchema' => ['type' => 'object', 'properties' => ai_question_schema() + ['note' => ['type' => 'string', 'description' => 'Vienas sakinys administratoriui: kas padaryta, kuo abejoji']], 'required' => ['type', 'text', 'data']], 'eagerInputStreaming' => true]];
    $sys = ai_system() . "\n\nDABAR administratorius redaguoja vieną klausimą. Padaryk tik tai, ko prašoma, kitų laukų nekeisk ir vieną kartą iškviesk return_question su visu klausimu. Kitų įrankių šiame lange nėra. Jei prašymo įvykdyti neįmanoma, paaiškink vienu sakiniu.";
    $out = ai_stream_open();
    try {
        $r = ai_request(ai_model(), $sys, $tools, [['role' => 'user', 'content' => js(['klausimas' => $q, 'prasymas' => $ask])]], $out, fn() => connection_aborted() === 1);
        $text = ''; $done = null;
        foreach ($r['content'] ?? [] as $b) {
            if ($b->type === 'text') $text .= $b->text;
            if ($b->type === 'tool_use' && $r['stop'] === 'tool_use') { $x = json_decode(js($b->input), true); $done = ['t' => 'q', 'q' => ai_question($x, ['data' => []] + $q + ['type' => $x['type'] ?? '']), 'note' => clean($x['note'] ?? '', 400)]; }
        }
        $out($done ?? ['t' => 'err', 'm' => $r && $r['stop'] === 'refusal' ? 'Claude šio prašymo atsisakė.' : (clean($text, 400) ?: 'Atsakymo negauta. Bandyk dar kartą.')]);
    } catch (Throwable $e) { $out(['t' => 'err', 'm' => ai_error($e)]); }
    exit;
}
