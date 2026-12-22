<?php
if (!defined('KAL')) { http_response_code(404); exit; }

/**
 * Visi žaidimo nustatymai vienoje vietoje. Admin pultas formą piešia pagal šį sąrašą.
 * [raktas, grupė, pavadinimas, tipas, numatyta reikšmė, paaiškinimas, papildomai]
 */
function settings_def(): array {
    return [
        ['phone_question', 'Telefonas', 'Rodyti klausimą telefone', 'bool', false, 'Išjungus klausimas matomas tik dideliame ekrane.'],
        ['phone_media', 'Telefonas', 'Rodyti nuotrauką telefone', 'bool', false, ''],
        ['phone_options', 'Telefonas', 'Atsakymai telefone', 'select', 'full', '„Tik simboliai“ – kaip Kahoot: tekstas tik ekrane.', ['full' => 'Su tekstu', 'symbols' => 'Tik simboliai']],
        ['shuffle_options', 'Telefonas', 'Maišyti atsakymus kiekvienam skirtingai', 'bool', true, 'Prieš nusirašinėjimą. Neveikia su „Tik simboliai“.'],
        ['phone_timer', 'Telefonas', 'Rodyti laikmatį telefone', 'bool', true, ''],
        ['phone_correct', 'Telefonas', 'Po klausimo rodyti teisingą atsakymą', 'bool', true, ''],
        ['phone_points', 'Telefonas', 'Po klausimo rodyti taškus', 'bool', true, ''],
        ['phone_rank', 'Telefonas', 'Rodyti užimamą vietą', 'bool', true, ''],
        ['allow_change', 'Telefonas', 'Leisti pakeisti atsakymą', 'bool', false, 'Greitis skaičiuojamas pagal paskutinį pasirinkimą.'],

        ['screen_options', 'Ekranas', 'Rodyti atsakymų variantus ekrane', 'bool', true, 'Išjungus variantai matomi tik telefonuose.'],
        ['screen_counter', 'Ekranas', 'Rodyti, kiek žmonių atsakė', 'bool', true, ''],
        ['screen_names', 'Ekranas', 'Rodyti, kas jau atsakė', 'bool', true, 'Matosi avatarai, bet ne pasirinkimai.'],
        ['show_fact', 'Ekranas', 'Rodyti įdomų faktą', 'bool', true, ''],
        ['board_size', 'Ekranas', 'Kiek žaidėjų lyderių lentelėje', 'number', 5, '', [3, 10]],
        ['freeze_board', 'Ekranas', 'Slėpti vietas (intriga finalui)', 'bool', false, 'Lyderių lentelė ir vietos telefonuose paslepiamos.'],
        ['anonymous', 'Ekranas', 'Nuomonės ir laisvi atsakymai anonimiški', 'bool', true, ''],
        ['moderate', 'Ekranas', 'Tikrinti laisvus atsakymus prieš rodant', 'bool', false, 'Žodžiai ekrane atsiras tik tau patvirtinus.'],
        ['snow', 'Ekranas', 'Sniegas', 'bool', true, ''],

        ['sound', 'Garsas', 'Garso efektai', 'bool', true, ''],
        ['music', 'Garsas', 'Kalėdinė muzika', 'bool', true, 'Pati groja laukimo salėje, per pertraukas ir finale. Įjungus vėl – pradeda groti iškart.'],
        ['volume', 'Garsas', 'Garsumas', 'number', 60, '0–100', [0, 100]],

        ['time_default', 'Eiga', 'Laikas klausimui (s)', 'number', 20, 'Jei klausimui nenurodytas atskiras.', [5, 300]],
        ['lead_sec', 'Eiga', 'Atgalinis skaičiavimas prieš klausimą (s)', 'number', 4, 'Mažiau nei 3 s nerekomenduojama: telefonai turi spėti gauti klausimą.', [2, 15]],
        ['end_when_all', 'Eiga', 'Baigti anksčiau, kai atsakė visi', 'bool', true, ''],
        ['auto_advance', 'Eiga', 'Automatinis režimas', 'bool', false, 'Žaidimas pats pereina prie kito klausimo.'],
        ['reveal_sec', 'Eiga', 'Automatiškai: kiek rodyti atsakymą (s)', 'number', 10, '', [3, 120]],
        ['board_sec', 'Eiga', 'Automatiškai: kiek rodyti lentelę (s)', 'number', 7, '', [3, 120]],
        ['board_every', 'Eiga', 'Lyderių lentelė kas kiek klausimų', 'number', 1, '0 – tik pabaigoje.', [0, 50]],
        ['allow_join', 'Eiga', 'Leisti prisijungti naujiems žaidėjams', 'bool', true, ''],

        ['speed_bonus', 'Taškai', 'Greitis turi įtakos taškams', 'bool', true, 'Išjungus teisingas atsakymas visada vertas 1000.'],
        ['streak_bonus', 'Taškai', 'Serijos premija', 'bool', true, '+100 už 3 iš eilės, +200 už 4, +300 už 5 ir daugiau.'],
        ['catchup', 'Taškai', 'Pasivijimo premija', 'bool', false, '+20 % paskutiniam ketvirtadaliui žaidėjų.'],
        ['jokers', 'Taškai', 'Kalėdų senelio dovanos', 'bool', true, 'Po vieną 50/50 ir dvigubus taškus kiekvienam.'],

        ['reactions', 'Smagumai', 'Emoji reakcijos', 'bool', true, ''],
        ['teams', 'Smagumai', 'Komandinis žaidimas', 'bool', false, 'Komandos taškai – narių vidurkis.'],
        ['team_names', 'Smagumai', 'Komandos (per kablelį)', 'text', '🦌 Elniai, 🧝 Nykštukai', 'Nuo 2 iki 6.'],
        ['team_pick', 'Smagumai', 'Komandą renkasi pats žaidėjas', 'bool', true, 'Išjungus paskirstoma po lygiai.'],
    ];
}
function settings_defaults(): array {
    static $d = null;
    if ($d === null) { $d = []; foreach (settings_def() as $s) $d[$s[0]] = $s[4]; }
    return $d;
}
/** Paima tik žinomus raktus ir sutvarko reikšmes. */
function settings_clean(array $in): array {
    $out = [];
    foreach (settings_def() as $s) {
        [$k, , , $type] = $s;
        if (!array_key_exists($k, $in)) continue;
        $v = $in[$k];
        $out[$k] = match ($type) {
            'bool' => (bool)$v,
            'number' => max($s[6][0], min($s[6][1], (int)$v)),
            'select' => is_string($v) && isset($s[6][$v]) ? $v : $s[4],
            default => clean($v, 200),
        };
    }
    return $out;
}
function settings_global(): array {
    return array_merge(settings_defaults(), settings_clean(unjs(setting_raw('game_defaults'))));
}
function team_list(array $set): array {
    $t = array_values(array_filter(array_map(fn($x) => clean($x, 30), explode(',', $set['team_names'])), fn($x) => $x !== ''));
    return count($t) >= 2 ? array_slice($t, 0, 6) : ['🦌 Elniai', '🧝 Nykštukai'];
}
