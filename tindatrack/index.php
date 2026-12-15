<?php
require 'config.php';
$to = ['admin' => 'dashboard.php', 'employee' => 'employee.php', 'customer' => 'shop.php'];
header('Location: ' . ($to[$_SESSION['user']['role'] ?? ''] ?? 'login.php'));
exit;
