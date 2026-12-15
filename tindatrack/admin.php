<?php
require 'config.php';
need('admin', 'employee');

if (isset($_POST['save'])) {
    $id = (int)post('id'); $sku = strtoupper(post('sku')); $name = post('name'); $price = post('price');
    if ($sku === '' || $name === '' || !is_numeric($price) || $price < 0) go('admin.php', 'Fill in stock number, name, price.');
    if (q('SELECT id FROM products WHERE sku=? AND id<>?', [$sku, $id])->fetch()) go('admin.php', 'That stock number is already used.');
    $img = '';
    if (!empty($_FILES['image']['name'])) {
        $img = upload($_FILES['image']['tmp_name']);
        if (!$img) go('admin.php', 'Image must be JPG, PNG or WEBP, 2 MB or less.');
    }
    $v = [$sku, $name, post('category') ?: 'General', $price, post('quality'), isset($_POST['available']) ? 1 : 0];
    if ($id) {
        q('UPDATE products SET sku=?,name=?,category=?,price=?,quality=?,available=? WHERE id=?', array_merge($v, [$id]));
        if ($img) q('UPDATE products SET image=? WHERE id=?', [$img, $id]);
    } else q('INSERT INTO products(sku,name,category,price,quality,available,image) VALUES(?,?,?,?,?,?,?)', array_merge($v, [$img]));
    logit("saved product $sku");
    go('admin.php', 'Product saved.');
}
// Archive hides a product from the shop and the forecast. Its sales history is kept.
if (isset($_POST['archive']) || isset($_POST['restore'])) {
    need('admin');
    $id = (int)($_POST['archive'] ?? $_POST['restore']); $off = isset($_POST['archive']) ? 1 : 0;
    q('UPDATE products SET archived=? WHERE id=?', [$off, $id]);
    logit(($off ? 'archived' : 'restored') . " product id $id");
    go('admin.php', $off ? 'Product archived. Its sales history is kept.' : 'Product restored.');
}
if (isset($_POST['order'])) {
    $id = (int)$_POST['order']; $from = post('from');
    $next = ['pending' => 'confirmed', 'confirmed' => 'ready', 'ready' => 'completed'];
    $to = isset($_POST['cancel']) ? 'cancelled' : ($next[$from] ?? '');
    if (!set_status($id, $from, $to)) go('admin.php?tab=orders', 'This order was already updated.');
    go("admin.php?tab=orders&status=$to", "Order #$id is now $to.");
}

head('Owner');
if (($_GET['tab'] ?? '') === 'orders') {
    $tabs = ['pending' => 'Pending', 'confirmed' => 'Accepted', 'ready' => 'Ready', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    $status = isset($tabs[$_GET['status'] ?? '']) ? $_GET['status'] : 'pending';
    $count = q('SELECT status,COUNT(*) FROM orders GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
    echo '<h4>Customer orders</h4><ul class="nav nav-tabs mb-3">';
    foreach ($tabs as $k => $label) echo '<li class="nav-item"><a class="nav-link' . ($k === $status ? ' active' : '') . "\" href=\"admin.php?tab=orders&status=$k\">$label (" . ($count[$k] ?? 0) . ')</a></li>';
    echo '</ul>';
    $action = ['pending' => 'Accept order', 'confirmed' => 'Mark ready', 'ready' => 'Complete order'];
    foreach (q("SELECT o.*,COALESCE(u.name,'Deleted customer') name,COALESCE(u.contact,'') contact,GROUP_CONCAT(CONCAT(i.name,' x',i.qty) SEPARATOR ', ') items,SUM(i.qty*i.price) total FROM orders o LEFT JOIN users u ON u.id=o.user_id JOIN order_items i ON i.order_id=o.id WHERE o.status=? GROUP BY o.id ORDER BY o.id DESC", [$status]) as $o) {
        echo "<div class=\"card p-3 mb-2\"><b>Order #{$o['id']} - " . e("{$o['name']} {$o['contact']}") . '</b>' . e($o['items']) . '<br>' . e("{$o['type']} {$o['address']}") . ' | ' . peso($o['total']);
        if (isset($action[$status]))
            echo '<form method="post" class="mt-2">' . token() . "<input type=\"hidden\" name=\"order\" value=\"{$o['id']}\"><input type=\"hidden\" name=\"from\" value=\"$status\"><button class=\"btn btn-primary btn-sm\">{$action[$status]}</button> <button class=\"btn btn-outline-danger btn-sm\" name=\"cancel\" value=\"1\">Cancel order</button></form>";
        echo '</div>';
    }
    if (empty($count[$status])) echo '<p>No orders here.</p>';
} else {
    $p = q('SELECT * FROM products WHERE id=?', [(int)($_GET['edit'] ?? 0)])->fetch() ?: ['id' => 0, 'sku' => '', 'name' => '', 'category' => '', 'price' => '', 'quality' => 'Brand new', 'available' => 1];
    echo '<h4>' . ($p['id'] ? 'Edit' : 'Add') . ' product</h4><form method="post" enctype="multipart/form-data" class="row g-2 mb-4">' . token() . "<input type=\"hidden\" name=\"id\" value=\"{$p['id']}\">";
    foreach (['sku' => 'Stock number', 'name' => 'Item name', 'category' => 'Category', 'price' => 'Price', 'quality' => 'Quality'] as $k => $label)
        echo "<label class=\"col-md-4\">$label<input class=\"form-control\" name=\"$k\" value=\"" . e($p[$k]) . '"></label>';
    echo '<label class="col-md-8">Item image<input class="form-control" type="file" name="image" accept="image/*"></label><label class="col-md-4"><input type="checkbox" name="available"' . ($p['available'] ? ' checked' : '') . '> Available to customers</label><div><button class="btn btn-primary" name="save" value="1">Save product</button> <a href="admin.php">Clear</a></div></form>';
    echo '<div class="table-responsive"><table class="table align-middle"><tr><th>Image<th>Stock no.<th>Item<th>Quality<th>Price<th>Customer sees<th></tr>';
    $all = q('SELECT * FROM products ORDER BY sku')->fetchAll();
    foreach ([0, 1] as $arch) {
        $list = array_filter($all, fn($x) => (int)$x['archived'] === $arch);
        if ($arch) {
            if (!$list) break;
            echo '<h5 class="mt-4">Archived products</h5><p class="text-muted">Hidden from the shop and the forecast. Their sales history is kept.</p>';
        }
        echo '<div class="table-responsive"><table class="table align-middle"><tr><th>Image<th>Stock no.<th>Item<th>Quality<th>Price<th>Customer sees<th></tr>';
        foreach ($list as $x) {
            echo '<tr><td>' . ($x['image'] ? '<img src="' . e($x['image']) . '" width="60" alt="">' : '') . '<td>' . e($x['sku']) . '<td>' . e($x['name']) . '<td>' . e($x['quality']) . '<td>' . peso($x['price']) . "<td>" . ($arch ? 'Archived' : ($x['available'] ? 'In stock' : 'Out of stock')) . "<td><a href=\"admin.php?edit={$x['id']}\">Edit</a>";
            if ($_SESSION['user']['role'] === 'admin')
                echo $arch
                    ? '<form method="post" class="d-inline">' . token() . " <button class=\"btn btn-link\" name=\"restore\" value=\"{$x['id']}\">Restore</button></form>"
                    : '<form method="post" class="d-inline" onsubmit="return confirm(\'Archive this product? It is hidden from the shop. Its sales history is kept.\')">' . token() . " <button class=\"btn btn-link text-danger\" name=\"archive\" value=\"{$x['id']}\">Archive</button></form>";
        }
        echo '</table></div>';
    }
}
foot();
