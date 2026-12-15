<?php
function authTop($title) {
    $s = q('SELECT * FROM settings WHERE id=1')->fetch();
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e("$title - {$s['store_name']}") . '</title>';
    echo '<link rel="stylesheet" href="auth.css"><style>:root{--c:' . e($s['color']) . ';--on:' . ink($s['color']) . '}' . (ink($s['color']) === '#111111' && $s['logo'] === 'logo.svg' ? '.brand img{filter:invert(1)}' : '') . '</style>' . style($s) . '</head><body><div class="box">';
    echo '<div class="brand"><img src="' . e($s['logo']) . '" alt=""><h1>' . e($s['store_name']) . '</h1><p>' . e($s['tagline']) . '</p></div><div class="side"><h2>' . e($title) . '</h2>';
    if (!empty($_SESSION['msg'])) { echo '<div class="msg">' . e($_SESSION['msg']) . '</div>'; unset($_SESSION['msg']); }
}
// Adds a show/hide eye button to every password box on the page
function authBottom() {
    echo '</div></div>';
    echo <<<'HTML'
<script>
(function () {
  var SHOW = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
  var HIDE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
  document.querySelectorAll('input[type=password]').forEach(function (input) {
    var wrap = document.createElement('span');
    wrap.className = 'pw';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'eye';
    btn.innerHTML = SHOW;
    btn.setAttribute('aria-label', 'Show password');
    btn.setAttribute('aria-pressed', 'false');
    btn.addEventListener('click', function () {
      var reveal = input.type === 'password';
      input.type = reveal ? 'text' : 'password';
      btn.innerHTML = reveal ? HIDE : SHOW;
      btn.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
      btn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
      input.focus();
    });
    wrap.appendChild(btn);
  });
})();
</script>
HTML;
    echo '</body></html>';
}
