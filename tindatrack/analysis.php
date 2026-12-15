<?php
require 'config.php';
require 'forecast_lib.php';
need('admin');
head('Past years analysis');
$years = q('SELECT YEAR(sale_date) y,COUNT(DISTINCT MONTH(sale_date)) months,SUM(qty) units,SUM(qty*price) pesos FROM sales WHERE sale_date<DATE_FORMAT(CURDATE(),\'%Y-%m-01\') GROUP BY y ORDER BY y')->fetchAll();
echo '<h4>Past years analysis</h4>';
if (!$years) { echo '<p>Import past sales first.</p>'; foot(); exit; }
echo '<table class="table"><tr><th>Year<th>Months with data<th>Units<th>Sales<th>Average units a month<th>Change in average</tr>';
$prev = 0;
foreach ($years as $r) {
    $avg = $r['units'] / $r['months'];
    echo "<tr><td>{$r['y']}<td>{$r['months']}<td>{$r['units']}<td>" . peso($r['pesos']) . '<td>' . round($avg) . '<td>' . ($prev ? sprintf('%+.1f%%', ($avg - $prev) / $prev * 100) : '-');
    $prev = $avg;
}
echo '</table><p class="text-muted">A year with fewer than 12 months is not a full comparison.</p>';

echo '<h5>Each item by year (units)</h5><table class="table"><tr><th>Item';
foreach ($years as $r) echo "<th>{$r['y']}";
echo '<th>Best month</tr>';
$total = array_fill(0, 12, 0); $now = (int)date('Y') * 12 + (int)date('n') - 1;
foreach (q('SELECT * FROM products ORDER BY name')->fetchAll() as $p) {
    $by = q('SELECT YEAR(sale_date),SUM(qty) FROM sales WHERE product_id=? GROUP BY YEAR(sale_date)', [$p['id']])->fetchAll(PDO::FETCH_KEY_PAIR);
    $best = q('SELECT MONTHNAME(sale_date) FROM sales WHERE product_id=? GROUP BY MONTH(sale_date),MONTHNAME(sale_date) ORDER BY SUM(qty)/COUNT(DISTINCT YEAR(sale_date)) DESC LIMIT 1', [$p['id']])->fetchColumn();
    echo '<tr><td>' . e($p['name']) . ($p['archived'] ? ' <small class="text-muted">(archived)</small>' : '');
    foreach ($years as $r) echo '<td>' . ($by[$r['y']] ?? 0);
    echo '<td>' . ($best ?: '-');
    if ($p['archived']) continue; // archived items keep their history but get no forecast
    $s = series($p['id']);
    for ($i = 0; $i < 12; $i++) $total[$i] += forecast($s, ($now + $i) % 12)['f'] ?? 0;
}
echo '</table><h5>Forecast for the next 12 months (all items, units)</h5><p class="text-muted">Only items with at least ' . MIN_MONTHS . ' months of past sales are counted.</p><canvas id="next"></canvas>';
$labels = [];
for ($i = 0; $i < 12; $i++) $labels[] = date('M Y', mktime(0, 0, 0, (int)date('n') + $i, 1));
$chart = ['type' => 'bar', 'data' => ['labels' => $labels, 'datasets' => [['label' => 'Expected units', 'data' => $total, 'backgroundColor' => q('SELECT color FROM settings WHERE id=1')->fetchColumn()]]]];
echo '<script src="assets/chart.umd.js"></script><script>new Chart(document.getElementById("next"),' . json_encode($chart) . ');</script>';
foot();
