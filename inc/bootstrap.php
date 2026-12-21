<?php
declare(strict_types=1);
if (!defined('KAL')) { http_response_code(404); exit; }

date_default_timezone_set('Europe/Vilnius');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

define('ROOT', dirname(__DIR__));
const DEFAULT_TITLE = 'Kalėdos #26';

/** Klaida, kurios tekstą saugu parodyti vartotojui. */
class UserError extends Exception {
    public function __construct(string $msg, public int $status = 400) { parent::__construct($msg); }
}
function fail(string $msg, int $status = 400): never { throw new UserError($msg, $status); }

function config(): array {
    static $c = null;
    if ($c === null) {
        $f = ROOT . '/config.php';
        if (!is_file($f)) fail('Svetainė dar neįdiegta. Atidaryk install.php.', 503);
        $c = require $f;
    }
    return $c;
}

function db_connect(array $c): PDO {
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], (int)($c['db_port'] ?? 3306), $c['db_name']);
    return new PDO($dsn, $c['db_user'], $c['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
}
/** $fresh – prisijungti iš naujo: po ilgos užklausos kitur MySQL ryšį gali būti nutraukęs. */
function db(bool $fresh = false): PDO {
    static $p = null;
    if ($fresh) $p = null;
    return $p ??= db_connect(config());
}
function q(string $sql, array $args = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute(array_values($args));
    return $s;
}
function row(string $sql, array $args = []): ?array { return q($sql, $args)->fetch() ?: null; }
function rows(string $sql, array $args = []): array { return q($sql, $args)->fetchAll(); }
function val(string $sql, array $args = []): mixed { $v = q($sql, $args)->fetchColumn(); return $v === false ? null : $v; }
function insert(string $table, array $data): int {
    $cols = array_keys($data);
    q("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', $data);
    return (int)db()->lastInsertId();
}
function update(string $table, array $data, int $id): void {
    if (!$data) return;
    q("UPDATE $table SET " . implode(',', array_map(fn($c) => "$c=?", array_keys($data))) . ' WHERE id=?', [...array_values($data), $id]);
}

function now_ms(): int { return (int)round(microtime(true) * 1000); }
function now_dt(): string { return date('Y-m-d H:i:s'); }
function js(mixed $v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR); }
function unjs(?string $s): array { $v = $s ? json_decode($s, true) : null; return is_array($v) ? $v : []; }

/** Išvalo tekstą: be valdymo simbolių, be tarpų galuose, iki nurodyto ilgio. */
function clean(mixed $s, int $max): string {
    if (!is_scalar($s)) return '';
    $s = mb_scrub((string)$s, 'UTF-8');
    $s = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]+/u', ' ', $s) ?? '';
    return mb_substr(trim($s), 0, $max);
}
function name_key(string $name): string {
    return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)) ?? '', 'UTF-8');
}
/** Tekstų palyginimui: mažosios, be lietuviškų raidžių ir skyrybos. */
function norm_text(string $s): string {
    $s = mb_strtolower($s, 'UTF-8');
    $s = strtr($s, ['ą'=>'a','č'=>'c','ę'=>'e','ė'=>'e','į'=>'i','š'=>'s','ų'=>'u','ū'=>'u','ž'=>'z','é'=>'e','ö'=>'o','ü'=>'u','ä'=>'a']);
    $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? '';
    return trim($s);
}

/* ---------- PIN šifravimas (adminas turi galėti jį pamatyti) ---------- */
function pin_encrypt(string $pin): string {
    $iv = random_bytes(12);
    $ct = openssl_encrypt($pin, 'aes-256-gcm', hex2bin(config()['pin_key']), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}
function pin_decrypt(string $enc): ?string {
    $b = base64_decode($enc, true);
    if ($b === false || strlen($b) < 29) return null;
    $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', hex2bin(config()['pin_key']), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
    return $p === false ? null : $p;
}
function check_pin_format(mixed $pin): string {
    $pin = is_scalar($pin) ? (string)$pin : '';
    if (!preg_match('/^\d{4}$/D', $pin)) fail('PIN turi būti lygiai 4 skaitmenys.');
    return $pin;
}

/* ---------- Prisijungimas ---------- */
function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}
function set_auth_cookie(string $token, int $expires): void {
    setcookie('kal_s', $token, ['expires' => $expires, 'path' => '/', 'httponly' => true, 'secure' => is_https(), 'samesite' => 'Lax']);
}
function login_player(int $id): void {
    $token = bin2hex(random_bytes(32));
    $exp = time() + 60 * 86400;
    q('DELETE FROM kal_sessions WHERE expires_at < ?', [now_dt()]);
    insert('kal_sessions', ['token_hash' => hash('sha256', $token), 'player_id' => $id, 'expires_at' => date('Y-m-d H:i:s', $exp)]);
    q('UPDATE kal_players SET last_login=? WHERE id=?', [now_dt(), $id]);
    set_auth_cookie($token, $exp);
}
function current_player(): ?array {
    static $p = false;
    if ($p === false) {
        $t = $_COOKIE['kal_s'] ?? '';
        $p = is_string($t) && strlen($t) === 64
            ? row('SELECT p.* FROM kal_sessions s JOIN kal_players p ON p.id=s.player_id WHERE s.token_hash=? AND s.expires_at>? AND p.is_blocked=0', [hash('sha256', $t), now_dt()])
            : null;
    }
    return $p;
}
function need_player(): array { return current_player() ?? fail('Pirma prisijunk.', 401); }
function need_admin(): array {
    $p = need_player();
    if (!$p['is_admin']) fail('Reikia administratoriaus teisių.', 403);
    return $p;
}

/* ---------- Bendri nustatymai ---------- */
function setting_raw(string $k, string $default = ''): string {
    static $all = null;
    if ($all === null || $k === '__reset') {
        $all = [];
        foreach (rows('SELECT k,v FROM kal_settings') as $r) $all[$r['k']] = $r['v'];
    }
    return $all[$k] ?? $default;
}
function setting_save(string $k, string $v): void {
    q('REPLACE INTO kal_settings (k,v) VALUES (?,?)', [$k, $v]);
    setting_raw('__reset');
}
function site_title(): string { return setting_raw('title', DEFAULT_TITLE); }

/** Puslapių galva: pavadinimas, favicon, stiliai. */
function page_head(string $base, string $sub, array $css, bool $themes = false): void {
    try { $title = site_title(); } catch (Throwable) { $title = DEFAULT_TITLE; }
    $t = htmlspecialchars($title);
    $full = $sub ? htmlspecialchars($sub) . ' · ' . $t : $t;
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-cache');
    echo "<!doctype html>\n<html lang=\"lt\">\n<head>\n<meta charset=\"utf-8\">\n<title>$full</title>\n";
    echo "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1, viewport-fit=cover\">\n<meta name=\"theme-color\" content=\"#a9d3ea\">\n<meta name=\"robots\" content=\"noindex\">\n";
    echo "<meta name=\"apple-mobile-web-app-capable\" content=\"yes\">\n<meta name=\"apple-mobile-web-app-title\" content=\"$t\">\n";
    echo "<link rel=\"icon\" type=\"image/svg+xml\" href=\"{$base}assets/favicon.svg\">\n<link rel=\"icon\" type=\"image/png\" sizes=\"64x64\" href=\"{$base}assets/favicon.png\">\n<link rel=\"apple-touch-icon\" href=\"{$base}assets/icon-180.png\">\n";
    // Pasirinkta tema pritaikoma dar prieš piešiant puslapį, kad jis nesumirgėtų.
    if ($themes) echo "<script>try{if(localStorage.kal_theme==='dark'){document.documentElement.dataset.theme='dark';document.querySelector('[name=theme-color]').content='#0b1f2a'}}catch{}</script>\n";
    foreach ($css as $f) echo '<link rel="stylesheet" href="' . asset($base, "css/$f") . "\">\n";
    echo '<script>window.KAL=' . json_encode(['base' => $base, 'title' => $title], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . "</script>\n</head>\n";
}
function asset(string $base, string $p): string { return $base . 'assets/' . $p . '?v=' . (@filemtime(ROOT . "/assets/$p") ?: 1); }
function page_scripts(string $base, array $files): void {
    foreach ($files as $f) echo '<script src="' . asset($base, "js/$f") . "\"></script>\n";
}
