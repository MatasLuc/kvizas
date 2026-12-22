<?php
// Laikrodžio sinchronizavimas – be bazės, kad atsakytų kuo greičiau.
if (($_GET['a'] ?? '') === 'time') {
    header('Content-Type: application/json'); header('Cache-Control: no-store');
    echo '{"now":' . (int)round(microtime(true) * 1000) . '}';
    exit;
}
const KAL = 1;
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/settings.php';
require __DIR__ . '/inc/game.php';

function send(mixed $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo js($data);
    exit;
}
try {
    $a = is_string($_GET['a'] ?? null) ? $_GET['a'] : '';
    if (!preg_match('/^[a-z_0-9]{2,40}$/D', $a)) fail('Nežinomas veiksmas.', 404);
    $isAdmin = str_starts_with($a, 'a_');
    require __DIR__ . ($isAdmin ? '/inc/api_admin.php' : '/inc/api_player.php');
    if (str_starts_with($a, 'a_ai')) require __DIR__ . '/inc/api_ai.php';
    if (!in_array($a, ['pulse', 'media'], true) && !str_starts_with($a, 'a_export')) {
        // Savos antraštės svetimas puslapis nusiųsti negali – apsauga nuo CSRF.
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_KAL'] ?? '') !== '1') fail('Netinkama užklausa.', 405);
    }
    if ($isAdmin) need_admin();
    $in = str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/') ? $_POST : unjs(file_get_contents('php://input') ?: '');
    $fn = 'api_' . $a;
    if (!function_exists($fn)) fail('Nežinomas veiksmas.', 404);
    send($fn($in) ?? ['ok' => true]);
} catch (UserError $e) {
    send(['error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log((string)$e);
    send(['error' => 'Įvyko serverio klaida. Bandyk dar kartą.'], 500);
}
