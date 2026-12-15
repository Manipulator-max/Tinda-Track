<?php
require 'config.php';
need('admin', 'employee');
// QR pickup: scan or type the customer's pickup code (TT-<order id>-<signature>) to find the order
$code = trim((string)($_POST['code'] ?? $_GET['code'] ?? ''));
$back = 'pickup.php?code=' . urlencode($code);

if (isset($_POST['to'])) {
    $id = pickup_id($code);
    $to = post('to') === 'completed' ? 'completed' : 'ready';
    if (!$id) go('pickup.php', 'That pickup code is not valid.');
    if (!set_status($id, post('from'), $to)) go($back, 'This order was already updated.');
    go($back, $to === 'completed' ? "Order #$id is completed and added to the sales." : "Order #$id is now ready.");
}

head('Scan pickup QR');
?>
<h4>Scan pickup QR</h4>
<p class="text-muted">Ask the customer to open My orders and show the QR code. Scan it, or type the code under the QR code.</p>
<div class="row g-3 mb-4">
<div class="col-lg-6"><div class="card p-3">
<h6>Scan with the camera</h6>
<video id="cam" playsinline muted class="w-100 bg-dark rounded" style="max-height:320px;display:none"></video>
<canvas id="snap" hidden></canvas>
<div class="d-flex flex-wrap gap-2 mt-2">
<button type="button" class="btn btn-primary" id="start">Start camera</button>
<button type="button" class="btn btn-outline-secondary" id="stop" style="display:none">Stop camera</button>
<label class="btn btn-outline-secondary mb-0">Scan a photo<input type="file" id="photo" accept="image/*" capture="environment" hidden></label>
</div>
<small class="text-muted mt-2" id="camnote">The live camera works on this computer (localhost) or on HTTPS. On a phone, use "Scan a photo" or type the code.</small>
</div></div>
<div class="col-lg-6"><div class="card p-3">
<h6>Type the code</h6>
<form id="find" class="d-flex gap-2"><input class="form-control" name="code" id="code" value="<?= e($code) ?>" placeholder="TT-12-AB12CD34EF" autocomplete="off" required><button class="btn btn-primary">Find order</button></form>
</div></div>
</div>
<?php
if ($code !== '') {
    $id = pickup_id($code);
    $o = $id ? q("SELECT o.*,COALESCE(u.name,'Deleted customer') name,COALESCE(u.contact,'') contact FROM orders o LEFT JOIN users u ON u.id=o.user_id WHERE o.id=?", [$id])->fetch() : null;
    if (!$o) echo '<div class="alert alert-danger">Pickup code not valid. Check the code, or find the order on the Orders page.</div>';
    else {
        $label = ['pending' => 'Pending (not accepted yet)', 'confirmed' => 'Accepted', 'ready' => 'Ready for pickup', 'completed' => 'Completed (already handed over)', 'cancelled' => 'Cancelled'];
        $total = 0;
        echo '<div class="card p-3"><h5>Order #' . (int)$o['id'] . ' - ' . e($label[$o['status']]) . '</h5><b>' . e("{$o['name']} {$o['contact']}") . '</b><small>Placed ' . e($o['created_at']) . ' | ' . e($o['type'] === 'pickup' ? 'Pickup' : "Delivery: {$o['address']}") . '</small>';
        echo '<table class="table mt-2"><tr><th>Item<th>Quantity<th>Amount</tr>';
        foreach (q('SELECT * FROM order_items WHERE order_id=?', [$o['id']]) as $i) {
            $total += $i['qty'] * $i['price'];
            echo '<tr><td>' . e($i['name']) . '<td>' . (int)$i['qty'] . '<td>' . peso($i['qty'] * $i['price']);
        }
        echo '</table><p class="fs-5">Total: ' . peso($total) . ' (cash)</p>';
        if (in_array($o['status'], ['pending', 'confirmed', 'ready'], true)) {
            echo '<form method="post" class="d-flex flex-wrap gap-2">' . token() . '<input type="hidden" name="code" value="' . e($code) . '"><input type="hidden" name="from" value="' . e($o['status']) . '">';
            if ($o['status'] !== 'ready') echo '<button class="btn btn-outline-secondary" name="to" value="ready">Mark ready</button>';
            echo '<button class="btn btn-primary" name="to" value="completed">Complete order (paid and handed over)</button></form>';
        }
        echo '</div>';
    }
}
?>
<script src="assets/jsQR.js"></script>
<script>
(function () {
  var video = document.getElementById('cam'), canvas = document.getElementById('snap'), ctx = canvas.getContext('2d', {willReadFrequently: true});
  var start = document.getElementById('start'), stop = document.getElementById('stop'), note = document.getElementById('camnote');
  var stream = null;
  function found(text) {
    var m = /TT-\d+-[0-9A-F]{10}/i.exec(text || '');
    if (!m) return false;
    halt();
    document.getElementById('code').value = m[0];
    document.getElementById('find').submit();
    return true;
  }
  function read(source, w, h) {
    canvas.width = w; canvas.height = h;
    ctx.drawImage(source, 0, 0, w, h);
    var r = jsQR(ctx.getImageData(0, 0, w, h).data, w, h);
    return r && found(r.data);
  }
  function tick() {
    if (!stream) return;
    if (video.readyState === video.HAVE_ENOUGH_DATA && read(video, video.videoWidth, video.videoHeight)) return;
    requestAnimationFrame(tick);
  }
  function halt() {
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    stream = null; video.style.display = 'none'; stop.style.display = 'none'; start.style.display = '';
  }
  start.addEventListener('click', function () {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { note.textContent = 'This browser cannot open the camera here (it needs localhost or HTTPS). Use "Scan a photo" or type the code.'; return; }
    navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment'}}).then(function (s) {
      stream = s; video.srcObject = s; video.style.display = ''; stop.style.display = ''; start.style.display = 'none';
      video.play(); requestAnimationFrame(tick);
    }).catch(function () { note.textContent = 'The camera could not be opened. Allow camera access, or use "Scan a photo" or type the code.'; });
  });
  stop.addEventListener('click', halt);
  document.getElementById('photo').addEventListener('change', function () {
    var file = this.files[0];
    if (!file) return;
    var img = new Image();
    img.onload = function () {
      var k = Math.min(1, 1200 / Math.max(img.width, img.height)); // smaller picture = faster scan
      if (!read(img, Math.round(img.width * k), Math.round(img.height * k))) note.textContent = 'No pickup QR code found in that photo. Try again closer, or type the code.';
      URL.revokeObjectURL(img.src);
    };
    img.src = URL.createObjectURL(file);
  });
})();
</script>
<?php foot();
