<?php
if (!defined('KAL')) { http_response_code(404); exit; }

const QTYPES = ['single', 'multi', 'tf', 'number', 'order', 'pairs', 'text', 'majority', 'whowrote', 'poll', 'scale', 'mostlikely', 'cloud', 'open'];

/** Patikrina klausimą ir paverčia bazės eilute. */
function question_clean(array $in): array {
    $type = $in['type'] ?? '';
    if (!in_array($type, QTYPES, true)) fail('Nežinomas klausimo tipas.');
    $text = clean($in['text'] ?? '', 500);
    if ($text === '') fail('Įrašyk klausimą.');
    $d = is_array($in['data'] ?? null) ? $in['data'] : [];
    $num = function ($v): ?float {
        if (is_string($v)) $v = str_replace([' ', ','], ['', '.'], $v);
        return is_numeric($v) && is_finite((float)$v) ? (float)$v : null;
    };
    $list = fn($a, $len = 120, $max = 8) => array_slice(array_values(array_filter(array_map(fn($x) => clean($x, $len), (array)$a), fn($x) => $x !== '')), 0, $max);
    $o = [];
    switch ($type) {
        case 'tf':
            $c = (int)(((array)($d['correct'] ?? [0]))[0] ?? 0);
            $o = ['options' => ['Tiesa', 'Melas'], 'correct' => [$c === 1 ? 1 : 0]]; break;
        case 'single': case 'multi': case 'poll': case 'majority':
            $o = ['options' => [], 'correct' => []];
            foreach (array_values((array)($d['options'] ?? [])) as $i => $t) {
                $t = clean($t, 120);
                if ($t === '' || count($o['options']) >= 8) continue;
                if (in_array($i, array_map('intval', (array)($d['correct'] ?? [])), true)) $o['correct'][] = count($o['options']);
                $o['options'][] = $t;
            }
            if (count($o['options']) < 2) fail('Reikia bent 2 atsakymų variantų.');
            if (in_array($type, ['poll', 'majority'], true)) $o['correct'] = [];
            elseif (!$o['correct']) fail('Pažymėk teisingą atsakymą.');
            elseif ($type === 'single' && count($o['correct']) > 1) $type = 'multi';
            if (!empty($d['keep_order'])) $o['keep_order'] = true;
            break;
        case 'number':
            $o['answer'] = $num($d['answer'] ?? null) ?? fail('Įrašyk teisingą skaičių.');
            $o['min'] = $num($d['min'] ?? null); $o['max'] = $num($d['max'] ?? null);
            if ($o['min'] !== null && $o['max'] !== null && ($o['min'] >= $o['max'] || $o['answer'] < $o['min'] || $o['answer'] > $o['max'])) fail('Teisingas skaičius turi būti tarp mažiausio ir didžiausio.');
            $o['step'] = max(0.01, $num($d['step'] ?? null) ?? 1); $o['tolerance'] = max(0, $num($d['tolerance'] ?? null) ?? 0);
            $o['unit'] = clean($d['unit'] ?? '', 20); break;
        case 'order':
            $o['items'] = $list($d['items'] ?? []); if (count($o['items']) < 3) fail('Reikia bent 3 elementų.'); break;
        case 'pairs':
            $o['pairs'] = [];
            foreach ((array)($d['pairs'] ?? []) as $p) { $l = clean($p[0] ?? '', 80); $r = clean($p[1] ?? '', 80); if ($l !== '' && $r !== '' && count($o['pairs']) < 6) $o['pairs'][] = [$l, $r]; }
            if (count($o['pairs']) < 2) fail('Reikia bent 2 porų.'); break;
        case 'text':
            $o['accept'] = $list($d['accept'] ?? [], 80, 20); if (!$o['accept']) fail('Įrašyk bent vieną teisingą atsakymą.'); break;
        case 'scale': $o = ['min_label' => clean($d['min_label'] ?? '', 40), 'max_label' => clean($d['max_label'] ?? '', 40)]; break;
        case 'whowrote': $o['source_id'] = (int)($d['source_id'] ?? 0); break;
    }
    $file = fn($v) => is_string($v) && preg_match('/^[\w.-]{1,100}$/D', $v) && !str_contains($v, '..') ? $v : '';
    $sec = (int)($in['time_sec'] ?? 0);
    return [
        'type' => $type, 'kind' => clean($in['kind'] ?? '', 16), 'text' => $text, 'emoji' => clean($in['emoji'] ?? '', 60),
        'image' => $file($in['image'] ?? ''), 'image_blur' => empty($in['image_blur']) ? 0 : 1, 'audio' => $file($in['audio'] ?? ''),
        'time_sec' => $sec > 0 ? max(5, min(300, $sec)) : null, 'mult' => max(0, min(3, (int)($in['mult'] ?? 1))), 'wager' => empty($in['wager']) ? 0 : 1,
        'category' => clean($in['category'] ?? '', 60), 'hint' => clean($in['hint'] ?? '', 300), 'fact' => clean($in['fact'] ?? '', 600), 'data' => js($o ?: new stdClass()),
    ];
}
function question_insert(int $quiz, array $d): int {
    return insert('kal_questions', $d + ['quiz_id' => $quiz, 'sort' => (int)val('SELECT COALESCE(MAX(sort),-1)+1 FROM kal_questions WHERE quiz_id=?', [$quiz])]);
}

/* CSV: tipas;klausimas;teisingi;neteisingi;laikas;faktas;užuomina;kategorija;emoji – sąrašai skiriami | */
const CSV_HEAD = ['tipas', 'klausimas', 'teisingi', 'neteisingi', 'laikas', 'faktas', 'uzuomina', 'kategorija', 'emoji'];

function import_csv(int $quiz, string $csv): array {
    row('SELECT id FROM kal_quizzes WHERE id=?', [$quiz]) ?? fail('Pasirink kvizą.');
    if (strlen($csv) > 1048576) fail('Failas per didelis.');
    if (!mb_check_encoding($csv, 'UTF-8')) $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1257');
    $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
    $first = strtok($csv, "\n") ?: '';
    $sep = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
    $f = fopen('php://temp', 'r+'); fwrite($f, $csv); rewind($f);
    $ok = 0; $errors = []; $n = 0;
    while (($l = fgetcsv($f, null, $sep, '"', '')) !== false) {
        $n++;
        if ($l === [null] || ($n === 1 && norm_text((string)$l[0]) === 'tipas')) continue;
        $l = array_map(fn($x) => preg_replace("/^'(?=[=+\-@])/", '', (string)$x), array_pad($l, 9, ''));
        $a = fn($s) => array_values(array_filter(array_map('trim', explode('|', $s)), fn($x) => $x !== ''));
        $type = strtolower(trim($l[0])); $good = $a($l[2]); $bad = $a($l[3]);
        $data = match ($type) {
            'tf' => ['correct' => [in_array(norm_text($l[2]), ['tiesa', 'taip', '1', 'true'], true) ? 0 : 1]],
            'number' => ['answer' => $l[2]] + (count($bad) >= 2 ? ['min' => $bad[0], 'max' => $bad[1], 'unit' => $bad[2] ?? ''] : []),
            'order' => ['items' => $good],
            'pairs' => ['pairs' => array_map(fn($p) => array_map('trim', array_pad(explode('=', $p, 2), 2, '')), $good)],
            'text' => ['accept' => $good],
            'scale' => ['min_label' => $good[0] ?? '', 'max_label' => $good[1] ?? ''],
            default => ['options' => [...$good, ...$bad], 'correct' => array_keys($good)],
        };
        try {
            question_insert($quiz, question_clean(['type' => $type, 'text' => $l[1], 'data' => $data, 'time_sec' => (int)$l[4], 'fact' => $l[5], 'hint' => $l[6], 'category' => $l[7], 'emoji' => $l[8]]));
            $ok++;
        } catch (UserError $e) { $errors[] = "$n eilutė: " . $e->getMessage(); }
    }
    return ['added' => $ok, 'errors' => array_slice($errors, 0, 20)];
}
function export_lines(int $quiz): array {
    $out = [CSV_HEAD];
    foreach (rows('SELECT * FROM kal_questions WHERE quiz_id=? ORDER BY sort, id', [$quiz]) as $q) {
        $d = unjs($q['data']); $good = $bad = [];
        switch ($q['type']) {
            case 'tf': $good = [$d['correct'][0] === 0 ? 'Tiesa' : 'Melas']; break;
            case 'number': $good = [(string)$d['answer']]; if ($d['min'] !== null && $d['max'] !== null) $bad = [$d['min'], $d['max'], $d['unit']]; break;
            case 'order': $good = $d['items']; break;
            case 'pairs': $good = array_map(fn($p) => "$p[0]=$p[1]", $d['pairs']); break;
            case 'text': $good = $d['accept']; break;
            case 'scale': $good = [$d['min_label'], $d['max_label']]; break;
            default: foreach ($d['options'] ?? [] as $i => $t) if (in_array($i, $d['correct'] ?? [], true)) $good[] = $t; else $bad[] = $t;
        }
        $out[] = [$q['type'], $q['text'], implode('|', $good), implode('|', $bad), $q['time_sec'] ?? '', $q['fact'], $q['hint'], $q['category'], $q['emoji']];
    }
    return $out;
}
