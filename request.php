<?php require 'config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bag = $_SESSION['bag'] ?? [];
    if (!$bag) { header('Location: bag.php'); exit; }
    $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
    $phone = mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 60);
    $location = mb_substr(trim((string)($_POST['location'] ?? '')), 0, 180);
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 1000);
    if ($name === '' || $phone === '') { header('Location: bag.php?error=details'); exit; }
    if (time() - ($_SESSION['last_request'] ?? 0) < 30) { header('Location: bag.php?error=wait'); exit; }
    $lines = []; $subtotal = 0;
    foreach ($bag as $vid => $qty) {
        $qty = (int)$qty;
        if ($qty < 1) continue;
        $row = q('SELECT v.id, v.size, v.color, v.price, v.stock, i.id AS item_id, i.name, i.price AS item_price FROM item_variants v JOIN items i ON i.id = v.item_id WHERE v.id = ? AND v.is_active = 1 AND i.is_active = 1', [(int)$vid])->fetch_assoc();
        if (!$row || $qty > (int)$row['stock']) { header('Location: bag.php?error=stock'); exit; }
        $price = $row['price'] !== null ? (float)$row['price'] : (float)$row['item_price'];
        $line = $price * $qty;
        $subtotal += $line;
        $label = trim(($row['size'] !== '' ? 'Size ' . $row['size'] . ' ' : '') . ($row['color'] !== '' ? 'Colour ' . $row['color'] : ''));
        $lines[] = ['variant_id' => (int)$row['id'], 'item_id' => (int)$row['item_id'], 'item_name' => $row['name'], 'variant_label' => $label, 'quantity' => $qty, 'unit_price' => $price, 'line_total' => $line];
    }
    if (!$lines) { header('Location: bag.php'); exit; }
    $snapshot = implode("\n", array_map(function ($l) { return $l['quantity'] . ' x ' . $l['item_name'] . ($l['variant_label'] !== '' ? ' (' . $l['variant_label'] . ')' : '') . ' - ' . money($l['line_total']); }, $lines));
    $db->begin_transaction();
    try {
        run('INSERT INTO requests(customer_name, phone, location, note, status, subtotal, total, currency, items_snapshot) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?)', [$name, $phone, $location, $note, 'new', $subtotal, $subtotal, CURRENCY, $snapshot]);
        $rid = insert_id();
        foreach ($lines as $l) run('INSERT INTO request_items(request_id, item_id, variant_id, item_name, variant_label, quantity, unit_price, line_total) VALUES(?, ?, ?, ?, ?, ?, ?, ?)', [$rid, $l['item_id'], $l['variant_id'], $l['item_name'], $l['variant_label'], $l['quantity'], $l['unit_price'], $l['line_total']]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        http_response_code(500);
        exit('Could not save request.');
    }
    $msg = "New request #$rid\n$snapshot\nTotal: " . money($subtotal) . "\nName: $name\nPhone: $phone\nLocation: $location\nNote: $note";
    send_mail('New shop request #' . $rid, $msg);
    $_SESSION['last_request'] = time();
    $_SESSION['bag'] = [];
    $_SESSION['request_success'] = ['id' => $rid, 'total' => $subtotal, 'message' => $msg];
    header('Location: request.php?sent=1'); exit;
}
head('Request');
if (isset($_GET['sent']) && isset($_SESSION['request_success'])) {
    $s = $_SESSION['request_success'];
    ?>
    <section class="section box success"><h1>Request received</h1><p>Your request <b>#<?= (int)$s['id'] ?></b> is saved. Total: <b><?= money($s['total']) ?></b>.</p><?php if (whatsapp_ready()): ?><p>Send it on WhatsApp too so we can reply quickly.</p><p><a class="btn" href="<?= e(whatsapp_link($s['message'])) ?>">Send on WhatsApp</a></p><?php endif; ?><p><a href="shop.php">Continue shopping</a></p></section>
    <?php
} else {
    echo '<section class="section"><h1>Request</h1><p>No request to show.</p><p><a class="btn" href="shop.php">Back to shop</a></p></section>';
}
foot();
