<?php
const KAL = 1;
require __DIR__ . '/inc/bootstrap.php';
if (!is_file(__DIR__ . '/config.php')) { header('Location: install.php'); exit; }
page_head('', '', ['base.css', 'player.css']);
?>
<body class="page"><canvas id="snow" aria-hidden="true"></canvas><div class="garland" aria-hidden="true"></div>
<div id="net" hidden>Ryšys nutrūko, jungiamasi…</div><main id="app" class="wrap"><p class="loading">🎄</p></main>
<?php page_scripts('', ['common.js', 'player.js']) ?>
</body></html>
