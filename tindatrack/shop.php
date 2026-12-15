<?php
require 'config.php';
need('customer', 'admin', 'employee');
$staff = $_SESSION['user']['role'] !== 'customer';
$uid = $_SESSION['user']['id'];
$tab = $_GET['tab'] ?? 'shop';
if ($staff && ($_SERVER['REQUEST_METHOD'] === 'POST' || $tab !== 'shop')) go('shop.php');

if (isset($_POST['add'])) {
    $p = q('SELECT * FROM products WHERE id=? AND available=1 AND archived=0', [(int)$_POST['add']])->fetch();
    if (!$p) go('shop.php', 'That item is out of stock.');
    $_SESSION['cart'][$p['id']] = qty(($_SESSION['cart'][$p['id']] ?? 0) + 1);
    go('shop.php', "{$p['name']} added to cart.");
}
if (isset($_POST['update'])) {
    foreach ((array)($_POST['qty'] ?? []) as $id => $n) {
        if (qty($n) > 0) $_SESSION['cart'][(int)$id] = qty($n); else unset($_SESSION['cart'][(int)$id]);
    }
    go('shop.php?tab=cart', 'Cart updated. The most for one item is 999.');
}
if (isset($_POST['checkout'])) {
    foreach ((array)($_POST['qty'] ?? []) as $id => $n) { if (qty($n) > 0) $_SESSION['cart'][(int)$id] = qty($n); else unset($_SESSION['cart'][(int)$id]); }
    $type = post('type') === 'delivery' ? 'delivery' : 'pickup';
    $addr = post('address');
    if (empty($_SESSION['cart'])) go('shop.php', 'Your cart is empty.');
    if ($type === 'delivery' && $addr === '') go('shop.php?tab=cart', 'Enter a delivery address.');
    $items = [];
    foreach ($_SESSION['cart'] as $id => $n) {
        $p = q('SELECT * FROM products WHERE id=? AND archived=0', [$id])->fetch();
        if (!$p) { unset($_SESSION['cart'][$id]); go('shop.php?tab=cart', 'An item was removed by the store. Check your cart.'); }
        if (!$p['available']) go('shop.php?tab=cart', "{$p['name']} is out of stock.");
        $items[] = [$p['id'], $p['name'], qty($n), $p['price']];
    }
    $db->beginTransaction();
    q('INSERT INTO orders(user_id,type,address) VALUES(?,?,?)', [$uid, $type, $addr]);
    $oid = $db->lastInsertId();
    foreach ($items as $i) q('INSERT INTO order_items(order_id,product_id,name,qty,price) VALUES(?,?,?,?,?)', array_merge([$oid], $i));
    logit("placed order #$oid");
    $db->commit();
    $_SESSION['cart'] = [];
    go('shop.php?tab=orders', 'Order placed. Pay in cash.' . ($type === 'pickup' ? ' Show the QR code below when you pick up your order.' : ''));
}
if (isset($_POST['editorder']) || isset($_POST['cancelorder'])) {
    $oid = (int)($_POST['oid'] ?? 0); $back = 'shop.php?tab=orders';
    $db->beginTransaction();
    $stop = function ($msg) use ($db, $back) { $db->rollBack(); go($back, $msg); };
    $o = q('SELECT * FROM orders WHERE id=? AND user_id=? FOR UPDATE', [$oid, $uid])->fetch();
    if (!$o || $o['status'] !== 'pending') $stop('Only pending orders can be changed.');
    if (isset($_POST['cancelorder'])) q("UPDATE orders SET status='cancelled' WHERE id=?", [$oid]);
    else {
        $type = post('type') === 'delivery' ? 'delivery' : 'pickup';
        if ($type === 'delivery' && post('address') === '') $stop('Enter a delivery address.');
        foreach (q('SELECT * FROM order_items WHERE order_id=?', [$oid])->fetchAll() as $i) {
            $n = qty($_POST['qty'][$i['id']] ?? $i['qty']);
            if ($n < 1) { q('DELETE FROM order_items WHERE id=?', [$i['id']]); continue; }
            if (!q('SELECT id FROM products WHERE id=? AND available=1 AND archived=0', [$i['product_id']])->fetch()) $stop("{$i['name']} is out of stock.");
            q('UPDATE order_items SET qty=? WHERE id=?', [$n, $i['id']]);
        }
        if (!q('SELECT id FROM order_items WHERE order_id=?', [$oid])->fetch()) $stop('To remove everything, use Cancel order.');
        q('UPDATE orders SET type=?,address=? WHERE id=?', [$type, post('address'), $oid]);
    }
    logit((isset($_POST['cancelorder']) ? 'cancelled' : 'edited') . " order #$oid");
    $db->commit();
    go($back, 'Order updated.');
}
if (isset($_POST['profile'])) {
    $pass = $_POST['password'] ?? '';
    if (post('name') === '' || ($pass !== '' && strlen($pass) < 8)) go('shop.php?tab=profile', 'Name is required. A new password needs 8 or more characters.');
    if ($pass !== '' && !password_verify($_POST['current'] ?? '', q('SELECT password FROM users WHERE id=?', [$uid])->fetchColumn()))
        go('shop.php?tab=profile', 'Your current password is wrong. Nothing was changed.');
    q('UPDATE users SET name=?,contact=? WHERE id=?', [post('name'), post('contact'), $uid]);
    if ($pass !== '') q('UPDATE users SET password=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $uid]);
    go('shop.php?tab=profile', 'Profile saved.');
}

// Privacy (RA 10173): agree to the privacy notice (accounts made before it existed)
if (isset($_POST['consent'])) {
    q('UPDATE users SET consent_at=? WHERE id=? AND consent_at IS NULL', [date('Y-m-d H:i:s'), $uid]);
    logit('agreed to the privacy notice');
    go('shop.php?tab=profile', 'Thank you. Your agreement to the privacy notice is saved.');
}
// Right to access / data portability: the customer's own data as a JSON file (no password hash)
if (isset($_POST['mydata'])) {
    $u = q('SELECT name,username,contact,role,consent_at FROM users WHERE id=?', [$uid])->fetch();
    $orders = [];
    foreach (q('SELECT id,type,address,status,created_at FROM orders WHERE user_id=? ORDER BY id', [$uid])->fetchAll() as $o) {
        $o['items'] = q('SELECT name,qty,price FROM order_items WHERE order_id=?', [$o['id']])->fetchAll();
        $orders[] = $o;
    }
    $data = ['store' => q('SELECT store_name FROM settings WHERE id=1')->fetchColumn(), 'exported_at' => date('Y-m-d H:i:s'), 'account' => $u, 'orders' => $orders,
        'activity_log' => q('SELECT created_at,action FROM activity_log WHERE user_id=? ORDER BY id', [$uid])->fetchAll()];
    logit('downloaded own data');
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="my-data-' . preg_replace('/\W/', '', $u['username']) . '.json"');
    exit(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}
// Right to erasure: deletes the account and personal data. Past orders stay for the sales reports,
// but without the customer's name, contact or address (anonymized).
if (isset($_POST['deleteme'])) {
    $back = 'shop.php?tab=profile';
    $u = q('SELECT * FROM users WHERE id=?', [$uid])->fetch();
    if (!password_verify($_POST['current'] ?? '', $u['password'])) go($back, 'Your current password is wrong. Your account was not deleted.');
    if (q("SELECT id FROM orders WHERE user_id=? AND status IN ('pending','confirmed','ready')", [$uid])->fetch())
        go($back, 'You still have open orders. Cancel pending orders on My orders, or wait until the store completes them, then delete your account.');
    $db->beginTransaction();
    q("UPDATE orders SET user_id=NULL,address='' WHERE user_id=?", [$uid]);
    q('UPDATE activity_log SET user_id=NULL WHERE user_id=?', [$uid]);
    q("UPDATE activity_log SET action='registered customer account (deleted)' WHERE user_id IS NULL AND action=?", ["registered customer account {$u['username']}"]);
    q('DELETE FROM login_attempts WHERE username=?', [mb_substr(strtolower($u['username']), 0, 50)]);
    q("DELETE FROM users WHERE id=? AND role='customer'", [$uid]);
    q('INSERT INTO activity_log(user_id,action) VALUES(NULL,?)', ['a customer deleted their account (orders kept without personal data)']);
    $db->commit();
    $_SESSION = [];
    session_regenerate_id(true);
    go('login.php', 'Your account and personal data are deleted. Your past orders are kept without your name for the store sales records.');
}

head('Shop');
if ($tab === 'cart') {
    echo '<h4>Cart</h4><form method="post">' . token() . '<table class="table"><tr><th>Item<th>Quantity (0 removes)<th>Amount</tr>';
    $total = 0;
    foreach ($_SESSION['cart'] as $id => $n) {
        $p = q('SELECT * FROM products WHERE id=? AND archived=0', [$id])->fetch();
        if (!$p) { unset($_SESSION['cart'][$id]); continue; }
        $total += $n * $p['price'];
        echo '<tr><td>' . e($p['name']) . "<td><input type=\"number\" min=\"0\" max=\"999\" name=\"qty[$id]\" value=\"$n\"><td>" . peso($n * $p['price']);
    }
    echo '</table><button class="btn btn-secondary" name="update" value="1">Update cart</button><p class="fs-5 mt-3">Total: ' . peso($total) . ' (cash)</p>';
    echo '<select class="form-select mb-2" name="type"><option value="pickup">Pickup</option><option value="delivery">Delivery</option></select><input class="form-control mb-2" name="address" placeholder="Address (delivery only)"><button class="btn btn-primary" name="checkout" value="1">Place order</button></form>';
} elseif ($tab === 'orders') {
    echo '<h4>My orders</h4>';
    $label = ['pending' => 'Pending', 'confirmed' => 'Accepted', 'ready' => 'Ready', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    foreach (q('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC', [$uid])->fetchAll() as $o) {
        $edit = $o['status'] === 'pending'; $total = 0; $off = $edit ? '' : ' disabled';
        echo '<form method="post" class="card p-3 mb-3">' . token() . "<input type=\"hidden\" name=\"oid\" value=\"{$o['id']}\"><b>Order #{$o['id']} - {$label[$o['status']]}</b><small>{$o['created_at']}</small>";
        foreach (q('SELECT * FROM order_items WHERE order_id=?', [$o['id']]) as $i) {
            $total += $i['qty'] * $i['price'];
            echo '<label class="d-flex gap-2 my-1">' . e($i['name']) . " <input type=\"number\" min=\"0\" max=\"999\" name=\"qty[{$i['id']}]\" value=\"{$i['qty']}\"$off> " . peso($i['price']) . ' each</label>';
        }
        if ($o['type'] === 'pickup' && in_array($o['status'], ['pending', 'confirmed', 'ready'], true)) {
            $pc = pickup_code($o['id']);
            echo '<div class="d-flex flex-wrap align-items-center gap-3 my-2"><div class="qr bg-white p-2 border" data-code="' . e($pc) . '" style="width:180px"></div><div><b>Pickup QR code</b><br>Show this at the store when you pick up.<br>Code: <code class="fs-6">' . e($pc) . '</code></div></div>';
        }
        echo "<select class=\"form-select my-1\" name=\"type\"$off><option value=\"pickup\">Pickup</option><option value=\"delivery\"" . ($o['type'] === 'delivery' ? ' selected' : '') . '>Delivery</option></select><input class="form-control my-1" name="address" placeholder="Delivery address" value="' . e($o['address']) . "\"$off><p>Total: " . peso($total) . '</p>';
        if ($edit) echo '<div><button class="btn btn-primary btn-sm" name="editorder" value="1">Save changes</button> <button class="btn btn-outline-danger btn-sm" name="cancelorder" value="1">Cancel order</button></div>';
        echo '</form>';
    }
    // draws each pickup QR code with assets/qrcode.js (works without internet)
    echo '<script src="assets/qrcode.js"></script><script>document.querySelectorAll(".qr").forEach(function (d) { var q = qrcode(0, "M"); q.addData(d.dataset.code); q.make(); d.innerHTML = q.createSvgTag({cellSize: 4, margin: 2, scalable: true}); });</script>';
} elseif ($tab === 'profile') {
    $u = q('SELECT * FROM users WHERE id=?', [$uid])->fetch();
    echo '<h4>Profile</h4><form method="post">' . token() . '<input class="form-control mb-2" name="name" value="' . e($u['name']) . '" required><input class="form-control mb-2" name="contact" value="' . e($u['contact']) . '" placeholder="Contact number"><input class="form-control mb-2" type="password" name="password" placeholder="New password (leave blank to keep)"><input class="form-control mb-2" type="password" name="current" placeholder="Current password (needed only to change the password)"><button class="btn btn-primary" name="profile" value="1">Save profile</button></form>';
    echo '<h5 class="mt-4">Your privacy</h5><p>How the store uses your information is in the <a href="privacy.php">privacy notice</a>. ';
    if ($u['consent_at']) echo 'You agreed to it on ' . e(date('F j, Y g:i A', strtotime($u['consent_at']))) . '.</p>';
    else echo 'Your account was made before the privacy notice, so no agreement is saved yet.</p><form method="post" class="mb-3">' . token() . '<button class="btn btn-outline-secondary btn-sm" name="consent" value="1">I have read and agree to the privacy notice</button></form>';
    echo '<form method="post" class="mb-3">' . token() . '<button class="btn btn-outline-secondary" name="mydata" value="1">Download my data (JSON)</button> <small class="text-muted">Your profile, orders and activity, in one file.</small></form>';
    echo '<div class="card p-3 border-danger" style="max-width:520px"><h6 class="text-danger">Delete my account</h6><p class="mb-2">This removes your name, username, contact number and password for good. Your past orders stay in the store sales records without your name or address. Open orders must be finished or cancelled first.</p>';
    echo '<form method="post" onsubmit="return confirm(\'Delete your account for good? This cannot be undone.\')">' . token() . '<input class="form-control mb-2" type="password" name="current" placeholder="Current password" required><button class="btn btn-danger" name="deleteme" value="1">Delete my account</button></form></div>';
} else {
    $s = trim((string)($_GET['s'] ?? '')); $c = (string)($_GET['c'] ?? '');
    echo '<form class="d-flex gap-2 mb-3"><input class="form-control" name="s" value="' . e($s) . '" placeholder="Search products"><select class="form-select" name="c"><option value="">All categories</option>';
    foreach (q('SELECT DISTINCT category FROM products WHERE archived=0 ORDER BY category') as $r) echo '<option' . ($r['category'] === $c ? ' selected' : '') . '>' . e($r['category']) . '</option>';
    echo '</select><button class="btn btn-primary">Search</button></form><div class="row g-3">';
    foreach (q("SELECT * FROM products WHERE archived=0 AND name LIKE ? AND (?='' OR category=?) ORDER BY name", ["%$s%", $c, $c]) as $p) {
        $ok = $p['available'];
        echo '<div class="col-6 col-md-3"><div class="card h-100 p-2">' . ($p['image'] ? '<img class="pic" src="' . e($p['image']) . '" alt="">' : '') . '<b>' . e($p['name']) . '</b>' . peso($p['price']) . '<small>' . e("{$p['sku']} | {$p['category']} | Quality: {$p['quality']}") . '<br>' . ($ok ? 'In stock' : 'Out of stock') . '</small><form method="post" class="mt-auto">' . token() . "<button class=\"btn btn-primary btn-sm\" name=\"add\" value=\"{$p['id']}\"" . ($ok && !$staff ? '' : ' disabled') . '>Add to cart</button></form></div></div>';
    }
    echo '</div>';
}
foot();
