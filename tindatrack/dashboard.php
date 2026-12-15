<?php
require 'config.php';
require 'forecast_lib.php';
need('admin');
$one = fn($sql, $p = []) => q($sql, $p)->fetchColumn();
$next = (int)date('n') % 12;
$monthName = ['January','February','March','April','May','June','July','August','September','October','November','December'][$next];
$products = q('SELECT * FROM products WHERE archived=0 ORDER BY name')->fetchAll();
$rows = [];
foreach ($products as $p) {
    $f = forecast(series($p['id']), $next);
    $rows[] = [$p, $f['f'] ?? null];
}
$cards = [
    'Sales today' => peso($one('SELECT COALESCE(SUM(qty*price),0) FROM sales WHERE sale_date=?', [date('Y-m-d')])),
    'Sales this month' => peso($one('SELECT COALESCE(SUM(qty*price),0) FROM sales WHERE sale_date>=?', [date('Y-m-01')])),
    'Pending orders' => $one("SELECT COUNT(*) FROM orders WHERE status='pending'"),
    'Available items' => count(array_filter($products, fn($p) => $p['available'])),
];
$sales = array_reverse(q("SELECT DATE_FORMAT(sale_date,'%Y-%m') mo,SUM(qty*price) t FROM sales GROUP BY mo ORDER BY mo DESC LIMIT 12")->fetchAll());
usort($rows, fn($a, $b) => ($b[1] ?? -1) <=> ($a[1] ?? -1));
$theme = $one('SELECT color FROM settings WHERE id=1');
head('Dashboard');
echo '<h4>Dashboard</h4><div class="row g-3 mb-4">';
foreach ($cards as $label => $value) echo "<div class=\"col-6 col-lg\"><div class=\"card p-3 h-100\">$label<b class=\"fs-4\">$value</b></div></div>";
echo '</div><div class="row g-3"><div class="col-lg-6"><div class="card p-3"><h6>Monthly sales (pesos)</h6><canvas id="sales"></canvas></div></div>';
echo "<div class=\"col-lg-6\"><div class=\"card p-3\"><h6>$monthName forecast</h6><canvas id=\"fc\"></canvas></div></div></div>";
echo "<h5 class=\"mt-4\">Expected demand for $monthName</h5><table class=\"table bg-white\"><tr><th>Item<th>Expected demand</tr>";
foreach ($rows as [$p, $f]) {
    echo '<tr><td>' . e($p['name']) . '<td>' . ($f ?? 'No data');
}
echo '</table><p class="text-muted">"No data" means the item has less than ' . MIN_MONTHS . ' months (three years) of past sales. Forecasts are suggestions, not guarantees.</p>';
$a = ['type' => 'line', 'data' => ['labels' => array_column($sales, 'mo'), 'datasets' => [['label' => 'Sales', 'data' => array_map('floatval', array_column($sales, 't')), 'borderColor' => $theme]]]];
$b = ['type' => 'bar', 'data' => ['labels' => array_map(fn($r) => $r[0]['name'], $rows), 'datasets' => [
    ['label' => 'Expected demand', 'data' => array_column($rows, 1), 'backgroundColor' => '#e8890c']]]];
$flags = JSON_HEX_TAG | JSON_HEX_AMP;
echo '<script src="assets/chart.umd.js"></script><script>new Chart(document.getElementById("sales"),' . json_encode($a, $flags) . ');new Chart(document.getElementById("fc"),' . json_encode($b, $flags) . ');</script>';
foot();
