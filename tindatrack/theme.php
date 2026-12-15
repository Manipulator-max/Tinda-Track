<?php
require 'config.php';
need('admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = post('store_name'); $color = post('color');
    if ($name === '' || !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) go('theme.php', 'Enter a store name and pick a color.');
    q('UPDATE settings SET store_name=?,color=? WHERE id=1', [mb_substr($name, 0, 60), $color]);
    $font = in_array(post('font'), ['system-ui','Georgia','Verdana','Trebuchet MS'], true) ? post('font') : 'system-ui';
    q('UPDATE settings SET tagline=?,font=?,radius=? WHERE id=1', [mb_substr(post('tagline'), 0, 150), $font, max(0, min(30, (int)post('radius')))]);
    if (isset($_POST['default_logo'])) q("UPDATE settings SET logo='logo.svg' WHERE id=1");
    elseif (!empty($_FILES['logo']['name'])) {
        $logo = upload($_FILES['logo']['tmp_name']);
        if (!$logo) go('theme.php', 'Name and color saved. The logo must be JPG, PNG or WEBP, 2 MB or less.');
        q('UPDATE settings SET logo=? WHERE id=1', [$logo]);
    }
    logit('changed the theme');
    go('theme.php', 'Theme saved.');
}
head('Theme and logo');
$s = q('SELECT * FROM settings WHERE id=1')->fetch();
$palette = ['Teal' => '#0f6b66', 'Blue' => '#1d4ed8', 'Purple' => '#6d28d9', 'Pink' => '#be185d', 'Red' => '#b91c1c', 'Orange' => '#ee4d2d', 'Green' => '#15803d', 'Charcoal' => '#1f2937', 'Yellow' => '#facc15'];
?>
<h4>Theme and logo</h4>
<form method="post" enctype="multipart/form-data" class="card p-3" style="max-width:600px"><?= token() ?>
<label class="mb-3">Store name<input class="form-control" name="store_name" maxlength="60" value="<?= e($s['store_name']) ?>" required></label>
<p class="mb-1">Color palette</p>
<div class="d-flex flex-wrap gap-2 mb-3">
<?php foreach ($palette as $label => $hex): ?>
<button type="button" class="btn border" style="background:<?= $hex ?>;color:<?= ink($hex) ?>" onclick="document.getElementById('color').value='<?= $hex ?>'"><?= $label ?></button>
<?php endforeach; ?>
</div>
<label class="mb-3">Selected color (tap to choose your own)<input class="form-control form-control-color" type="color" id="color" name="color" value="<?= e($s['color']) ?>"></label>
<label class="mb-2">New logo (JPG, PNG or WEBP)<input class="form-control" type="file" name="logo" accept="image/*"></label>
<label class="mb-3"><input type="checkbox" name="default_logo"> Use the default logo</label>
<label class="mb-2">Login and register page message<input class="form-control" name="tagline" maxlength="150" value="<?= e($s['tagline']) ?>"></label>
<label class="mb-2">Font<select class="form-select" name="font"><?php foreach (['system-ui','Georgia','Verdana','Trebuchet MS'] as $x) echo '<option' . ($x === $s['font'] ? ' selected' : '') . ">$x</option>"; ?></select></label>
<label class="mb-3">Corner roundness (0 to 30)<input class="form-control" type="number" min="0" max="30" name="radius" value="<?= (int)$s['radius'] ?>"></label>
<button class="btn btn-primary">Save theme</button>
</form>
<?php foot();
