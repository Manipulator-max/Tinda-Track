<?php
require 'config.php';
// Customers only. Owner and employee accounts are made by the owner on the Staff page.
if (isset($_SESSION['user'])) go('index.php');
$name = post('name'); $contact = post('contact'); $user = post('username');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = $_POST['password'] ?? '';
    if ($name === '' || !preg_match('/^\w{3,30}$/', $user)) $error = 'Enter your name and a username of 3 to 30 letters or numbers.';
    elseif (strlen($pass) < 8) $error = 'The password needs 8 or more characters.';
    elseif ($pass !== ($_POST['confirm'] ?? '')) $error = 'The two passwords do not match.';
    elseif (q('SELECT id FROM users WHERE username=?', [$user])->fetch()) $error = 'That username is taken.';
    elseif (!isset($_POST['consent'])) $error = 'Please read the privacy notice and tick the box to agree.';
    else {
        // consent_at: when the customer agreed to the privacy notice (Data Privacy Act of 2012, RA 10173)
        q("INSERT INTO users(name,username,password,contact,role,consent_at) VALUES(?,?,?,?,'customer',?)", [$name, $user, password_hash($pass, PASSWORD_DEFAULT), $contact, date('Y-m-d H:i:s')]);
        logit("registered customer account $user");
        go('login.php', 'Account created. You can log in now.');
    }
    $_SESSION['msg'] = $error;
}
require 'layout_auth.php';
authTop('Customer register');
?>
<form method="post"><?= token() ?>
<label>Full name<input name="name" value="<?= e($name) ?>" required></label>
<label>Contact number<input name="contact" value="<?= e($contact) ?>"></label>
<label>Username<input name="username" value="<?= e($user) ?>" required></label>
<label>Password (8 or more characters)<input name="password" type="password" required minlength="8"></label>
<label>Type the password again<input name="confirm" type="password" required minlength="8"></label>
<label class="check"><input type="checkbox" name="consent" value="1" required> <span>I have read the <a href="privacy.php" target="_blank">privacy notice</a> and agree that the store keeps and uses my information to process my orders.</span></label>
<button>Create account</button>
</form>
<p>Already registered? <a href="login.php">Log in</a></p>
<?php authBottom();
