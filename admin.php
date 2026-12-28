<?php require 'config.php';
$error = ''; $notice = '';
function admin_count() { return (int)q('SELECT COUNT(*) FROM admin_users')->fetch_row()[0]; }
function current_admin() {
    if (empty($_SESSION['admin_id'])) return null;
    return q('SELECT id, username, display_name FROM admin_users WHERE id = ? AND is_active = 1', [(int)$_SESSION['admin_id']])->fetch_assoc();
}
$adminTotal = admin_count();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? '');
    if ($a === 'setup' && $adminTotal === 0) {
        $u = trim((string)($_POST['username'] ?? ''));
        $p = (string)($_POST['password'] ?? '');
        $p2 = (string)($_POST['password2'] ?? '');
        if ($u === '' || strlen($u) > 80) $error = 'Enter a username.';
        elseif (strlen($p) < 8) $error = 'Password must be at least 8 characters.';
        elseif ($p !== $p2) $error = 'Passwords do not match.';
        else {
            run('INSERT INTO admin_users(username, password_hash, display_name, is_active) VALUES(?, ?, ?, 1)', [$u, password_hash($p, PASSWORD_DEFAULT), $u]);
            session_regenerate_id(true);
            $_SESSION['admin_id'] = insert_id();
            $_SESSION['admin_name'] = $u;
            header('Location: admin.php'); exit;
        }
    }
    if ($a === 'login' && $adminTotal > 0) {
        $u = trim((string)($_POST['username'] ?? ''));
        $p = (string)($_POST['password'] ?? '');
        $row = q('SELECT * FROM admin_users WHERE username = ? AND is_active = 1', [$u])->fetch_assoc();
        if ($row && password_verify($p, $row['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$row['id'];
            $_SESSION['admin_name'] = $row['display_name'] !== '' ? $row['display_name'] : $row['username'];
            run('UPDATE admin_users SET last_login_at = NOW() WHERE id = ?', [(int)$row['id']]);
            header('Location: admin.php'); exit;
        }
        sleep(1);
        $error = 'Wrong username or password.';
    }
    if ($a === 'logout') { session_destroy(); header('Location: admin.php'); exit; }
}
$admin = current_admin();
if (!$admin) {
    head('Admin login');
    echo '<section class="section box narrow"><h1>' . ($adminTotal === 0 ? 'Create admin account' : 'Admin login') . '</h1><p class="error">' . e($error) . '</p><form method="post" class="form">' . token();
    if ($adminTotal === 0) {
        echo '<input name="username" placeholder="Username" required maxlength="80"><input type="password" name="password" placeholder="Password (min 8 characters)" required minlength="8"><input type="password" name="password2" placeholder="Repeat password" required minlength="8"><button class="btn" name="action" value="setup">Create account</button>';
    } else {
        echo '<input name="username" placeholder="Username" required maxlength="80"><input type="password" name="password" placeholder="Password" required><button class="btn" name="action" value="login">Log in</button>';
    }
    echo '</form></section>';
    foot(false); exit;
}

$redirect = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? '');
    try {
        if ($a === 'save_item') {
            $id = (int)($_POST['id'] ?? 0);
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 180);
            $slug = trim((string)($_POST['slug'] ?? ''));
            $description = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 5000);
            $price = (float)($_POST['price'] ?? 0);
            $compareRaw = trim((string)($_POST['compare_at_price'] ?? ''));
            $compare = $compareRaw !== '' ? (float)$compareRaw : null;
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
            $sort = (int)($_POST['sort_order'] ?? 0);
            if ($categoryId < 1 || $name === '' || $price < 0) throw new RuntimeException('Fill category, name and a valid price.');
            if (!q('SELECT id FROM categories WHERE id = ?', [$categoryId])->fetch_assoc()) throw new RuntimeException('Choose a valid category.');
            $slug = $slug === '' ? unique_slug($name, 'items', $id) : unique_slug($slug, 'items', $id);
            $db->begin_transaction();
            try {
                if ($id) {
                    run('UPDATE items SET category_id=?, name=?, slug=?, description=?, price=?, compare_at_price=?, is_active=?, is_featured=?, sort_order=? WHERE id=?', [$categoryId, $name, $slug, $description, $price, $compare, $isActive, $isFeatured, $sort, $id]);
                } else {
                    run('INSERT INTO items(category_id, name, slug, description, price, compare_at_price, is_active, is_featured, sort_order) VALUES(?,?,?,?,?,?,?,?,?)', [$categoryId, $name, $slug, $description, $price, $compare, $isActive, $isFeatured, $sort]);
                    $id = insert_id();
                }
                foreach ((array)($_POST['v_id'] ?? []) as $i => $vid) {
                    $vid = (int)$vid;
                    if ($vid > 0 && isset($_POST['v_delete'][$i])) run('DELETE FROM item_variants WHERE id = ? AND item_id = ?', [$vid, $id]);
                }
                $activeCount = 0;
                foreach ((array)($_POST['v_size'] ?? []) as $i => $size) {
                    $vid = (int)($_POST['v_id'][$i] ?? 0);
                    if (isset($_POST['v_delete'][$i])) continue;
                    $size = mb_substr(trim((string)$size), 0, 80);
                    $color = mb_substr(trim((string)($_POST['v_color'][$i] ?? '')), 0, 80);
                    $vpriceRaw = trim((string)($_POST['v_price'][$i] ?? ''));
                    $vprice = $vpriceRaw !== '' ? (float)$vpriceRaw : null;
                    $stock = max(0, (int)($_POST['v_stock'][$i] ?? 0));
                    $active = isset($_POST['v_active'][$i]) ? 1 : 0;
                    if ($vid === 0 && $size === '' && $color === '' && $stock === 0) continue;
                    if ($vid > 0) {
                        run('UPDATE item_variants SET size=?, color=?, price=?, stock=?, is_active=? WHERE id=? AND item_id=?', [$size, $color, $vprice, $stock, $active, $vid, $id]);
                    } else {
                        $exists = q('SELECT id FROM item_variants WHERE item_id = ? AND size = ? AND color = ?', [$id, $size, $color])->fetch_assoc();
                        if ($exists) run('UPDATE item_variants SET price=?, stock=?, is_active=? WHERE id=?', [$vprice, $stock, $active, (int)$exists['id']]);
                        else run('INSERT INTO item_variants(item_id, size, color, price, stock, is_active) VALUES(?,?,?,?,?,?)', [$id, $size, $color, $vprice, $stock, $active]);
                    }
                    if ($active) $activeCount++;
                }
                if ($activeCount === 0) throw new RuntimeException('Add at least one active size/colour option.');
                $deletedPhotoPaths = [];
                foreach (array_keys((array)($_POST['photo_delete'] ?? [])) as $pid) {
                    $pid = (int)$pid;
                    $p = q('SELECT file_path FROM item_photos WHERE id = ? AND item_id = ?', [$pid, $id])->fetch_assoc();
                    if ($p) {
                        run('DELETE FROM item_photos WHERE id = ?', [$pid]);
                        $deletedPhotoPaths[] = $p['file_path'];
                    }
                }
                if (!empty($_FILES['photos']['name']) && is_array($_FILES['photos']['name'])) {
                    $count = count($_FILES['photos']['name']);
                    for ($i = 0; $i < $count; $i++) {
                        $file = ['name' => $_FILES['photos']['name'][$i], 'type' => $_FILES['photos']['type'][$i], 'tmp_name' => $_FILES['photos']['tmp_name'][$i], 'error' => $_FILES['photos']['error'][$i], 'size' => $_FILES['photos']['size'][$i]];
                        $path = save_image_upload($file);
                        if ($path) run('INSERT INTO item_photos(item_id, file_path, alt_text, sort_order, is_primary) VALUES(?,?,?,?,0)', [$id, $path, $name, 100 + $i]);
                    }
                }
                if (isset($_POST['primary'])) {
                    run('UPDATE item_photos SET is_primary = 0 WHERE item_id = ?', [$id]);
                    $primary = (string)($_POST['primary'] ?? '');
                    $primaryId = 0;
                    if (str_starts_with($primary, 'p')) $primaryId = (int)substr($primary, 1);
                    if ($primaryId > 0 && !q('SELECT id FROM item_photos WHERE id = ? AND item_id = ?', [$primaryId, $id])->fetch_assoc()) $primaryId = 0;
                    if (!$primaryId) {
                        $first = q('SELECT id FROM item_photos WHERE item_id = ? ORDER BY sort_order, id LIMIT 1', [$id])->fetch_assoc();
                        $primaryId = $first ? (int)$first['id'] : 0;
                    }
                    if ($primaryId) run('UPDATE item_photos SET is_primary = 1 WHERE id = ?', [$primaryId]);
                } else {
                    $hasPrimary = q('SELECT id FROM item_photos WHERE item_id = ? AND is_primary = 1 LIMIT 1', [$id])->fetch_assoc();
                    if (!$hasPrimary) {
                        $first = q('SELECT id FROM item_photos WHERE item_id = ? ORDER BY sort_order, id LIMIT 1', [$id])->fetch_assoc();
                        if ($first) run('UPDATE item_photos SET is_primary = 1 WHERE id = ?', [(int)$first['id']]);
                    }
                }
                $db->commit();
                foreach ($deletedPhotoPaths as $deletedPath) delete_file_if_unused($deletedPath);
            } catch (Throwable $e) {
                $db->rollback();
                throw $e;
            }
            $redirect = 'admin.php?edit=' . $id;
        } elseif ($a === 'save_settings') {
            $shopName = mb_substr(trim((string)($_POST['shop_name'] ?? '')), 0, 120);
            $wa = normalize_whatsapp((string)($_POST['whatsapp'] ?? ''));
            $gmail = mb_substr(trim((string)($_POST['gmail'] ?? '')), 0, 180);
            $mailTo = mb_substr(trim((string)($_POST['mail_to'] ?? '')), 0, 180);
            $appPass = str_replace(' ', '', (string)($_POST['gmail_app_password'] ?? ''));
            if ($shopName === '') throw new RuntimeException('Enter a shop name.');
            if ($wa !== '' && !preg_match('/^\d{8,15}$/', $wa)) throw new RuntimeException('Enter WhatsApp in international format, e.g. 233XXXXXXXXX.');
            if ($gmail !== '' && !filter_var($gmail, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid Gmail address.');
            if ($mailTo !== '' && !filter_var($mailTo, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid notification email.');
            $oldHero = setting('hero_image', '');
            set_setting('shop_name', $shopName);
            set_setting('whatsapp', $wa);
            set_setting('gmail', $gmail);
            set_setting('mail_to', $mailTo);
            if ($appPass !== '') set_setting('gmail_app_password', $appPass);
            if (!empty($_FILES['hero_image']['name'])) {
                $heroPath = save_image_upload($_FILES['hero_image']);
                if ($heroPath) set_setting('hero_image', $heroPath);
            }
            if (isset($_POST['hero_image_delete'])) set_setting('hero_image', '');
            $newHero = setting('hero_image', '');
            if ($oldHero !== '' && $oldHero !== $newHero) delete_file_if_unused($oldHero);
            $notice = 'Settings saved.';
            $redirect = 'admin.php#settings';
        } elseif ($a === 'photo_delete') {
            $pid = (int)($_POST['photo_id'] ?? 0);
            $p = q('SELECT * FROM item_photos WHERE id = ?', [$pid])->fetch_assoc();
            if (!$p) throw new RuntimeException('Photo not found.');
            run('DELETE FROM item_photos WHERE id = ?', [$pid]);
            delete_file_if_unused($p['file_path']);
            $redirect = 'admin.php?edit=' . (int)$p['item_id'] . '#photos';
        } elseif ($a === 'photo_primary') {
            $pid = (int)($_POST['photo_id'] ?? 0);
            $p = q('SELECT item_id FROM item_photos WHERE id = ?', [$pid])->fetch_assoc();
            if (!$p) throw new RuntimeException('Photo not found.');
            run('UPDATE item_photos SET is_primary = 0 WHERE item_id = ?', [(int)$p['item_id']]);
            run('UPDATE item_photos SET is_primary = 1 WHERE id = ?', [$pid]);
            $redirect = 'admin.php?edit=' . (int)$p['item_id'] . '#photos';
        } elseif ($a === 'photo_order') {
            $itemId = (int)($_POST['item_id'] ?? 0);
            foreach ((array)($_POST['photo_sort'] ?? []) as $pid => $sort) {
                run('UPDATE item_photos SET sort_order = ? WHERE id = ? AND item_id = ?', [(int)$sort, (int)$pid, $itemId]);
            }
            $redirect = 'admin.php?edit=' . $itemId . '#photos';
        } elseif ($a === 'photo_replace') {
            $pid = (int)($_POST['photo_id'] ?? 0);
            $p = q('SELECT * FROM item_photos WHERE id = ?', [$pid])->fetch_assoc();
            if (!$p) throw new RuntimeException('Photo not found.');
            if (!empty($_FILES['file']['name'])) {
                $path = save_image_upload($_FILES['file']);
                if ($path) {
                    run('UPDATE item_photos SET file_path = ? WHERE id = ?', [$path, $pid]);
                    delete_file_if_unused($p['file_path']);
                }
            }
            $redirect = 'admin.php?edit=' . (int)$p['item_id'] . '#photos';
        } elseif ($a === 'photo_upload') {
            $itemId = (int)($_POST['item_id'] ?? 0);
            if ($itemId && !empty($_FILES['photos']['name']) && is_array($_FILES['photos']['name'])) {
                $count = count($_FILES['photos']['name']);
                for ($i = 0; $i < $count; $i++) {
                    $file = ['name' => $_FILES['photos']['name'][$i], 'type' => $_FILES['photos']['type'][$i], 'tmp_name' => $_FILES['photos']['tmp_name'][$i], 'error' => $_FILES['photos']['error'][$i], 'size' => $_FILES['photos']['size'][$i]];
                    $path = save_image_upload($file);
                    if ($path) run('INSERT INTO item_photos(item_id, file_path, alt_text, sort_order, is_primary) VALUES(?,?,?,?,0)', [$itemId, $path, '', 100 + $i]);
                }
                $hasPrimary = q('SELECT id FROM item_photos WHERE item_id = ? AND is_primary = 1 LIMIT 1', [$itemId])->fetch_assoc();
                if (!$hasPrimary) {
                    $first = q('SELECT id FROM item_photos WHERE item_id = ? ORDER BY sort_order, id LIMIT 1', [$itemId])->fetch_assoc();
                    if ($first) run('UPDATE item_photos SET is_primary = 1 WHERE id = ?', [(int)$first['id']]);
                }
            }
            $redirect = 'admin.php?edit=' . $itemId . '#photos';
        } elseif ($a === 'category_image') {
            $cid = (int)($_POST['id'] ?? 0);
            $c = q('SELECT image FROM categories WHERE id = ?', [$cid])->fetch_assoc();
            if ($c && !empty($_FILES['image']['name'])) {
                $path = save_image_upload($_FILES['image']);
                if ($path) {
                    run('UPDATE categories SET image = ? WHERE id = ?', [$path, $cid]);
                    delete_file_if_unused($c['image']);
                }
            }
            $redirect = 'admin.php#categories';
        } elseif ($a === 'category_image_delete') {
            $cid = (int)($_POST['id'] ?? 0);
            $c = q('SELECT image FROM categories WHERE id = ?', [$cid])->fetch_assoc();
            if ($c) {
                run("UPDATE categories SET image = '' WHERE id = ?", [$cid]);
                delete_file_if_unused($c['image']);
            }
            $redirect = 'admin.php#categories';
        } elseif ($a === 'delete_item') {
            $delId = (int)($_POST['id'] ?? 0);
            $delPhotos = [];
            foreach (q('SELECT file_path FROM item_photos WHERE item_id = ?', [$delId]) as $p) $delPhotos[] = $p['file_path'];
            run('DELETE FROM items WHERE id = ?', [$delId]);
            foreach ($delPhotos as $path) delete_file_if_unused($path);
            $redirect = 'admin.php';
        } elseif ($a === 'save_category') {
            $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
            $slug = trim((string)($_POST['slug'] ?? ''));
            $description = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 255);
            $sort = (int)($_POST['sort_order'] ?? 0);
            $active = isset($_POST['is_active']) ? 1 : 0;
            if ($name === '') throw new RuntimeException('Enter a category name.');
            $slug = $slug === '' ? unique_slug($name, 'categories') : unique_slug($slug, 'categories');
            $image = '';
            if (!empty($_FILES['image']['name'])) $image = save_image_upload($_FILES['image']) ?? '';
            run('INSERT INTO categories(name, slug, description, image, sort_order, is_active) VALUES(?,?,?,?,?,?)', [$name, $slug, $description, $image, $sort, $active]);
            $redirect = 'admin.php#categories';
        } elseif ($a === 'toggle_category') {
            $id = (int)($_POST['id'] ?? 0);
            $c = q('SELECT is_active FROM categories WHERE id = ?', [$id])->fetch_assoc();
            if ($c) run('UPDATE categories SET is_active = ? WHERE id = ?', [$c['is_active'] ? 0 : 1, $id]);
            $redirect = 'admin.php#categories';
        } elseif ($a === 'status') {
            $status = (string)($_POST['status'] ?? 'new');
            if (!in_array($status, ['new', 'contacted', 'completed'], true)) throw new RuntimeException('Invalid status.');
            run('UPDATE requests SET status = ? WHERE id = ?', [$status, (int)($_POST['id'] ?? 0)]);
            $redirect = 'admin.php#requests';
        } elseif ($a === 'change_password') {
            $current = (string)($_POST['current'] ?? '');
            $new = (string)($_POST['new'] ?? '');
            $confirm = (string)($_POST['confirm'] ?? '');
            $row = q('SELECT password_hash FROM admin_users WHERE id = ?', [(int)$admin['id']])->fetch_assoc();
            if (!$row || !password_verify($current, $row['password_hash'])) throw new RuntimeException('Current password is wrong.');
            if (strlen($new) < 8) throw new RuntimeException('New password must be at least 8 characters.');
            if ($new !== $confirm) throw new RuntimeException('New passwords do not match.');
            run('UPDATE admin_users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), (int)$admin['id']]);
            $notice = 'Password changed.';
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
    if ($redirect && $error === '') { header('Location: ' . $redirect); exit; }
}

$counts = [
    'items' => (int)q('SELECT COUNT(*) FROM items')->fetch_row()[0],
    'active_items' => (int)q('SELECT COUNT(*) FROM items WHERE is_active = 1')->fetch_row()[0],
    'out_of_stock' => (int)q('SELECT COUNT(*) FROM item_variants WHERE is_active = 1 AND stock <= 0')->fetch_row()[0],
    'new_requests' => (int)q("SELECT COUNT(*) FROM requests WHERE status = 'new'")->fetch_row()[0],
    'requests' => (int)q('SELECT COUNT(*) FROM requests')->fetch_row()[0],
];
$categories = q('SELECT c.*, (SELECT COUNT(*) FROM items i WHERE i.category_id = c.id) AS item_count FROM categories c ORDER BY c.sort_order, c.name')->fetch_all(MYSQLI_ASSOC);
$editId = (int)($_GET['edit'] ?? 0);
$x = ['id' => 0, 'category_id' => 0, 'name' => '', 'slug' => '', 'description' => '', 'price' => '', 'compare_at_price' => '', 'is_active' => 1, 'is_featured' => 0, 'sort_order' => 0];
$variantRows = [];
$photoRows = [];
if ($editId) {
    $found = q('SELECT * FROM items WHERE id = ?', [$editId])->fetch_assoc();
    if ($found) {
        $x = $found;
        $variantRows = q('SELECT * FROM item_variants WHERE item_id = ? ORDER BY size, color, id', [$editId])->fetch_all(MYSQLI_ASSOC);
        $photoRows = q('SELECT * FROM item_photos WHERE item_id = ? ORDER BY is_primary DESC, sort_order, id', [$editId])->fetch_all(MYSQLI_ASSOC);
    }
}
for ($i = 0; $i < 3; $i++) $variantRows[] = ['id' => 0, 'size' => '', 'color' => '', 'price' => '', 'stock' => 0, 'is_active' => 1];
head('Admin');
?>
<section class="section">
  <div class="admin-head"><div><h1>Admin</h1><p class="muted">Signed in as <?= e($admin['display_name'] !== '' ? $admin['display_name'] : $admin['username']) ?></p></div><form method="post"><?= token() ?><button class="btn ghost" name="action" value="logout">Log out</button></form></div>
  <?php if ($error !== '') echo '<p class="error">' . e($error) . '</p>'; ?>
  <?php if ($notice !== '') echo '<p class="ok">' . e($notice) . '</p>'; ?>

  <div class="stats">
    <div class="stat"><b><?= (int)$counts['items'] ?></b><span>Items</span></div>
    <div class="stat"><b><?= (int)$counts['active_items'] ?></b><span>Visible</span></div>
    <div class="stat"><b><?= (int)$counts['out_of_stock'] ?></b><span>Out of stock</span></div>
    <div class="stat"><b><?= (int)$counts['new_requests'] ?></b><span>New requests</span></div>
    <div class="stat"><b><?= (int)$counts['requests'] ?></b><span>Total requests</span></div>
  </div>

  <h2 id="settings">Shop settings</h2>
  <form method="post" enctype="multipart/form-data" class="box wide"><?= token() ?><input type="hidden" name="action" value="save_settings">
    <div class="form-grid">
      <label>Shop name <input name="shop_name" value="<?= e(shop_name()) ?>" required maxlength="120"></label>
      <label>WhatsApp number <input name="whatsapp" value="<?= e(whatsapp_number()) ?>" placeholder="233XXXXXXXXX" maxlength="30"></label>
      <label>Gmail address <input name="gmail" type="email" value="<?= e(gmail_address()) ?>" maxlength="180"></label>
      <label>Notification email <input name="mail_to" type="email" value="<?= e(setting('mail_to', '')) ?>" maxlength="180" placeholder="defaults to Gmail"></label>
      <label>Gmail app password <input name="gmail_app_password" type="password" autocomplete="new-password" placeholder="<?= gmail_app_password() !== '' ? 'Saved — leave blank to keep' : '16-character app password' ?>"></label>
    </div>
    <p class="muted">The app password is stored in the database and never shown here. <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">Create one in Google Account → Security → App passwords</a>.</p>
    <label>Home banner image <input type="file" name="hero_image" accept="image/jpeg,image/png,image/webp"></label>
    <?php $heroCurrent = setting('hero_image', ''); if ($heroCurrent !== ''): ?><div class="photo"><img src="<?= e(img_url($heroCurrent)) ?>" alt="Current banner"><label class="check"><input type="checkbox" name="hero_image_delete" value="1"> Remove banner image</label></div><?php endif; ?>
    <button class="btn">Save settings</button>
  </form>

  <h2 id="item-form"><?= $x['id'] ? 'Edit item' : 'Add item' ?></h2>
  <form method="post" enctype="multipart/form-data" class="box wide"><?= token() ?><input type="hidden" name="action" value="save_item"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
    <div class="form-grid">
      <label>Category <select name="category_id" required><?php foreach ($categories as $c) echo '<option value="' . (int)$c['id'] . '"' . ((int)$x['category_id'] === (int)$c['id'] ? ' selected' : '') . '>' . e($c['name']) . ($c['is_active'] ? '' : ' (hidden)') . '</option>'; ?></select></label>
      <label>Name <input name="name" value="<?= e($x['name']) ?>" required maxlength="180"></label>
      <label>Slug <input name="slug" value="<?= e($x['slug']) ?>" maxlength="200" placeholder="auto"></label>
      <label>Price <input name="price" type="number" step="0.01" min="0" value="<?= e($x['price']) ?>" required></label>
      <label>Compare price <input name="compare_at_price" type="number" step="0.01" min="0" value="<?= e($x['compare_at_price']) ?>"></label>
      <label>Sort order <input name="sort_order" type="number" value="<?= (int)$x['sort_order'] ?>"></label>
    </div>
    <label>Description <textarea name="description" rows="4"><?= e($x['description']) ?></textarea></label>
    <div class="checks"><label><input type="checkbox" name="is_active"<?= $x['is_active'] ? ' checked' : '' ?>> Visible in shop</label><label><input type="checkbox" name="is_featured"<?= $x['is_featured'] ? ' checked' : '' ?>> Featured</label></div>

    <h3>Sizes / colours / stock</h3>
    <div class="variant-head"><span>Size</span><span>Colour</span><span>Price override</span><span>Stock</span><span>Active</span><span>Delete</span></div>
    <?php foreach ($variantRows as $i => $v): ?>
      <div class="variant-row">
        <input type="hidden" name="v_id[<?= $i ?>]" value="<?= (int)$v['id'] ?>">
        <input name="v_size[<?= $i ?>]" value="<?= e($v['size']) ?>" placeholder="e.g. M">
        <input name="v_color[<?= $i ?>]" value="<?= e($v['color']) ?>" placeholder="e.g. Black">
        <input name="v_price[<?= $i ?>]" type="number" step="0.01" min="0" value="<?= e($v['price']) ?>" placeholder="same">
        <input name="v_stock[<?= $i ?>]" type="number" min="0" value="<?= (int)$v['stock'] ?>">
        <label class="check"><input type="checkbox" name="v_active[<?= $i ?>]" value="1"<?= $v['is_active'] ? ' checked' : '' ?>></label>
        <label class="check"><input type="checkbox" name="v_delete[<?= $i ?>]" value="1"></label>
      </div>
    <?php endforeach; ?>

    <h3>Photos</h3>
    <?php if ($photoRows): ?><div class="photo-grid"><?php foreach ($photoRows as $p): ?><div class="photo"><img src="<?= e(img_url($p['file_path'])) ?>" alt="<?= e($p['alt_text']) ?>"><label class="check"><input type="radio" name="primary" value="p<?= (int)$p['id'] ?>"<?= $p['is_primary'] ? ' checked' : '' ?>> Primary</label><label class="check"><input type="checkbox" name="photo_delete[<?= (int)$p['id'] ?>]" value="1"> Delete</label></div><?php endforeach; ?></div><?php endif; ?>
    <label>Add photos <input type="file" name="photos[]" id="itemPhotos" accept="image/jpeg,image/png,image/webp" multiple></label>
    <div class="photo-preview" id="photoPreview"></div>
    <p class="muted">JPG, PNG or WEBP, max 5 MB each. Changes apply when you save the item.</p>
    <button class="btn">Save item</button>
  </form>

  <?php if ($x['id'] && $photoRows): ?>
  <h3 id="photos">Quick photo tools</h3>
  <p class="muted">These actions apply immediately.</p>
  <div class="photo-grid">
    <?php foreach ($photoRows as $p): ?>
      <div class="photo">
        <img src="<?= e(img_url($p['file_path'])) ?>" alt="<?= e($p['alt_text']) ?>">
        <div class="photo-actions">
          <form method="post" class="inline"><?= token() ?><input type="hidden" name="action" value="photo_primary"><input type="hidden" name="photo_id" value="<?= (int)$p['id'] ?>"><button class="btn small">Make main</button></form>
          <form method="post" enctype="multipart/form-data" class="inline"><?= token() ?><input type="hidden" name="action" value="photo_replace"><input type="hidden" name="photo_id" value="<?= (int)$p['id'] ?>"><input type="file" name="file" accept="image/jpeg,image/png,image/webp" required><button class="btn small">Replace</button></form>
          <form method="post" onsubmit="return confirm('Delete this photo?')"><?= token() ?><input type="hidden" name="action" value="photo_delete"><input type="hidden" name="photo_id" value="<?= (int)$p['id'] ?>"><button class="btn small danger">Delete</button></form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <form method="post" enctype="multipart/form-data" class="box"><?= token() ?><input type="hidden" name="action" value="photo_upload"><input type="hidden" name="item_id" value="<?= (int)$x['id'] ?>"><label>Add more photos <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple></label><button class="btn">Upload photos</button></form>
  <form method="post" class="box"><?= token() ?><input type="hidden" name="action" value="photo_order"><input type="hidden" name="item_id" value="<?= (int)$x['id'] ?>"><h3>Photo order</h3><div class="photo-order"><?php foreach ($photoRows as $p): ?><label><?= e($p['alt_text'] !== '' ? $p['alt_text'] : 'Photo ' . (int)$p['id']) ?> <input type="number" name="photo_sort[<?= (int)$p['id'] ?>]" value="<?= (int)$p['sort_order'] ?>"></label><?php endforeach; ?></div><button class="btn small">Save order</button></form>
  <?php endif; ?>

  <h2>Items</h2>
  <div class="admin-list">
    <?php foreach (q('SELECT i.*, c.name AS category_name, (SELECT COUNT(*) FROM item_variants v WHERE v.item_id = i.id AND v.is_active = 1 AND v.stock > 0) AS available, (SELECT COUNT(*) FROM item_variants v WHERE v.item_id = i.id AND v.is_active = 1) AS variant_count FROM items i JOIN categories c ON c.id = i.category_id ORDER BY i.id DESC') as $i): ?>
      <div class="admin-row"><div><b><?= e($i['name']) ?></b><span><?= e($i['category_name']) ?> · <?= money($i['price']) ?> · <?= (int)$i['available'] ?>/<?= (int)$i['variant_count'] ?> options in stock<?= $i['is_active'] ? '' : ' · hidden' ?><?= $i['is_featured'] ? ' · featured' : '' ?></span></div><div class="admin-actions"><a class="btn small" href="admin.php?edit=<?= (int)$i['id'] ?>">Edit</a><form method="post" onsubmit="return confirm('Delete this item?')"><?= token() ?><input type="hidden" name="id" value="<?= (int)$i['id'] ?>"><button class="btn small danger" name="action" value="delete_item">Delete</button></form></div></div>
    <?php endforeach; ?>
    <?php if (!q('SELECT id FROM items LIMIT 1')->fetch_assoc()) echo '<p>No items yet.</p>'; ?>
  </div>

  <h2 id="categories">Categories</h2>
  <form method="post" enctype="multipart/form-data" class="box"><?= token() ?><input type="hidden" name="action" value="save_category"><div class="form-grid"><label>Name <input name="name" required maxlength="120"></label><label>Slug <input name="slug" maxlength="140" placeholder="auto"></label><label>Sort <input name="sort_order" type="number" value="0"></label></div><label>Description <input name="description" maxlength="255"></label><label>Image <input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label><label class="check"><input type="checkbox" name="is_active" value="1" checked> Active</label><button class="btn">Add category</button></form>
  <div class="admin-list">
    <?php foreach ($categories as $c): ?><div class="admin-row"><div><b><?= e($c['name']) ?></b><span><?= e($c['slug']) ?> · <?= (int)$c['item_count'] ?> items<?= $c['is_active'] ? '' : ' · hidden' ?></span><?php if ($c['image'] !== ''): ?><img class="cat-thumb" src="<?= e(img_url($c['image'])) ?>" alt="<?= e($c['name']) ?> image"><?php endif; ?></div><div class="admin-actions"><form method="post" enctype="multipart/form-data" class="inline"><?= token() ?><input type="hidden" name="action" value="category_image"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="file" name="image" accept="image/jpeg,image/png,image/webp" required><button class="btn small">Image</button></form><?php if ($c['image'] !== ''): ?><form method="post" onsubmit="return confirm('Remove category image?')"><?= token() ?><input type="hidden" name="action" value="category_image_delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn small">Remove img</button></form><?php endif; ?><form method="post"><?= token() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn small" name="action" value="toggle_category"><?= $c['is_active'] ? 'Hide' : 'Show' ?></button></form></div></div><?php endforeach; ?>
  </div>

  <h2 id="requests">Requests</h2>
  <?php foreach (q('SELECT * FROM requests ORDER BY id DESC LIMIT 100') as $r): $items = q('SELECT * FROM request_items WHERE request_id = ? ORDER BY id', [(int)$r['id']])->fetch_all(MYSQLI_ASSOC); ?>
    <div class="box request">
      <p><b>#<?= (int)$r['id'] ?> <?= e($r['customer_name']) ?></b> · <a href="tel:<?= e($r['phone']) ?>"><?= e($r['phone']) ?></a> · <?= e($r['location']) ?> · <?= e($r['created']) ?></p>
      <ul><?php foreach ($items as $ri) echo '<li>' . (int)$ri['quantity'] . ' x ' . e($ri['item_name']) . ($ri['variant_label'] !== '' ? ' (' . e($ri['variant_label']) . ')' : '') . ' — ' . money($ri['line_total']) . '</li>'; if (!$items && $r['items_snapshot']) echo '<li>' . nl2br(e($r['items_snapshot'])) . '</li>'; ?></ul>
      <p>Total: <b><?= money($r['total']) ?></b><?= $r['note'] !== '' ? ' · Note: ' . e($r['note']) : '' ?></p>
      <form method="post" class="inline"><?= token() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select name="status"><?php foreach (['new', 'contacted', 'completed'] as $s) echo '<option value="' . $s . '"' . ($r['status'] === $s ? ' selected' : '') . '>' . ucfirst($s) . '</option>'; ?></select><button class="btn small" name="action" value="status">Update</button></form>
    </div>
  <?php endforeach; ?>
  <?php if (!q('SELECT id FROM requests LIMIT 1')->fetch_assoc()) echo '<p>No requests yet.</p>'; ?>

  <h2 id="account">Account</h2>
  <form method="post" class="box narrow"><?= token() ?><input type="hidden" name="action" value="change_password"><h3>Change password</h3><input type="password" name="current" placeholder="Current password" required><input type="password" name="new" placeholder="New password (min 8)" required minlength="8"><input type="password" name="confirm" placeholder="Repeat new password" required minlength="8"><button class="btn">Change password</button></form>
</section>
<script>
const photoInput = document.getElementById('itemPhotos');
const photoPreview = document.getElementById('photoPreview');
if (photoInput && photoPreview) {
  photoInput.addEventListener('change', () => {
    photoPreview.innerHTML = '';
    [...photoInput.files].forEach(f => {
      if (!f.type.startsWith('image/')) return;
      const img = document.createElement('img');
      img.src = URL.createObjectURL(f);
      img.alt = f.name;
      photoPreview.appendChild(img);
    });
  });
}
</script>
<?php foot(false);
