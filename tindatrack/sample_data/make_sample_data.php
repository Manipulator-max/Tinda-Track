<?php
// Makes past_sales.csv: 3 full years (36 months) of sample sales for the 6 starter products,
// ending last month. Run it from a terminal:  php make_sample_data.php
// (XAMPP: C:\xampp\php\php.exe make_sample_data.php). The same seed gives the same numbers.
if (PHP_SAPI !== 'cli') exit('Run this file from a terminal, not the browser.');
mt_srand(2026);
// stock_no => [price, normal units a month, seasonal factor Jan..Dec]
$items = [
    // School supplies: school opening in June (buying starts in late May), still high July-August
    'SN-001' => [25, 120, [0.8, 0.7, 0.7, 0.6, 1.2, 2.6, 1.9, 1.4, 0.9, 0.8, 0.8, 0.6]],
    'SN-002' => [12, 260, [0.9, 0.8, 0.8, 0.6, 1.1, 2.3, 1.8, 1.4, 1.0, 0.9, 0.9, 0.7]],
    'SN-003' => [45, 40, [0.7, 0.7, 0.6, 0.5, 1.2, 2.8, 2.0, 1.5, 0.8, 0.7, 0.8, 0.6]],
    // Groceries: mild changes (rainy season, holidays, hot summer and fiestas)
    'SN-004' => [13, 420, [1.0, 0.9, 0.9, 0.9, 0.9, 1.0, 1.1, 1.15, 1.1, 1.0, 1.0, 1.1]],
    'SN-005' => [75, 90, [1.2, 0.8, 0.9, 1.2, 1.3, 0.9, 0.8, 0.8, 0.8, 0.9, 1.1, 1.8]],
    // Christmas lights: "ber" months, peak in November and December
    'SN-006' => [150, 6, [0.3, 0.1, 0.1, 0.1, 0.1, 0.1, 0.1, 0.2, 1.0, 2.0, 4.5, 6.0]],
];
$noise = function () { // about +/- 10 percent
    $u = mt_rand() / mt_getrandmax(); $v = mt_rand() / mt_getrandmax();
    return 1 + 0.08 * sqrt(-2 * log(max($u, 1e-9))) * cos(2 * M_PI * $v);
};
$end = new DateTime('first day of this month');
$start = (clone $end)->modify('-36 months');
$rows = [];
for ($d = clone $start, $i = 0; $d < $end; $d->modify('+1 month'), $i++) {
    $y = (int)$d->format('Y'); $m = (int)$d->format('n'); $days = (int)$d->format('t');
    foreach ($items as $sku => [$price, $base, $season]) {
        $growth = 1 + 0.04 * $i / 12; // the store grows about 4% a year
        $units = max(0, (int)round($base * $season[$m - 1] * $growth * $noise()));
        // split the month into a few sales days (bigger items sell on more days)
        $parts = min($units, max(1, min(12, intdiv($units, 5))));
        if (!$units) continue;
        $cuts = [];
        while (count($cuts) < $parts - 1) $cuts[mt_rand(1, $units - 1)] = true;
        $cuts = array_keys($cuts); sort($cuts); $cuts[] = $units;
        $daysUsed = array_rand(array_flip(range(1, $days)), $parts);
        $daysUsed = (array)$daysUsed; sort($daysUsed);
        $prev = 0;
        foreach ($cuts as $k => $c) { $rows[] = [sprintf('%04d-%02d-%02d', $y, $m, $daysUsed[$k]), $sku, $c - $prev, $price]; $prev = $c; }
    }
}
usort($rows, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
$f = fopen(__DIR__ . '/past_sales.csv', 'w');
fputcsv($f, ['date', 'stock_no', 'qty', 'price'], ',', '"', '\\');
foreach ($rows as $r) fputcsv($f, $r, ',', '"', '\\');
fclose($f);
echo count($rows) . ' rows written to past_sales.csv (' . $start->format('Y-m') . ' to ' . (clone $end)->modify('-1 day')->format('Y-m') . ")\n";
