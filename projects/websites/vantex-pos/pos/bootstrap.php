<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}
$now = time();
if (isset($_SESSION['pos_last_activity']) && ($now - (int)$_SESSION['pos_last_activity']) > 1800) {
    $_SESSION = [];
    session_regenerate_id(true);
}
if (isset($_SESSION['pos_created_at']) && ($now - (int)$_SESSION['pos_created_at']) > 28800) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['pos_created_at'] = $_SESSION['pos_created_at'] ?? $now;
$_SESSION['pos_last_activity'] = $now;
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://challenges.cloudflare.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: https:; connect-src 'self' https://challenges.cloudflare.com; frame-src https://challenges.cloudflare.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
header('Cache-Control: no-store, private');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
date_default_timezone_set('Africa/Nairobi');
define('POS_NAME', 'VANTEX POS');
define('POS_TAGLINE', 'Retail sales & inventory');
define('POS_BASE', __DIR__);
define('POS_URL', 'index.php');
if (!is_file(dirname(__DIR__) . '/db.php')) {
    http_response_code(503);
    exit('Database configuration is missing. Copy db.example.php to db.php and enter your hosting database details.');
}
$db = require dirname(__DIR__) . '/db.php';
$dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $db['host'], (int)($db['port'] ?? 3306), $db['dbname'], $db['charset'] ?? 'utf8mb4');
try {
    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    error_log('[VANTEX POS] Database connection failed: '.$e->getMessage());
    http_response_code(503);
    exit('The database is temporarily unavailable. Check the private database configuration.');
}
function h(?string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function setting(PDO $pdo, string $key, string $default=''): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $q = $pdo->query("SELECT setting_key, setting_value FROM store_settings");
            foreach ($q->fetchAll() as $row) $cache[$row['setting_key']] = (string)$row['setting_value'];
        } catch (Throwable $e) { $cache = []; }
    }
    return $cache[$key] ?? $default;
}
function set_setting(PDO $pdo, string $key, string $value): void {
    $q = $pdo->prepare("INSERT INTO store_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
    $q->execute([$key,$value]);
}
function money(PDO $pdo, float|int|string $v): string {
    $cur = setting($pdo,'currency','KES');
    return $cur.' '.number_format((float)$v, 2);
}
function csrf(): string { if (empty($_SESSION['pos_csrf'])) $_SESSION['pos_csrf']=bin2hex(random_bytes(32)); return $_SESSION['pos_csrf']; }
function verify_csrf(): void {
    if (!hash_equals($_SESSION['pos_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(419); exit('Your session token expired. Refresh and try again.');
    }
}
function user(): ?array { return $_SESSION['pos_user'] ?? null; }
function require_login(): void { if (!user()) { header('Location: index.php?page=login'); exit; } }
function require_role(array $roles): void { require_login(); if (!in_array(user()['role'], $roles, true)) { http_response_code(403); exit('You do not have permission to perform this action.'); } }
function flash(string $type,string $message): void { $_SESSION['pos_flash']=['type'=>$type,'message'=>$message]; }
function go(string $page='dashboard', array $params=[]): never { $params=['page'=>$page]+$params; header('Location: index.php?'.http_build_query($params)); exit; }
function audit(PDO $pdo,string $action,string $entity,?int $entityId=null,array $details=[]): void {
    $q=$pdo->prepare('INSERT INTO audit_logs(user_id,action,entity,entity_id,details,ip_address) VALUES(?,?,?,?,?,?)');
    $q->execute([user()['id']??null,$action,$entity,$entityId,json_encode($details,JSON_UNESCAPED_SLASHES),substr($_SERVER['REMOTE_ADDR']??'',0,45)]);
}
function table_exists(PDO $pdo, string $name): bool {
    $q=$pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name=?");
    $q->execute([$name]); return (int)$q->fetchColumn() > 0;
}
function column_exists(PDO $pdo, string $table, string $column): bool {
    $q=$pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name=? AND column_name=?");
    $q->execute([$table,$column]); return (int)$q->fetchColumn() > 0;
}
