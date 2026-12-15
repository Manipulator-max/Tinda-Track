<?php
// The proposal uses three years of sales. By default the forecast uses the last 3 years
// (36 months) of each item's sales, and an item needs all 36 months before it gets a forecast.
const MIN_MONTHS = 36;
const DEFAULT_YEARS = 3;
// Years of history the owner can pick on the Forecast page (0 = all years)
const YEAR_CHOICES = [2 => 'Last 2 years', 3 => 'Last 3 years', 4 => 'Last 4 years', 0 => 'All years'];
// months of sales needed for a window: the whole window (2 years = 24), or 36 for all years
function needed($years) { return $years ? $years * 12 : MIN_MONTHS; }
// months that have sales data in a series() result
function months($s) { return $s ? count(array_filter($s[1], 'is_int')) : 0; }
// forecast for month $m (0 = January), or null when the window does not have enough months
function forecast($s, $m, $years = DEFAULT_YEARS) { return months($s) >= needed($years) ? predict($s[0], $s[1], $m) : null; }
// Forecast = average of last 12 months x seasonal index. $v = units per month, $start = year*12+month of $v[0]
function predict($start, $v, $m) {
    $v0 = $v; $v = array_filter($v0, 'is_int'); $same = [];
    foreach ($v as $i => $n) if (($start + $i) % 12 === $m) $same[] = $n;
    $all = $v ? array_sum($v) / count($v) : 0;
    if (!$same || !$all) return null;
    $last = array_slice(array_values($v), -12);
    $recent = array_sum($last) / count($last);
    $index = array_sum($same) / count($same) / $all;
    return ['recent' => $recent, 'index' => $index, 'f' => (int)round($recent * $index)];
}
// Units sold per month for one item: [start, values]. start = year*12+month-1 of the first value.
// A value is null when the store has no sales at all that month (no data), 0 when the item sold none.
// $years > 0 keeps only the last $years*12 finished months; 0 keeps all.
function series($id, $years = DEFAULT_YEARS) {
    $first = date('Y-m-01'); // the unfinished current month is left out
    $rows = q('SELECT YEAR(sale_date)*12+MONTH(sale_date)-1 k,SUM(qty) n FROM sales WHERE product_id=? AND sale_date<? GROUP BY k ORDER BY k', [$id, $first])->fetchAll();
    if (!$rows) return null;
    $end = (int)q('SELECT MAX(YEAR(sale_date)*12+MONTH(sale_date)-1) FROM sales WHERE sale_date<?', [$first])->fetchColumn();
    $start = (int)$rows[0]['k'];
    $v = array_fill(0, $end - $start + 1, null);
    foreach (q('SELECT DISTINCT YEAR(sale_date)*12+MONTH(sale_date)-1 k FROM sales WHERE sale_date<?', [$first])->fetchAll() as $r) if ($r['k'] >= $start) $v[$r['k'] - $start] = 0;
    foreach ($rows as $r) $v[$r['k'] - $start] = (int)$r['n'];
    if ($years && count($v) > $years * 12) {
        $cut = count($v) - $years * 12;
        $v = array_slice($v, $cut); $start += $cut;
    }
    return [$start, $v];
}
// Forecast error: hide the last 12 months of the window, predict each one from the older months
// of the same window, then total absolute error / total actual sales. Percent, or null.
function forecastError($s) {
    $train = array_slice($s[1], 0, -12); $test = array_slice($s[1], -12); $err = 0; $tot = 0;
    foreach ($test as $k => $actual) {
        if ($actual === null) continue;
        $r = predict($s[0], $train, ($s[0] + count($train) + $k) % 12);
        $err += abs($actual - ($r['f'] ?? 0)); $tot += $actual;
    }
    return $tot ? 100 * $err / $tot : null;
}
