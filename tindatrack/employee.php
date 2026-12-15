<?php
require 'config.php';
need('employee');
head('My dashboard');
$count = q('SELECT status,COUNT(*) FROM orders GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
echo '<h4>Employee dashboard</h4><div class="row g-3 mb-4">';
foreach (['pending' => 'To accept', 'confirmed' => 'To prepare', 'ready' => 'To hand over'] as $k => $label)
    echo "<div class=\"col-4\"><a class=\"card p-3 text-decoration-none\" href=\"admin.php?tab=orders&status=$k\">$label<b class=\"fs-3\">" . ($count[$k] ?? 0) . '</b></a></div>';
echo '</div><a class="btn btn-primary btn-lg" href="pickup.php">Scan pickup QR</a>';
foot();
