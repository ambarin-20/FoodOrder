<?php
/* =====================================================================
   includes/bootstrap.php - security setup loaded by every page:
   config, error handling, headers, session, CSRF, database, rate limits.
   ===================================================================== */
if (defined('FO_BOOT')) return;
define('FO_BOOT', true);

/* ---------- Config: real environment variables win, then config.local.php ---------- */
function cfg(string $key, $default = null) {
    static $file = null;
    if ($file === null) {
        $path = dirname(__DIR__) . '/config.local.php';
        $file = is_file($path) ? (array)require $path : [];
    }
    $env = getenv($key);
    if ($env !== false) return $env;
    return $file[$key] ?? $default;
}
function cfg_bool(string $key, bool $default = false): bool {
    return filter_var(cfg($key, $default), FILTER_VALIDATE_BOOLEAN);
}
/** Debug features work only when switched on AND the visitor is on this same computer. */
function dev_mode(): bool {
    return cfg_bool('APP_DEBUG') && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}
/** No SMS provider is connected, so a phone code can only be shown in local debug mode. */
function phone_required(): bool {
    return dev_mode();
}
function is_verified(array $user): bool {
    return !empty($user['email_verified']) && (!phone_required() || !empty($user['phone_verified']));
}

/* ---------- Errors are logged, never shown to visitors ---------- */
error_reporting(E_ALL);
ini_set('display_errors', dev_mode() ? '1' : '0');
ini_set('log_errors', '1');

function is_api_request(): bool {
    return (bool)preg_match('/_(api|ajax)\.php$/', $_SERVER['SCRIPT_NAME'] ?? '');
}
function stop_request(int $code, string $msg): void {
    http_response_code($code);
    if (is_api_request()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'msg' => $msg]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
    }
    exit;
}
set_exception_handler(function (Throwable $ex) {
    error_log((string)$ex);
    stop_request(500, 'Something went wrong. Please try again.');
});

/* ---------- Security headers ---------- */
function is_https(): bool {
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
// 'unsafe-inline' is needed because the pages use inline <script> and <style>.
header("Content-Security-Policy: default-src 'self'; "
    . "script-src 'self' 'unsafe-inline'; "
    . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com; "
    . "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com; "
    . "img-src 'self' data:; connect-src 'self'; object-src 'none'; "
    . "base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
if (is_https()) header('Strict-Transport-Security: max-age=31536000');
// No CORS headers on purpose: other websites are not allowed to read these responses.

/* ---------- Session ---------- */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ---------- Output escaping ---------- */
function e($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/* ---------- CSRF: every POST in the whole site must carry the session token ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function csrf_check(): void {
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        stop_request(400, 'Your security token expired. Please refresh the page and try again.');
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') csrf_check();

/* ---------- Database ---------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    try {
        $pdo = new PDO(
            'mysql:host=' . cfg('DB_HOST', 'localhost') . ';dbname=' . cfg('DB_NAME', 'my_database') . ';charset=utf8mb4',
            cfg('DB_USER', 'root'),
            cfg('DB_PASS', ''),
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    } catch (PDOException $ex) {
        error_log('Database connection failed: ' . $ex->getMessage());
        stop_request(500, 'The site is temporarily unavailable.');
    }
    return $pdo;
}

/* ---------- Rate limiting (stored in the database, so clearing cookies does not reset it) ---------- */
function rate_key(string $name, string $who): string {
    return hash('sha256', $name . '|' . $who);
}
function rate_allow(string $name, string $who, int $max, int $seconds): bool {
    $key = rate_key($name, $who);
    $now = time();
    $sql = 'INSERT INTO rate_limits (bucket, hits, reset_at) VALUES (?, 1, ?)
            ON DUPLICATE KEY UPDATE hits = IF(reset_at <= ?, 1, hits + 1), reset_at = IF(reset_at <= ?, ?, reset_at)';
    $args = [$key, $now + $seconds, $now, $now, $now + $seconds];
    try {
        db()->prepare($sql)->execute($args);
    } catch (PDOException $ex) {
        if ($ex->getCode() !== '42S02') throw $ex;   // only handle "table does not exist"
        db()->exec('CREATE TABLE IF NOT EXISTS rate_limits (
            bucket CHAR(64) NOT NULL PRIMARY KEY, hits INT UNSIGNED NOT NULL, reset_at INT UNSIGNED NOT NULL)');
        db()->prepare($sql)->execute($args);
    }
    $st = db()->prepare('SELECT hits FROM rate_limits WHERE bucket = ?');
    $st->execute([$key]);
    return (int)$st->fetchColumn() <= $max;
}
function rate_clear(string $name, string $who): void {
    db()->prepare('DELETE FROM rate_limits WHERE bucket = ?')->execute([rate_key($name, $who)]);
}
function client_ip(): string {
    return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}
function rate_limit(string $name, string $who, int $max, int $seconds): void {
    if (!rate_allow($name, $who, $max, $seconds)) {
        header('Retry-After: ' . $seconds);
        stop_request(429, 'Too many attempts. Please wait a while and try again.');
    }
}

/* ---------- Logout links: ignore requests started by another website ---------- */
function cross_site_request(): bool {
    return ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site';
}
