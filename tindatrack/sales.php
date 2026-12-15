<?php
require 'config.php';
need('admin');
head('Sales');
echo '<h4>Sales</h4>';
function table($title, $heads, $rows) {
    echo "<h5>$title</h5><table class=\"table\"><tr><th>" . implode('<th>', $heads) . '</tr>';
    foreach ($rows as $r) echo '<tr><td>' . implode('<td>', array_map('e', array_values($r))) . '</tr>';
    echo '</table>';
}
table('Daily sales (last 14 days with sales)', ['Date', 'Units', 'Pesos'], q('SELECT sale_date,SUM(qty),FORMAT(SUM(qty*price),2) FROM sales GROUP BY sale_date ORDER BY sale_date DESC LIMIT 14')->fetchAll());
table('Monthly sales', ['Month', 'Units', 'Pesos'], q("SELECT DATE_FORMAT(sale_date,'%Y-%m') mo,SUM(qty),FORMAT(SUM(qty*price),2) FROM sales GROUP BY mo ORDER BY mo DESC LIMIT 12")->fetchAll());
table('Best sellers', ['Item', 'Units'], q('SELECT p.name,SUM(s.qty) n FROM sales s JOIN products p ON p.id=s.product_id GROUP BY p.id,p.name ORDER BY n DESC LIMIT 10')->fetchAll());
table('Activity log', ['When', 'User', 'Action'], q("SELECT a.created_at,COALESCE(u.username,''),a.action FROM activity_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 20")->fetchAll());
foot();
