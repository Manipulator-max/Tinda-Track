<?php
require 'config.php';
$as = in_array($_GET['as'] ?? '', ['admin', 'employee'], true) ? $_GET['as'] : 'customer';
if (isset($_SESSION['user'])) go('index.php', $_SESSION['user']['role'] === $as ? '' : 'You are already logged in. Log out first to use another account.');
$titles = ['admin' => 'Owner log in', 'employee' => 'Employee log in', 'customer' => 'Customer log in'];
$user = post('username');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Rate limit: 5 failed log ins in 10 minutes for the same username and computer (IP address)
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $key = mb_substr(strtolower($user), 0, 50);
    $fails = (int)q('SELECT COUNT(*) FROM login_attempts WHERE username=? AND ip=? AND created_at>NOW()-INTERVAL 10 MINUTE', [$key, $ip])->fetchColumn();
    $u = q('SELECT * FROM users WHERE username=?', [$user])->fetch();
    if ($fails >= 5) $_SESSION['msg'] = 'Too many failed log ins. Wait 10 minutes and try again.';
    elseif ($u && $u['role'] === $as && password_verify($_POST['password'] ?? '', $u['password'])) {
        q('DELETE FROM login_attempts WHERE username=? AND ip=?', [$key, $ip]);
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $u['id'], 'role' => $u['role']];
        $_SESSION['cart'] = [];
        logit('logged in');
        go('index.php');
    } else {
        q('INSERT INTO login_attempts(username,ip) VALUES(?,?)', [$key, $ip]);
        q('DELETE FROM login_attempts WHERE created_at<NOW()-INTERVAL 1 DAY');
        $_SESSION['msg'] = 'Wrong username or password for this log in page.';
    }
}
require 'layout_auth.php';
authTop($titles[$as]);
?>
<form method="post"><?= token() ?>
<label>Username<input name="username" value="<?= e($user) ?>" required></label>
<label>Password<input name="password" type="password" required></label>
<button>Log in</button>
</form>
<?php if ($as === 'customer'): ?><p>No account yet? <a href="register.php">Register</a></p>
<?php else: ?><p>Staff accounts are made by the store owner on the Staff page.</p>
<?php endif; ?>
<p><a href="login.php">Customer</a> | <a href="login.php?as=employee">Employee</a> | <a href="login.php?as=admin">Owner</a> | <a href="privacy.php">Privacy notice</a></p>
<?php authBottom();
