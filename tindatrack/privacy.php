<?php
require 'config.php';
// Privacy notice (Data Privacy Act of 2012, Republic Act No. 10173). Anyone can read it, logged in or not.
$store = e(q('SELECT store_name FROM settings WHERE id=1')->fetchColumn());
$in = isset($_SESSION['user']);
$notice = <<<HTML
<div class="notice">
<p>{$store} follows the Data Privacy Act of 2012 (Republic Act No. 10173). This notice explains what
information this online store keeps, why, and what you can do about it.</p>

<h3>What we collect</h3>
<ul>
<li>Account: your full name, username, contact number (optional) and password. The password is stored
only as a secure hash, so nobody, including the store, can read it.</li>
<li>Orders: the items, quantities, prices, pickup or delivery choice, delivery address and order dates.</li>
<li>Activity log: actions such as logging in, placing or changing orders, with the date and time.</li>
<li>Failed log ins: the username and computer address (IP) of wrong password tries, kept for at most
one day to stop password guessing.</li>
<li>The date and time you agreed to this notice.</li>
</ul>

<h3>Why we use it</h3>
<ul>
<li>To make, prepare and hand over your orders, and to contact you about them.</li>
<li>To keep your account safe.</li>
<li>To make sales reports and the monthly demand forecast. These use item totals only, not names.</li>
</ul>
<p>We use your information only for these purposes. We do not sell it or share it with anyone outside the
store. Only the owner and employees who handle orders can see it.</p>

<h3>How long we keep it</h3>
<p>Your account is kept until you delete it. When you delete your account, your name, username, contact
number and password are removed and your past orders lose your name and address. The order items and
amounts stay in the store's sales records, because the sales reports and forecast need them.</p>

<h3>Your rights</h3>
<p>Under the Data Privacy Act you have the right to be informed, to access, to correct, to object, to
erase or block, to data portability, to claim damages and to file a complaint. In this store you can:</p>
<ul>
<li>See and correct your name and contact number on <b>My information</b>.</li>
<li>Download all your data as a file on <b>My information</b> (Download my data).</li>
<li>Delete your account on <b>My information</b> (your current password is needed).</li>
</ul>
<p>For other privacy questions, talk to the store owner. If you think your rights were not respected, you
can file a complaint with the National Privacy Commission (privacy.gov.ph).</p>

<h3>Agreement</h3>
<p>When you create an account you tick a box to agree to this notice. The date and time you agreed is saved
with your account.</p>
</div>
HTML;

if ($in) {
    head('Privacy notice');
    echo '<div class="card p-4" style="max-width:820px"><h4>Privacy notice</h4>' . $notice . '</div>';
    foot();
} else {
    require 'layout_auth.php';
    authTop('Privacy notice');
    echo $notice . '<p><a href="register.php">Register</a> | <a href="login.php">Log in</a></p>';
    authBottom();
}
