<?php
const KAL = 1;
require dirname(__DIR__) . '/inc/bootstrap.php';
page_head('../', 'Admin', ['base.css', 'admin.css']);
?>
<body class="admin"><div id="net" hidden>Ryšys nutrūko, jungiamasi…</div><main id="app"><p class="loading">🎄</p></main>
<?php page_scripts('../', ['common.js', 'admin.js', 'admin-ai.js', 'admin-live.js']) ?>
</body></html>
