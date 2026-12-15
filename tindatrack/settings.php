<?php
require 'config.php';
need('admin');

require 'xlsx.php';

// one-time upgrade: remember which import each sales row came from, so the last import can be removed
q('CREATE TABLE IF NOT EXISTS imports(id INT AUTO_INCREMENT PRIMARY KEY,kind VARCHAR(20) NOT NULL,row_count INT NOT NULL,user_id INT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
if (!q("SHOW COLUMNS FROM sales LIKE 'import_id'")->fetch()) q('ALTER TABLE sales ADD import_id INT NULL, ADD INDEX(import_id)');
if (!q("SHOW COLUMNS FROM imports LIKE 'filename'")->fetch()) q("ALTER TABLE imports ADD filename VARCHAR(150) NOT NULL DEFAULT '', ADD content MEDIUMTEXT NULL");
// remembers the file name and its rows, so the file can be viewed later
function record($kind, $rows) {
    global $db;
    q('INSERT INTO imports(kind,row_count,user_id,filename,content) VALUES(?,?,?,?,?)', [$kind, count($rows), $_SESSION['user']['id'], mb_substr($_FILES['csv']['name'], 0, 150), json_encode(array_values($rows), JSON_INVALID_UTF8_SUBSTITUTE)]);
    return $db->lastInsertId();
}
// reads an uploaded .csv or .xlsx file
function readCsv($need) {
    $tmp = $_FILES['csv']['tmp_name'] ?? '';
    if (!$tmp) go('settings.php', 'Choose an Excel or CSV file.');
    $ext = strtolower(pathinfo($_FILES['csv']['name'], PATHINFO_EXTENSION));
    if ($ext === 'xlsx') $all = readXlsx($tmp);
    elseif ($ext === 'csv') {
        $all = []; $f = fopen($tmp, 'r');
        while (($r = fgetcsv($f, 0, ',', '"', '\\')) !== false) $all[] = $r;
    } else go('settings.php', 'Use an .xlsx or .csv file. Save old .xls files as .xlsx first.');
    $h = array_map(fn($x) => strtolower(trim((string)$x, " \t\xEF\xBB\xBF\"")), array_shift($all) ?: []);
    if (array_diff($need, $h)) go('settings.php', 'The first row needs these columns: ' . implode(', ', $need));
    $rows = [];
    foreach ($all as $k => $r) {
        if (trim(implode('', $r)) === '') continue;
        $row = array_combine($h, array_map(fn($x) => trim((string)$x), array_slice(array_pad($r, count($h), ''), 0, count($h))));
        // Excel stores a date as a day number
        if ($ext === 'xlsx' && isset($row['date']) && is_numeric($row['date'])) $row['date'] = gmdate('Y-m-d', (int)(($row['date'] - 25569) * 86400));
        $rows[$k + 2] = $row;
    }
    return $rows;
}
function fail($line) { global $db; $db->rollBack(); go('settings.php', "Check row $line. Nothing was imported."); }
function whole($v) { return ctype_digit($v); }

if (isset($_POST['goods'])) {
    // a "stock" column from an older file is ignored: the system does not track stock
    $rows = readCsv(['stock_no', 'name', 'price']);
    $db->beginTransaction();
    foreach ($rows as $line => $r) {
        $sku = strtoupper($r['stock_no']);
        if ($sku === '' || $r['name'] === '' || !is_numeric($r['price']) || $r['price'] < 0) fail($line);
        $old = q('SELECT * FROM products WHERE sku=?', [$sku])->fetch();
        $cat = ($r['category'] ?? '') ?: ($old['category'] ?? 'General');
        $qual = ($r['quality'] ?? '') ?: ($old['quality'] ?? 'Brand new');
        $v = [$r['name'], $cat, $r['price'], $qual, $sku];
        q($old ? 'UPDATE products SET name=?,category=?,price=?,quality=? WHERE sku=?' : 'INSERT INTO products(name,category,price,quality,sku) VALUES(?,?,?,?,?)', $v);
    }
    q("DELETE FROM imports WHERE id=? AND kind='goods'", [(int)post('replace')]);
    record('goods', $rows);
    logit(count($rows) . ' products imported');
    $db->commit();
    go('settings.php', count($rows) . ' products imported.');
}
if (isset($_POST['sales'])) {
    $rows = readCsv(['date', 'stock_no', 'qty']);
    $db->beginTransaction();
    $out = []; $mos = [];
    foreach ($rows as $line => $r) {
        $p = q('SELECT id,price FROM products WHERE sku=?', [strtoupper($r['stock_no'])])->fetch();
        // accepts 2025-06-15 or 6/15/2025
        if (preg_match('#^(\d{4})-(\d\d?)-(\d\d?)$#', $r['date'], $a)) [, $y, $mo, $d] = $a;
        elseif (preg_match('#^(\d\d?)/(\d\d?)/(\d{4})$#', $r['date'], $a)) [, $mo, $d, $y] = $a;
        else fail($line);
        $price = ($r['price'] ?? '') !== '' ? $r['price'] : ($p['price'] ?? '');
        if (!$p || !checkdate((int)$mo, (int)$d, (int)$y) || !whole($r['qty']) || !is_numeric($price) || $price < 0) fail($line);
        $date = sprintf('%04d-%02d-%02d', $y, $mo, $d);
        if ($date > date('Y-m-d')) fail($line);
        $out[] = [$p['id'], $date, $r['qty'], $price];
        $mos[substr($date, 0, 7)] = true;
    }
    if (!$out) { $db->rollBack(); go('settings.php', 'No sales rows found in that file.'); }
    if ((int)post('replace')) q('DELETE FROM sales WHERE import_id=?', [(int)post('replace')]);
    // re-importing a month replaces its earlier imported rows (real orders are kept)
    foreach (array_keys($mos) as $mo) q("DELETE FROM sales WHERE source='import' AND DATE_FORMAT(sale_date,'%Y-%m')=?", [$mo]);
    q('DELETE FROM imports WHERE id NOT IN (SELECT import_id FROM sales WHERE import_id IS NOT NULL) AND kind=\'sales\'');
    $iid = record('sales', $rows);
    foreach ($out as $o) q("INSERT INTO sales(product_id,sale_date,qty,price,source,import_id) VALUES(?,?,?,?,'import',?)", array_merge($o, [$iid]));
    logit(count($out) . ' sales rows imported');
    $db->commit();
    go('settings.php', count($out) . ' sales rows imported.');
}
if (isset($_POST['undo_sales'])) {
    $last = q("SELECT id FROM imports WHERE kind='sales' ORDER BY id DESC LIMIT 1")->fetch();
    if (!$last) go('settings.php', 'There is no import to remove. Use "Remove all imported sales" for older imports.');
    $db->beginTransaction();
    $n = q('DELETE FROM sales WHERE import_id=?', [$last['id']])->rowCount();
    q('DELETE FROM imports WHERE id=?', [$last['id']]);
    logit("removed last sales import #{$last['id']} ($n rows)");
    $db->commit();
    go('settings.php', "Last sales import removed ($n rows).");
}
if (isset($_POST['clear_sales'])) {
    $db->beginTransaction();
    $n = q("DELETE FROM sales WHERE source='import'")->rowCount();
    q("DELETE FROM imports WHERE kind='sales'");
    logit("removed all imported sales ($n rows)");
    $db->commit();
    go('settings.php', "All imported sales removed ($n rows). Customer orders were kept.");
}
if (isset($_POST['remove_import'])) {
    $id = (int)$_POST['remove_import'];
    $db->beginTransaction();
    $n = q('DELETE FROM sales WHERE import_id=?', [$id])->rowCount();
    q('DELETE FROM imports WHERE id=?', [$id]);
    logit("removed import #$id ($n sales rows)");
    $db->commit();
    go('settings.php', "File removed from the list ($n sales rows deleted).");
}
if (isset($_POST['images'])) {
    $n = 0; $skip = [];
    foreach ($_FILES['pics']['name'] ?? [] as $i => $file) {
        $p = q('SELECT id FROM products WHERE sku=?', [strtoupper(pathinfo($file, PATHINFO_FILENAME))])->fetch();
        $path = $p ? upload($_FILES['pics']['tmp_name'][$i]) : '';
        if ($path) { q('UPDATE products SET image=? WHERE id=?', [$path, $p['id']]); $n++; } else $skip[] = $file;
    }
    logit("$n item images imported");
    go('settings.php', "$n images imported." . ($skip ? ' Skipped: ' . implode(', ', $skip) : ''));
}
if (isset($_POST['password'])) {
    if (!password_verify($_POST['current'] ?? '', q('SELECT password FROM users WHERE id=?', [$_SESSION['user']['id']])->fetchColumn()))
        go('settings.php', 'Your current password is wrong. The password was not changed.');
    if (strlen($_POST['password']) < 8) go('settings.php', 'Use 8 or more characters.');
    q('UPDATE users SET password=? WHERE id=?', [password_hash($_POST['password'], PASSWORD_DEFAULT), $_SESSION['user']['id']]);
    logit('changed own password');
    go('settings.php', 'Password changed.');
}

head('Import Excel or CSV');
if (isset($_GET['view'])) {
    $f = q('SELECT * FROM imports WHERE id=?', [(int)$_GET['view']])->fetch();
    $rows = json_decode($f['content'] ?? '', true) ?: [];
    echo '<p><a href="settings.php">Back to imports</a></p><h5>' . e($f['filename'] ?? '') . '</h5>';
    if (!$rows) echo '<p>No saved contents for this file.</p>';
    else {
        echo '<table class="table table-sm"><tr><th>' . implode('<th>', array_map('e', array_keys($rows[0]))) . '</tr>';
        foreach ($rows as $r) echo '<tr><td>' . implode('<td>', array_map('e', $r)) . '</tr>';
        echo '</table>';
    }
    foot(); exit;
}
function form($title, $fields, $action) {
    echo "<form method=\"post\" enctype=\"multipart/form-data\" class=\"card p-3 mb-3\">" . token() . "<h5>$title</h5>$fields<div><button class=\"btn btn-primary mt-2\" name=\"$action\" value=\"1\">Save</button></div></form>";
}
form('1. Import goods (Excel or CSV)', '<small>stock_no,name,category,price,quality</small><input class="form-control" type="file" name="csv" accept=".csv,.xlsx" required>', 'goods');
form('2. Import past sales (Excel or CSV)', '<small>date,stock_no,qty,price (import goods first)</small><input class="form-control" type="file" name="csv" accept=".csv,.xlsx" required>', 'sales');
$lastImp = q("SELECT i.*,u.username FROM imports i LEFT JOIN users u ON u.id=i.user_id WHERE i.kind='sales' ORDER BY i.id DESC LIMIT 1")->fetch();
$impRows = (int)q("SELECT COUNT(*) FROM sales WHERE source='import'")->fetchColumn();
echo '<div class="card p-3 mb-3"><h5>Remove imported sales</h5><p class="mb-2"><small>Imported sales rows now: ' . $impRows . '. ' . ($lastImp ? 'Last import: ' . (int)$lastImp['row_count'] . ' rows on ' . e($lastImp['created_at']) . ' by ' . e($lastImp['username'] ?? '?') . '.' : 'No tracked import yet.') . ' Customer orders are never removed. The forecast changes after you remove sales.</small></p><div class="d-flex flex-wrap gap-2">'
    . '<form method="post" onsubmit="return confirm(\'Remove the rows from the last sales import?\')">' . token() . '<button class="btn btn-outline-danger"' . ($lastImp ? '' : ' disabled') . ' name="undo_sales" value="1">Remove last import</button></form>'
    . '<form method="post" onsubmit="return confirm(\'Remove ALL imported sales? The forecast will have no data until you import again.\')">' . token() . '<button class="btn btn-outline-danger"' . ($impRows ? '' : ' disabled') . ' name="clear_sales" value="1">Remove all imported sales</button></form></div></div>';
echo '<div class="card p-3 mb-3"><h5>Imported files</h5><div class="table-responsive"><table class="table align-middle"><tr><th>File<th>Type<th>Rows in file<th>Date<th>Actions</tr>';
foreach (q('SELECT * FROM imports ORDER BY id DESC')->fetchAll() as $f) {
    $id = (int)$f['id']; $kind = $f['kind'] === 'goods' ? 'goods' : 'sales';
    echo '<tr><td>' . e($f['filename'] ?: 'Older import') . '<td>' . ucfirst($kind) . "<td>{$f['row_count']}<td>{$f['created_at']}<td><a href=\"settings.php?view=$id\">View</a>"
        . '<form method="post" class="d-inline" onsubmit="return confirm(\'Remove this file? For a sales file, its sales are deleted too.\')">' . token() . "<button class=\"btn btn-link text-danger\" name=\"remove_import\" value=\"$id\">Remove</button></form>"
        . '<form method="post" enctype="multipart/form-data" class="d-flex gap-1">' . token() . "<input type=\"hidden\" name=\"replace\" value=\"$id\"><input class=\"form-control form-control-sm\" type=\"file\" name=\"csv\" accept=\".csv,.xlsx\" required><button class=\"btn btn-sm btn-primary\" name=\"$kind\" value=\"1\">Replace</button></form>";
}
echo '</table></div><small>Removing a goods file keeps the products. Archive products on the Products page.</small></div>';
form('3. Import item images', '<small>Name each file by stock number, like SN-001.jpg. Up to 20 at a time.</small><input class="form-control" type="file" name="pics[]" accept="image/*" multiple required>', 'images');
echo '<form method="post" class="card p-3">' . token() . '<h5>Change owner password</h5><label class="mb-2">Current password<input class="form-control" type="password" name="current" required></label><label class="mb-2">New password (8 or more characters)<input class="form-control" type="password" name="password" minlength="8" required></label><div><button class="btn btn-primary">Change password</button></div></form>';
foot();