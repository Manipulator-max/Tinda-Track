<?php
require 'config.php';
need('admin');
$months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$m = isset($_GET['m']) ? max(0, min(11, (int)$_GET['m'])) : (int)date('n') % 12; // default: next month

require 'forecast_lib.php';
// years of history to use: 2, 3, 4 or 0 (all years). Default: 3, as in the proposal
$yrs = isset($_GET['y']) && isset(YEAR_CHOICES[(int)$_GET['y']]) ? (int)$_GET['y'] : DEFAULT_YEARS;
$need = needed($yrs);
$ym = fn($k) => $months[$k % 12] . ' ' . intdiv($k, 12); // month key -> "Jun 2026"
$num = fn($x, $d = 2) => number_format($x, $d);

$products = q('SELECT * FROM products WHERE archived=0 ORDER BY name')->fetchAll();
head('Forecast and sales');
if (!$products) { echo '<p>Add or import products first.</p>'; foot(); exit; }
$pid = (int)($_GET['p'] ?? $products[0]['id']);
$year = $m + 1 < (int)date('n') ? (int)date('Y') : (int)date('Y') - 1;
$list = []; $sel = null;
foreach ($products as $p) {
    $s = series($p['id'], $yrs);
    $f = forecast($s, $m, $yrs);
    $last = (int)q('SELECT COALESCE(SUM(qty),0) FROM sales WHERE product_id=? AND YEAR(sale_date)=? AND MONTH(sale_date)=?', [$p['id'], $year, $m + 1])->fetchColumn();
    $list[] = [$p, $f, $last];
    if ((int)$p['id'] === $pid) $sel = [$p, $f, $s];
}
echo '<h4>Seasonal forecast</h4><form class="d-flex gap-2 mb-3"><select class="form-select" name="p">';
foreach ($products as $p) echo "<option value=\"{$p['id']}\"" . ((int)$p['id'] === $pid ? ' selected' : '') . '>' . e($p['name']) . '</option>';
echo '</select><select class="form-select" name="m">';
foreach ($months as $i => $n) echo "<option value=\"$i\"" . ($i === $m ? ' selected' : '') . ">$n</option>";
echo '</select><select class="form-select" name="y" title="Years of history">';
foreach (YEAR_CHOICES as $v => $label) echo "<option value=\"$v\"" . ($v === $yrs ? ' selected' : '') . ">$label</option>";
echo '</select><button class="btn btn-primary">Show</button></form>';

$s = $sel[2] ?? null; $f = $sel[1] ?? null; $have = months($s);
if ($s) {
    $from = $s[0]; $to = $s[0] + count($s[1]) - 1;
    echo '<p class="text-muted mb-2">Using ' . $ym($from) . ' to ' . $ym($to) . ': ' . $have . ' month' . ($have === 1 ? '' : 's') . ' of sales data. '
        . ($yrs ? "The forecast with the last $yrs years needs all $need months." : "The forecast with all years needs at least $need months.") . '</p>';
}

// units per month by year, inside the chosen window
$grid = []; // year => [12 values]; null = no store data that month, '' = outside the window
if ($s) foreach ($s[1] as $i => $n) {
    $k = $s[0] + $i; $y = intdiv($k, 12);
    $grid[$y] ??= array_fill(0, 12, '');
    $grid[$y][$k % 12] = $n;
}
$sets = []; $theme = q('SELECT color FROM settings WHERE id=1')->fetchColumn();
$alpha = ['40', '66', '8c', 'b3', 'd9', '']; $i = max(0, 6 - count($grid));
foreach ($grid as $y => $vals) $sets[] = ['label' => "Sold $y", 'data' => array_map(fn($x) => is_int($x) ? $x : null, $vals), 'backgroundColor' => $theme . ($alpha[min(5, $i++)])];

if ($f) {
    $fc = array_fill(0, 12, null); $fc[$m] = $f['f'];
    $sets[] = ['label' => 'Forecast', 'data' => $fc, 'backgroundColor' => '#e8890c'];
    $err = forecastError($s);
    echo '<p>' . round($f['recent']) . ' recent monthly average × ' . number_format($f['index'], 2) . " seasonal index = <b>{$f['f']} expected in {$months[$m]}</b>.</p>";
    echo '<p>Forecast error: <b>' . ($err === null ? 'n/a' : round($err) . '%') . '</b> <small class="text-muted">(the last 12 months of the chosen years are held out and predicted from the older months; error = total absolute error ÷ total actual sales)</small></p>';
} elseif ($have >= $need) {
    echo '<p>There is not enough sales data to calculate a forecast for this month.</p>';
} else {
    echo '<p class="alert alert-warning">No forecast: ' . ($yrs ? "with the last $yrs years the forecast needs $need months" : "the forecast needs at least $need months (three years)")
        . ' of past sales for this item. It has ' . $have . ' month' . ($have === 1 ? '' : 's') . ($have ? ' (' . ($need - $have) . ' more needed)' : '') . '. '
        . ($yrs === 2 ? 'Import' : 'Pick fewer years above, or import') . ' more past sales on the <a href="settings.php">Import Excel or CSV</a> page.</p>';
}
echo '<canvas id="chart"></canvas><script src="assets/chart.umd.js"></script><script>new Chart(document.getElementById("chart"),{type:"bar",data:' . json_encode(['labels' => $months, 'datasets' => $sets], JSON_HEX_TAG | JSON_HEX_AMP) . '});</script>';

// How the forecast is calculated, step by step, with the exact numbers
if ($s) {
    $vals = array_values(array_filter($s[1], 'is_int'));
    $overall = $vals ? array_sum($vals) / count($vals) : 0;
    echo '<h5 class="mt-4">Units sold per month: ' . e($sel[0]['name']) . '</h5><div class="table-responsive"><table class="table table-sm table-bordered bg-white text-end"><tr class="text-center"><th>Month';
    foreach (array_keys($grid) as $y) echo "<th>$y";
    echo '<th>Same-month average<th>Seasonal index</tr>';
    $index = [];
    foreach ($months as $mo => $name) {
        $same = []; foreach ($grid as $vs) if (is_int($vs[$mo])) $same[] = $vs[$mo];
        $avg = $same ? array_sum($same) / count($same) : null;
        $index[$mo] = $avg !== null && $overall ? $avg / $overall : null;
        echo '<tr' . ($mo === $m ? ' class="table-warning fw-bold"' : '') . "><td class=\"text-start\">$name";
        foreach ($grid as $vs) echo '<td>' . ($vs[$mo] === null ? '-' : $vs[$mo]);
        echo '<td>' . ($avg === null ? '-' : $num($avg) . ' <small class="text-muted">((' . implode('+', $same) . ') ÷ ' . count($same) . ')</small>') . '<td>' . ($index[$mo] === null ? '-' : $num($index[$mo], 3));
    }
    echo '<tr class="fw-bold"><td class="text-start">Total';
    foreach ($grid as $vs) echo '<td>' . array_sum(array_filter($vs, 'is_int'));
    echo '<td colspan="2"></tr></table></div>';
    echo '<p class="text-muted small">A blank cell is outside the chosen years. "-" means the store has no sales data for that month, so it is left out of the averages.</p>';
    $last = array_slice($vals, -12);
    echo '<ol>';
    echo '<li>Overall monthly average = ' . array_sum($vals) . ' units ÷ ' . count($vals) . ' months = <b>' . $num($overall) . '</b></li>';
    echo "<li>Seasonal index for {$months[$m]} = {$months[$m]} average ÷ overall monthly average = " . ($index[$m] === null ? 'no data' : $num($index[$m] * $overall) . ' ÷ ' . $num($overall) . ' = <b>' . $num($index[$m], 3) . '</b>') . '</li>';
    echo '<li>Recent 12-month average = ' . implode(' + ', $last) . ' = ' . array_sum($last) . ' ÷ ' . count($last) . ' = <b>' . $num(array_sum($last) / max(1, count($last))) . '</b> <small class="text-muted">(' . $ym($s[0] + count($s[1]) - 12) . ' to ' . $ym($s[0] + count($s[1]) - 1) . ')</small></li>';
    echo "<li>Forecast for {$months[$m]} = recent average × seasonal index = " . ($f ? $num($f['recent']) . ' × ' . $num($f['index'], 3) . ' = ' . $num($f['recent'] * $f['index']) . ', rounded to <b>' . $f['f'] . ' units</b>' : '<b>no forecast</b> (not enough months, see above)') . '</li>';
    echo '</ol>';
}

usort($list, fn($a, $b) => ($b[1]['f'] ?? -1) <=> ($a[1]['f'] ?? -1));
echo "<h5 class=\"mt-4\">Expected demand for {$months[$m]} (" . e(YEAR_CHOICES[$yrs]) . ")</h5><table class=\"table\"><tr><th>Item<th>Sold {$months[$m]} $year<th>Expected</tr>";
foreach ($list as [$p, $f, $last]) echo '<tr><td>' . e($p['name']) . "<td>$last<td>" . ($f ? $f['f'] : 'No data') . "";
echo '</table><p class="text-muted">Forecasts are suggestions, not guarantees.</p>';

foot();
