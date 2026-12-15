<?php
require 'config.php';
// One-time owner setup. It only works while the database has no owner account.
if (q("SELECT id FROM users WHERE role='admin'")->fetch()) go('login.php?as=admin');
$name = post('name'); $contact = post('contact'); $user = post('username');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = $_POST['password'] ?? '';
    if ($name === '' || !preg_match('/^\w{3,30}$/', $user)) $error = 'Enter your name and a username of 3 to 30 letters or numbers.';
    elseif (strlen($pass) < 8) $error = 'The password needs 8 or more characters.';
    elseif ($pass !== ($_POST['confirm'] ?? '')) $error = 'The two passwords do not match.';
    elseif (q('SELECT id FROM users WHERE username=?', [$user])->fetch()) $error = 'That username is taken.';
    else {
        $db->beginTransaction();
        // check again inside the transaction, so two people cannot both become the first owner
        if (q("SELECT id FROM users WHERE role='admin' FOR UPDATE")->fetch()) { $db->rollBack(); go('login.php?as=admin'); }
        q("INSERT INTO users(name,username,password,contact,role) VALUES(?,?,?,?,'admin')", [$name, $user, password_hash($pass, PASSWORD_DEFAULT), $contact]);
        q('INSERT INTO activity_log(user_id,action) VALUES(?,?)', [$db->lastInsertId(), "created the first owner account $user"]);
        $db->commit();
        go('login.php?as=admin', 'Owner account created. Log in to start.');
    }
    $_SESSION['msg'] = $error;
}
require 'layout_auth.php';
authTop('Set up the owner account');
?>
<p>This page shows only once, before the store has an owner. Make the owner account now. Add employees later on the Staff page.</p>
<form method="post"><?= token() ?>
<label>Full name<input name="name" value="<?= e($name) ?>" required></label>
<label>Contact number<input name="contact" value="<?= e($contact) ?>"></label>
<label>Username<input name="username" value="<?= e($user) ?>" required></label>
<label>Password (8 or more characters)<input name="password" type="password" required minlength="8"></label>
<label>Type the password again<input name="confirm" type="password" required minlength="8"></label>
<button>Create owner account</button>
</form>
<?php authBottom();
