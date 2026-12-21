<?php
const KAL = 1;
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/scene.php';
if (!is_file(__DIR__ . '/config.php')) { header('Location: install.php'); exit; }
page_head('', '', ['base.css', 'player.css'], true);
?>
<body class="page"><?php scene() ?><canvas id="snow" aria-hidden="true"></canvas><div class="garland" aria-hidden="true"></div>
<div id="net" hidden>Ryšys nutrūko, jungiamasi…</div><main id="app" class="wrap"><p class="loading">🎄</p></main>
<footer class="theme" id="theme"></footer>
<?php page_scripts('', ['common.js', 'player.js']) ?>
</body></html>
