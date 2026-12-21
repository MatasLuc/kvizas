<?php
if (!defined('KAL')) { http_response_code(404); exit; }
require_once __DIR__ . '/import.php';

/** Pavyzdinis kvizas – po vieną beveik kiekvieno tipo klausimą. */
function seed_quiz(): void {
    $quiz = insert('kal_quizzes', ['title' => 'Kalėdos #26 – pavyzdinis kvizas', 'created_at' => now_dt()]);
    $o = fn(array $opts, array $ok = [0]) => ['options' => $opts, 'correct' => $ok];
    $list = [
        ['scale', 'scale', 'Kaip labai laukei šių Kalėdų?', ['min_label' => 'Kokių Kalėdų?', 'max_label' => 'Nuo sausio!'], ['emoji' => '🎄']],
        ['single', 'single', 'Kiek patiekalų tradiciškai dedama ant Kūčių stalo?', $o(['12', '7', '9', '13']), ['fact' => 'Dvylika patiekalų siejama su dvylika mėnesių ir dvylika apaštalų.', 'hint' => 'Tiek pat, kiek mėnesių metuose.', 'category' => 'Tradicijos']],
        ['tf', 'tf', 'Elnias Rudolfas pirmą kartą pasirodė parduotuvių tinklo išleistoje knygelėje.', $o([], [0]), ['fact' => '1939 m. jį sugalvojo Robertas L. May „Montgomery Ward“ parduotuvių reklaminei knygelei.', 'emoji' => '🦌']],
        ['multi', 'multi', 'Kuriose šalyse per Kalėdas yra vasara?', $o(['Australija', 'Argentina', 'Naujoji Zelandija', 'Kanada', 'Japonija'], [0, 1, 2]), ['fact' => 'Pietų pusrutulyje gruodį prasideda vasara, tad Kalėdos ten dažnai švenčiamos paplūdimyje.', 'category' => 'Pasaulis']],
        ['single', 'emoji', 'Atspėk kalėdinį filmą', $o(['Vienas namuose', 'Kietas riešutėlis', 'Poliarinis ekspresas', 'Grinčas']), ['emoji' => '🏠👦🎄🔨', 'category' => 'Kinas']],
        ['number', 'number', 'Kiek dovanų iš viso padovanojama dainoje „Dvylika Kalėdų dienų“?', ['answer' => 364, 'min' => 0, 'max' => 1000, 'step' => 1, 'tolerance' => 250, 'unit' => 'dov.'], ['fact' => 'Sudėjus visų dvylikos dienų dovanas, išeina 364 – beveik po vieną kiekvienai metų dienai.', 'hint' => 'Beveik kaip dienų metuose.']],
        ['mostlikely', 'mostlikely', 'Kas greičiausiai pirmas užmigs per šią šventę?', [], ['emoji' => '😴']],
        ['order', 'order', 'Išdėstyk šventes nuo metų pradžios', ['items' => ['Trys karaliai', 'Užgavėnės', 'Joninės', 'Vėlinės', 'Kūčios']], ['time_sec' => 30]],
        ['single', 'odd', 'Kas netinka ant tradicinio Kūčių stalo?', $o(['Kepta žąsis', 'Silkė', 'Kūčiukai', 'Aguonpienis']), ['fact' => 'Per Kūčias tradiciškai mėsa nevalgoma.', 'category' => 'Tradicijos']],
        ['pairs', 'pairs', 'Kaip kur sveikinama su Kalėdomis?', ['pairs' => [['Vokietija', 'Frohe Weihnachten'], ['Ispanija', 'Feliz Navidad'], ['Prancūzija', 'Joyeux Noël'], ['Italija', 'Buon Natale']]], ['time_sec' => 30, 'category' => 'Pasaulis']],
        ['open', 'open', 'Koks juokingiausias tavo Kalėdų prisiminimas?', [], ['time_sec' => 60, 'emoji' => '😂']],
        ['majority', 'majority', 'Be ko Kūčių stalas neįsivaizduojamas? Atspėk, ką pasirinks dauguma!', $o(['Silkė', 'Kūčiukai', 'Mandarinai', 'Vinegretas'], []), []],
        ['text', 'text', 'Kaip vadinasi maži sausainiukai, per Kūčias valgomi su aguonpieniu?', ['accept' => ['Kūčiukai', 'Kūčiukas', 'Šližikai', 'Prėskučiai']], ['emoji' => '🍪🥛']],
        ['whowrote', 'whowrote', 'Kas parašė šį prisiminimą?', [], ['emoji' => '🕵️']],
        ['tf', 'tf', 'Pingvinai gyvena Šiaurės ašigalyje kartu su Kalėdų Seneliu.', $o([], [1]), ['fact' => 'Laukiniai pingvinai gyvena beveik vien pietų pusrutulyje. Šiaurėje – baltieji lokiai.', 'emoji' => '🐧']],
        ['poll', 'wyr', 'Ką rinktumeisi?', $o(['Sniegą visą žiemą', 'Po dovaną kiekvieną mėnesį'], []), ['emoji' => '🤔']],
        ['single', 'twotruths', 'Du teiginiai teisingi, vienas – melas. Kuris melas?', $o(['Kalėdų Senelį išrado „Coca-Cola“', 'Rudolfą sugalvojo reklamos tekstų kūrėjas', 'Vokietijoje dirbtinės eglutės būdavo gaminamos iš žąsų plunksnų']), ['fact' => '„Coca-Cola“ reklamos išpopuliarino dabartinį Senelio įvaizdį, bet raudonai apsirengęs jis vaizduotas ir anksčiau.', 'mult' => 2]],
        ['cloud', 'cloud', 'Vienu žodžiu: kas tau yra Kalėdos?', [], ['emoji' => '💭']],
        ['single', 'single', 'Kurioje šalyje yra Rovaniemis – oficialus Kalėdų Senelio miestas?', $o(['Suomija', 'Norvegija', 'Švedija', 'Islandija']), ['wager' => 1, 'fact' => 'Rovaniemis yra Laplandijoje, prie pat Šiaurės poliarinio rato.', 'category' => 'Pasaulis']],
    ];
    $open = 0;
    foreach ($list as [$type, $kind, $text, $data, $extra]) {
        if ($type === 'whowrote') $data = ['source_id' => $open];
        $id = question_insert($quiz, question_clean(['type' => $type, 'kind' => $kind, 'text' => $text, 'data' => $data] + $extra));
        if ($type === 'open') $open = $id;
    }
}
