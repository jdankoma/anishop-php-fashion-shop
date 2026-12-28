<?php require 'config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'add') {
        $vid = (int)($_POST['variant_id'] ?? 0);
        $qty = max(1, min(99, (int)($_POST['qty'] ?? 1)));
        $v = q('SELECT v.id, v.stock, i.is_active AS item_active FROM item_variants v JOIN items i ON i.id = v.item_id WHERE v.id = ? AND v.is_active = 1 AND i.is_active = 1', [$vid])->fetch_assoc();
        if ($v && (int)$v['stock'] > 0) $_SESSION['bag'][$vid] = min((int)$v['stock'], (int)($_SESSION['bag'][$vid] ?? 0) + $qty);
        header('Location: bag.php'); exit;
    }
    if ($action === 'update') {
        foreach ((array)($_POST['qty'] ?? []) as $vid => $n) {
            $vid = (int)$vid; $n = (int)$n;
            if ($n < 1) { unset($_SESSION['bag'][$vid]); continue; }
            $v = q('SELECT stock FROM item_variants WHERE id = ? AND is_active = 1', [$vid])->fetch_assoc();
            if ($v) $_SESSION['bag'][$vid] = min($n, (int)$v['stock']); else unset($_SESSION['bag'][$vid]);
        }
        header('Location: bag.php'); exit;
    }
    if ($action === 'remove') { unset($_SESSION['bag'][(int)($_POST['variant_id'] ?? 0)]); header('Location: bag.php'); exit; }
    if ($action === 'clear') { $_SESSION['bag'] = []; header('Location: bag.php'); exit; }
}
$bag = $_SESSION['bag'] ?? [];
$lines = []; $total = 0;
foreach ($bag as $vid => $qty) {
    $row = q('SELECT v.id, v.size, v.color, v.price, v.stock, i.id AS item_id, i.name, i.slug, i.price AS item_price, c.slug AS category_slug, p.file_path AS photo_path FROM item_variants v JOIN items i ON i.id = v.item_id JOIN categories c ON c.id = i.category_id LEFT JOIN item_photos p ON p.item_id = i.id AND p.is_primary = 1 WHERE v.id = ? AND v.is_active = 1 AND i.is_active = 1', [(int)$vid])->fetch_assoc();
    if (!$row) { unset($_SESSION['bag'][$vid]); continue; }
    $qty = max(1, min((int)$qty, (int)$row['stock']));
    if ($qty < 1) { unset($_SESSION['bag'][$vid]); continue; }
    $_SESSION['bag'][$vid] = $qty;
    $price = $row['price'] !== null ? (float)$row['price'] : (float)$row['item_price'];
    $line = $price * $qty;
    $total += $line;
    $lines[] = ['row' => $row, 'qty' => $qty, 'price' => $price, 'line' => $line];
}
head('Bag');
$errors = ['details' => 'Enter your name and phone number.', 'wait' => 'Please wait 30 seconds before sending again.', 'stock' => 'Some items are out of stock. Please check your bag.'];
?>
<section class="section">
  <h1>Your bag</h1>
  <?php if (isset($_GET['error'], $errors[$_GET['error']])) echo '<p class="error">' . e($errors[$_GET['error']]) . '</p>'; ?>
  <?php if (!$lines): ?>
    <p>Your bag is empty.</p>
    <p><a class="btn" href="shop.php">Continue shopping</a></p>
  <?php else: ?>
    <div class="bag-list">
      <?php foreach ($lines as $l): $r = $l['row']; $label = trim(($r['size'] !== '' ? 'Size ' . $r['size'] . ' ' : '') . ($r['color'] !== '' ? 'Colour ' . $r['color'] : '')); ?>
        <div class="bag-item">
          <img src="<?= e(product_photo($r)) ?>" alt="<?= e($r['name']) ?>">
          <div class="bag-info"><a href="product.php?slug=<?= e($r['slug']) ?>"><b><?= e($r['name']) ?></b></a><span><?= e($label) ?></span><span><?= money($l['price']) ?></span></div>
          <form method="post" class="bag-qty"><?= token() ?><input type="hidden" name="action" value="update"><input type="hidden" name="variant_id" value="<?= (int)$r['id'] ?>"><input type="number" name="qty[<?= (int)$r['id'] ?>]" value="<?= (int)$l['qty'] ?>" min="0" max="<?= (int)$r['stock'] ?>" onchange="this.form.submit()"></form>
          <div class="bag-line"><b><?= money($l['line']) ?></b><form method="post" onsubmit="return confirm('Remove this item?')"><?= token() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="variant_id" value="<?= (int)$r['id'] ?>"><button class="link">Remove</button></form></div>
        </div>
      <?php endforeach; ?>
    </div>
    <section class="box checkout"><h2>Request these items</h2><form method="post" action="request.php"><?= token() ?>
      <input name="name" placeholder="Your name" required maxlength="120">
      <input name="phone" placeholder="Phone number" required maxlength="60">
      <input name="location" placeholder="Location" maxlength="180">
      <textarea name="note" placeholder="Note (optional)" maxlength="1000"></textarea>
      <p class="total">Total: <b><?= money($total) ?></b></p>
      <button class="btn">Send request</button>
    </form></section>
  <?php endif; ?>
</section>
<?php foot();
