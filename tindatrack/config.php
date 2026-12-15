<?php
// Database and app settings. Each one is read, in this order, from:
//   1. a real environment variable (hosting panel, Apache SetEnv, Docker),
//   2. a .env file in this folder (copy .env.example to .env and fill it in; never commit it),
//   3. the XAMPP default below.
// With no .env file and no variables, XAMPP works as before: localhost, database tindatrack, user root, no password.
function env($key, $default = '') {
    static $file = null;
    if ($file === null) {
        $file = [];
        if (is_readable(__DIR__ . '/.env'))
            foreach (file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line)
                if (preg_match('/^\s*([A-Z_][A-Z0-9_]*)\s*=\s*(.*?)\s*$/', $line, $m)) $file[$m[1]] = preg_replace('/^([\'"])(.*)\1$/', '$2', $m[2]);
    }
    $v = getenv($key);
    if ($v === false) $v = $_SERVER[$key] ?? $file[$key] ?? $default;
    return (string)$v;
}
// HTTPS? Also true behind a proxy or load balancer that passes X-Forwarded-Proto
$https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') == 443
    || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
// Session cookie: not readable by JavaScript (httponly), not sent on cross-site posts (SameSite=Lax),
// and only sent over HTTPS when the site is opened with https:// (secure)
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
ini_set('session.use_strict_mode', '1');
session_start();
// fixes addresses like login.php/index.php
if (!empty($_SERVER['PATH_INFO'])) { header('Location: ' . $_SERVER['SCRIPT_NAME']); exit; }
date_default_timezone_set('Asia/Manila');
try {
    $db = new PDO('mysql:host=' . env('DB_HOST', 'localhost') . ';port=' . (int)env('DB_PORT', '3306') . ';dbname=' . env('DB_NAME', 'tindatrack') . ';charset=utf8mb4',
        env('DB_USER', 'root'), env('DB_PASS', ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $ex) {
    // never show the password; show the database error only on this computer or when APP_DEBUG=1
    http_response_code(500);
    $local = in_array($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', ['127.0.0.1', '::1'], true);
    exit('<h3>Cannot connect to the database.</h3><p>Check DB_HOST, DB_NAME, DB_USER and DB_PASS (see .env.example), and that MySQL is running.</p>'
        . ($local || env('APP_DEBUG') === '1' ? '<pre>' . htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>' : ''));
}
// Same clock as PHP (Philippine time), also on hosts whose MySQL runs on UTC
$db->exec("SET time_zone='+08:00'");

function q($sql, $p = []) { global $db; $s = $db->prepare($sql); $s->execute($p); return $s; }
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function post($k) { return trim((string)($_POST[$k] ?? '')); }
function peso($n) { return '₱' . number_format((float)$n, 2); }
function go($url, $msg = '') { if ($msg) $_SESSION['msg'] = $msg; header("Location: $url"); exit; }
// Quantity in a cart or order: a whole number from 1 to 999 (0 or less means remove)
function qty($n) { return min(999, max(0, (int)$n)); }
function token() { return '<input type="hidden" name="token" value="' . $_SESSION['token'] . '">'; }
// need('admin') or need('admin', 'employee'). The role is re-read so removed accounts lose access
function need(...$roles) {
    $u = q('SELECT role FROM users WHERE id=?', [$_SESSION['user']['id'] ?? 0])->fetch();
    if (!$u) { unset($_SESSION['user']); go('login.php', 'Please log in.'); }
    $_SESSION['user']['role'] = $u['role'];
    if (!in_array($u['role'], $roles, true)) go('index.php', 'You do not have access to that page.');
}
function logit($a) { q('INSERT INTO activity_log(user_id,action) VALUES(?,?)', [$_SESSION['user']['id'] ?? null, mb_substr($a, 0, 200)]); }

if (empty($_SESSION['token'])) $_SESSION['token'] = bin2hex(random_bytes(16));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['token'], (string)($_POST['token'] ?? ''))) exit('Form expired or upload too large. Go back and reload.');

// Empty database (usual on a hosting account, where you cannot run CREATE DATABASE): make the
// tables from database.sql. The CREATE DATABASE and USE lines are skipped, so any database name works.
if (!q("SHOW TABLES LIKE 'settings'")->fetch() || !q("SHOW TABLES LIKE 'users'")->fetch()) {
    $sql = preg_replace(['/^\s*--.*$/m', '/^\s*(CREATE DATABASE|USE)\b.*$/mi'], '', file_get_contents(__DIR__ . '/database.sql'));
    $sql = str_ireplace(['CREATE TABLE ', 'INSERT INTO settings'], ['CREATE TABLE IF NOT EXISTS ', 'INSERT IGNORE INTO settings'], $sql);
    foreach (preg_split('/;\s*$/m', $sql) as $stmt) if (trim($stmt) !== '') $db->exec($stmt);
}
// One-time upgrades for a database made with an older database.sql
if (!q("SHOW COLUMNS FROM settings LIKE 'tagline'")->fetch()) q("ALTER TABLE settings ADD tagline VARCHAR(150) NOT NULL DEFAULT 'Order from your neighborhood store.', ADD font VARCHAR(30) NOT NULL DEFAULT 'system-ui', ADD radius INT NOT NULL DEFAULT 10");
if (!q("SHOW COLUMNS FROM products LIKE 'archived'")->fetch()) q('ALTER TABLE products ADD archived TINYINT NOT NULL DEFAULT 0');
if (q("SHOW COLUMNS FROM products LIKE 'stock'")->fetch()) q('ALTER TABLE products DROP COLUMN stock'); // stock is not tracked (out of scope)
// Privacy (RA 10173): when the customer agreed to the privacy notice. Orders of a deleted account keep no user
if (!q("SHOW COLUMNS FROM users LIKE 'consent_at'")->fetch()) q('ALTER TABLE users ADD consent_at DATETIME NULL');
if (q("SHOW COLUMNS FROM orders LIKE 'user_id'")->fetch()['Null'] === 'NO') q('ALTER TABLE orders MODIFY user_id INT NULL');
// QR pickup: secret key for signing pickup codes (made on first use, see qr_secret())
if (!q("SHOW COLUMNS FROM settings LIKE 'qr_secret'")->fetch()) q("ALTER TABLE settings ADD qr_secret CHAR(64) NOT NULL DEFAULT ''");
q('CREATE TABLE IF NOT EXISTS login_attempts(id INT AUTO_INCREMENT PRIMARY KEY,username VARCHAR(50) NOT NULL,ip VARCHAR(45) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(username,ip,created_at))');

// First run: no owner account yet, so every page goes to the one-time owner setup page
if (basename($_SERVER['SCRIPT_NAME']) !== 'setup.php' && !q("SELECT id FROM users WHERE role='admin'")->fetch()) go('setup.php');
// QR pickup code: "TT-<order id>-<signature>". The signature is an HMAC of the order id with a secret key
// kept in the database, so a code cannot be made up for another order. Customers never see the key.
function qr_secret() {
    static $k = '';
    if ($k === '') $k = (string)q('SELECT qr_secret FROM settings WHERE id=1')->fetchColumn();
    if ($k === '') {
        q("UPDATE settings SET qr_secret=? WHERE id=1 AND qr_secret=''", [bin2hex(random_bytes(32))]);
        $k = (string)q('SELECT qr_secret FROM settings WHERE id=1')->fetchColumn();
    }
    return $k;
}
function pickup_code($id) { $id = (int)$id; return "TT-$id-" . strtoupper(substr(hash_hmac('sha256', "order:$id", qr_secret()), 0, 10)); }
// Returns the order id of a scanned or typed code, or 0 if the code is wrong or was changed
function pickup_id($code) {
    if (!preg_match('/TT-0*(\d{1,9})-([0-9A-F]{10})/i', (string)$code, $m)) return 0;
    return hash_equals(pickup_code($m[1]), 'TT-' . (int)$m[1] . '-' . strtoupper($m[2])) ? (int)$m[1] : 0;
}
// Moves an order to a later status (pending > confirmed > ready > completed) or to cancelled.
// Returns false if someone already changed it. A completed order is added to the sales.
function set_status($id, $from, $to) {
    global $db;
    $flow = ['pending', 'confirmed', 'ready', 'completed'];
    $a = array_search($from, $flow, true); $b = array_search($to, $flow, true);
    if ($a === false || $from === 'completed' || ($to !== 'cancelled' && ($b === false || $b <= $a))) return false;
    $db->beginTransaction();
    $o = q('SELECT * FROM orders WHERE id=? FOR UPDATE', [$id])->fetch();
    if (!$o || $o['status'] !== $from) { $db->rollBack(); return false; }
    if ($to === 'completed')
        foreach (q('SELECT * FROM order_items WHERE order_id=?', [$id])->fetchAll() as $i)
            q("INSERT INTO sales(product_id,sale_date,qty,price,source) VALUES(?,?,?,?,'order')", [$i['product_id'], date('Y-m-d'), $i['qty'], $i['price']]);
    q('UPDATE orders SET status=? WHERE id=?', [$to, $id]);
    logit("order #$id $to");
    $db->commit();
    return true;
}
function style($s) { return '<style>body,input,button,select{font-family:' . e($s['font']) . ',sans-serif!important}.btn,.card,.form-control,.form-select,input,button{border-radius:' . (int)$s['radius'] . 'px!important}</style>'; }

// Saves a JPG, PNG or WEBP (2 MB max) and returns its path, or '' if rejected
function upload($tmp) {
    if (!$tmp || !is_uploaded_file($tmp) || filesize($tmp) > 2097152) return '';
    // on a host the folder may need write permission (755 or 775) in the file manager
    if (!is_writable(__DIR__ . '/uploads')) go(basename($_SERVER['SCRIPT_NAME']), 'Pictures cannot be saved: the uploads folder is not writable. Give it write permission (755) in the hosting file manager.');
    $i = @getimagesize($tmp);
    $ext = $i ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$i[2]] ?? '') : '';
    if (!$ext) return '';
    $path = 'uploads/' . bin2hex(random_bytes(8)) . ".$ext";
    return move_uploaded_file($tmp, __DIR__ . "/$path") ? $path : '';
}

// black text on light theme colors, white text on dark ones
function ink($hex) { [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x'); return $r * .299 + $g * .587 + $b * .114 > 150 ? '#111111' : '#ffffff'; }
function head($title) {
    $s = q('SELECT * FROM settings WHERE id=1')->fetch();
    $role = $_SESSION['user']['role'] ?? '';
    if ($role === 'admin') $menu = ['dashboard.php' => 'Dashboard', 'shop.php' => 'View shop', 'admin.php' => 'Products', 'admin.php?tab=orders' => 'Orders', 'sales.php' => 'Sales', 'analysis.php' => 'Past years analysis', 'reports.php' => 'Forecast', 'settings.php' => 'Import Excel or CSV', 'theme.php' => 'Theme and logo', 'staff.php' => 'Staff', 'pickup.php' => 'Scan pickup QR', 'privacy.php' => 'Privacy notice'];
    elseif ($role === 'employee') $menu = ['employee.php' => 'My dashboard', 'admin.php?tab=orders' => 'Orders', 'pickup.php' => 'Scan pickup QR', 'admin.php' => 'Products', 'shop.php' => 'View shop', 'privacy.php' => 'Privacy notice'];
    else $menu = ['shop.php' => 'Products', 'shop.php?tab=cart' => 'Cart and checkout (' . array_sum($_SESSION['cart'] ?? []) . ')', 'shop.php?tab=orders' => 'My orders', 'shop.php?tab=profile' => 'My information', 'privacy.php' => 'Privacy notice'];
    $here = basename($_SERVER['SCRIPT_NAME']) . (isset($_GET['tab']) ? '?tab=' . $_GET['tab'] : '');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e("$title - {$s['store_name']}") . '</title>';
    echo '<link href="assets/bootstrap.min.css" rel="stylesheet">';
    $c = $s['color']; $on = ink($c);
    $flip = $on === '#111111' && $s['logo'] === 'logo.svg' ? 'filter:invert(1)' : '';
    echo "<style>.wrap{display:flex;min-height:100vh}aside{width:240px;flex-shrink:0;background:$c;padding:16px}aside a,aside button{display:block;width:100%;text-align:left;color:$on;text-decoration:none;padding:10px 12px;border:0;background:none;border-radius:8px}aside a.on,aside a:hover{background:rgba(128,128,128,.35);color:$on}aside img{object-fit:contain;$flip}main{flex:1;min-width:0;padding:20px}.btn-primary,.btn-primary:hover,.btn-primary:active,.btn-primary:disabled{background:$c;border-color:$c;color:$on}.pic{width:100%;height:150px;object-fit:contain}img,canvas{max-width:100%}#toggle{display:none}@media(max-width:800px){.wrap{display:block}aside{width:100%;padding:10px}#toggle{display:block}#links{display:none}#links.open{display:block}main{padding:12px}table{display:block;overflow-x:auto}main input,main select{max-width:100%}}</style>" . style($s) . "</head><body class=\"bg-light\">";
    echo '<div class="wrap"><aside><a class="fs-5" href="index.php"><img src="' . e($s['logo']) . '" width="34" height="34" alt=""> ' . e($s['store_name']) . '</a>';
    echo '<div style="padding:0 12px 8px;color:' . $on . '">' . (['admin' => 'Owner panel', 'employee' => 'Employee panel'][$role] ?? 'Customer') . '</div>';
    echo '<button type="button" id="toggle" onclick="document.getElementById(\'links\').classList.toggle(\'open\')">☰ Menu</button><div id="links">';
    foreach ($menu as $url => $label) echo '<a class="' . ($url === $here ? 'on' : '') . "\" href=\"$url\">$label</a>";
    echo '<form method="post" action="logout.php">' . token() . '<button>Log out</button></form></div></aside><main>';
    if (!empty($_SESSION['msg'])) { echo '<div class="alert alert-info">' . e($_SESSION['msg']) . '</div>'; unset($_SESSION['msg']); }
}
function foot() { echo '</main></div></body></html>'; }
