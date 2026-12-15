<?php
require 'config.php';
need('admin'); // owner only
$me = (int)$_SESSION['user']['id'];

if (isset($_POST['save'])) {
    $id = (int)post('id'); $name = post('name'); $user = post('username'); $pass = $_POST['password'] ?? '';
    $role = post('role') === 'admin' ? 'admin' : 'employee';
    $back = $id ? "staff.php?edit=$id" : 'staff.php';
    if ($name === '' || !preg_match('/^\w{3,30}$/', $user)) go($back, 'Enter a name and a username of 3 to 30 letters or numbers.');
    if ((!$id || $pass !== '') && strlen($pass) < 8) go($back, 'The password needs 8 or more characters.');
    if (q('SELECT id FROM users WHERE username=? AND id<>?', [$user, $id])->fetch()) go($back, 'That username is taken.');
    if ($id === $me) $role = 'admin'; // you cannot remove your own owner role
    if ($id) {
        q("UPDATE users SET name=?,username=?,contact=?,role=? WHERE id=? AND role<>'customer'", [$name, $user, post('contact'), $role, $id]);
        if ($pass !== '') q("UPDATE users SET password=? WHERE id=? AND role<>'customer'", [password_hash($pass, PASSWORD_DEFAULT), $id]);
    } else {
        q('INSERT INTO users(name,username,contact,role,password) VALUES(?,?,?,?,?)', [$name, $user, post('contact'), $role, password_hash($pass, PASSWORD_DEFAULT)]);
    }
    logit("saved staff account $user ($role)");
    go('staff.php', 'Account saved.');
}
if (isset($_POST['delete'])) {
    $id = (int)$_POST['delete'];
    if ($id === $me) go('staff.php', 'You cannot delete your own account.');
    q("DELETE FROM users WHERE id=? AND role<>'customer'", [$id]);
    logit("deleted staff account id $id");
    go('staff.php', 'Account deleted.');
}

$u = q("SELECT * FROM users WHERE id=? AND role<>'customer'", [(int)($_GET['edit'] ?? 0)])->fetch()
    ?: ['id' => 0, 'name' => '', 'username' => '', 'contact' => '', 'role' => 'employee'];
head('Staff');
?>
<h4><?= $u['id'] ? 'Edit' : 'Register' ?> owner or employee</h4>
<form method="post" class="row g-2 mb-4"><?= token() ?>
<input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
<label class="col-md-4">Full name<input class="form-control" name="name" value="<?= e($u['name']) ?>" required></label>
<label class="col-md-4">Username<input class="form-control" name="username" value="<?= e($u['username']) ?>" required></label>
<label class="col-md-4">Contact number<input class="form-control" name="contact" value="<?= e($u['contact']) ?>"></label>
<label class="col-md-4">Role<select class="form-select" name="role">
<option value="employee">Employee</option>
<option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Owner</option>
</select></label>
<label class="col-md-8">Password <?= $u['id'] ? '(leave blank to keep)' : '(8 or more characters)' ?><input class="form-control" type="password" name="password"></label>
<div><button class="btn btn-primary" name="save" value="1">Save account</button> <a href="staff.php">Clear</a></div>
</form>
<table class="table"><tr><th>Name<th>Username<th>Contact<th>Role<th></tr>
<?php foreach (q("SELECT * FROM users WHERE role<>'customer' ORDER BY role,name") as $x): ?>
<tr><td><?= e($x['name']) ?><td><?= e($x['username']) ?><td><?= e($x['contact']) ?><td><?= $x['role'] === 'admin' ? 'Owner' : 'Employee' ?>
<td><a href="staff.php?edit=<?= (int)$x['id'] ?>">Edit</a>
<?php if ((int)$x['id'] !== $me): ?>
<form method="post" class="d-inline" onsubmit="return confirm('Delete this account?')"><?= token() ?><button class="btn btn-link text-danger" name="delete" value="<?= (int)$x['id'] ?>">Delete</button></form>
<?php endif; ?>
<?php endforeach; ?>
</table>
<?php foot();
