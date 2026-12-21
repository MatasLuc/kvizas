<?php
const KAL = 1;
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/settings.php';

$cfgFile = __DIR__ . '/config.php';
$err = ''; $done = false; $manual = '';
$has = is_file($cfgFile);
$checks = [
    'PHP 8.1 ar naujesnė (dabar ' . PHP_VERSION . ')' => PHP_VERSION_ID >= 80100,
    'PDO MySQL' => extension_loaded('pdo_mysql'),
    'OpenSSL' => extension_loaded('openssl'),
    'mbstring' => extension_loaded('mbstring'),
    'fileinfo' => extension_loaded('fileinfo'),
    'Aplankas „uploads“ leidžia rašyti' => is_writable(__DIR__ . '/uploads'),
    'Aplankas „runtime“ leidžia rašyti' => is_writable(__DIR__ . '/runtime'),
];
function installed(): bool {
    try { return (bool)val('SELECT id FROM kal_players WHERE is_admin=1 LIMIT 1'); }
    catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) === 1146) return false; throw $e; }
}
try {
    if ($has && installed()) $done = true;
    elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$has) {
            $f = fn($k) => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
            $c = ['db_host' => $f('host') ?: 'localhost', 'db_port' => (int)($f('port') ?: 3306), 'db_name' => $f('name'), 'db_user' => $f('user'), 'db_pass' => (string)($_POST['pass'] ?? ''), 'pin_key' => bin2hex(random_bytes(32))];
            db_connect($c); // Patikrina prisijungimą prieš įrašant
            $src = "<?php\nreturn " . var_export($c, true) . ";\n";
            if (@file_put_contents($cfgFile, $src) === false) { $manual = $src; throw new UserError('Nepavyko įrašyti config.php. Sukurk šį failą rankiniu būdu su žemiau esančiu turiniu ir atnaujink puslapį.'); }
            @chmod($cfgFile, 0640);
        }
        if (strlen(config()['pin_key'] ?? '') !== 64) fail('config.php trūksta „pin_key“ (64 šešioliktainiai simboliai).');
        $sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/sql/schema.sql'));
        foreach (array_filter(array_map('trim', explode(";\n", $sql . "\n"))) as $stmt) db()->exec($stmt);
        if (!installed()) {
            setting_save('title', DEFAULT_TITLE);
            if (!val('SELECT id FROM kal_quizzes LIMIT 1')) { require __DIR__ . '/inc/seed.php'; seed_quiz(); }
            insert('kal_players', ['name' => 'Matas', 'name_key' => name_key('Matas'), 'pin_enc' => pin_encrypt('1111'), 'avatar' => '🎅', 'is_admin' => 1, 'created_at' => now_dt()]);
        }
        $done = true;
    }
} catch (UserError $e) { $err = $e->getMessage(); }
catch (PDOException $e) { error_log((string)$e); $err = 'Nepavyko prisijungti prie MySQL arba sukurti lentelių. Patikrink duomenis. (' . ($e->errorInfo[1] ?? $e->getCode()) . ')'; }
$h = fn($s) => htmlspecialchars((string)$s);
page_head('', 'Diegimas', ['base.css', 'player.css']);
?>
<body class="page"><main class="wrap">
<div class="logo"><span class="logo-tree">🎄</span><h1><?= $h(DEFAULT_TITLE) ?></h1><p>Diegimas</p></div>
<?php if ($done): ?>
  <div class="card"><h2>Įdiegta ✓</h2>
  <p>Prisijunk vardu <b>Matas</b>, PIN <b>1111</b>, ir iškart pasikeisk PIN.</p>
  <p>Diegimo failą <b>install.php</b> dabar gali ištrinti.</p>
  <a class="btn primary" href="./">Atidaryti svetainę</a></div>
<?php else: ?>
  <form class="card" method="post">
  <h2>Serverio patikra</h2>
  <?php foreach ($checks as $n => $ok): ?><p><?= $ok ? '✅' : '❌' ?> <?= $h($n) ?></p><?php endforeach ?>
  <?php if ($err): ?><p class="error"><?= $h($err) ?></p><?php endif ?>
  <?php if ($manual): ?><textarea rows="10" readonly><?= $h($manual) ?></textarea><?php endif ?>
  <?php if (!$has): ?>
    <h2>MySQL duomenys</h2>
    <p class="muted">Juos rasi savo hostingo valdymo skydelyje (ten pat, kur phpMyAdmin).</p>
    <?php foreach (['host' => ['Serveris', 'localhost'], 'port' => ['Prievadas', '3306'], 'name' => ['Duomenų bazė', ''], 'user' => ['Vartotojas', '']] as $k => [$l, $d]): ?>
    <label><?= $l ?><input name="<?= $k ?>" value="<?= $h(is_string($_POST[$k] ?? null) ? $_POST[$k] : $d) ?>" required autocomplete="off"></label>
    <?php endforeach ?>
    <label>Slaptažodis<input name="pass" type="password" autocomplete="off"></label>
  <?php endif ?>
  <button class="btn primary">Įdiegti</button></form>
<?php endif ?>
</main></body></html>
