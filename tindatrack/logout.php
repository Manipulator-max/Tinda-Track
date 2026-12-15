<?php
require 'config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_SESSION['user'])) logit('logged out');
    $role = $_SESSION['user']['role'] ?? '';
    $_SESSION = [];
    session_regenerate_id(true);
    go(in_array($role, ['admin', 'employee'], true) ? "login.php?as=$role" : 'login.php', 'You are logged out.');
}
go('index.php');
