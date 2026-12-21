<?php
const KAL = 1;
require dirname(__DIR__) . '/inc/bootstrap.php';
require dirname(__DIR__) . '/inc/scene.php';
page_head('../', 'Ekranas', ['base.css', 'screen.css']);
?>
<body class="screen"><?php scene() ?><canvas id="snow" aria-hidden="true"></canvas><div class="garland" aria-hidden="true"></div>
<div id="net" hidden>Ryšys nutrūko, jungiamasi…</div><main id="app"></main><div id="react" aria-hidden="true"></div><canvas id="fx" aria-hidden="true"></canvas><div id="overlay" hidden></div>
<?php page_scripts('../', ['qrcode.js', 'common.js', 'sound.js', 'screen-show.js', 'screen.js']) ?>
</body></html>
