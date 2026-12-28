<?php require 'config.php';
$search = trim((string)($_GET['q'] ?? ''));
$cat = trim((string)($_GET['cat'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'featured');
$inStock = isset($_GET['in_stock']);
$sorts = [
    'featured' => 'i.is_featured DESC, i.created_at DESC, i.id DESC',
    'new' => 'i.created_at DESC, i.id DESC',
    'price_asc' => 'from_price ASC, i.name ASC',
    'price_desc' => 'from_price DESC, i.name DESC',
    'name' => 'i.name ASC',
];
$order = $sorts[$sort] ?? $sorts['featured'];
$where = ['i.is_active = 1'];
$params = [];
if ($search !== '') {
    $where[] = '(i.name LIKE ? OR i.description LIKE ? OR c.name LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}
if ($cat !== '') { $where[] = 'c.slug = ?'; $params[] = $cat; }
if ($inStock) $where[] = 'EXISTS (SELECT 1 FROM item_variants v WHERE v.item_id = i.id AND v.is_active = 1 AND v.stock > 0)';
$sql = 'SELECT i.*, c.name AS category_name, c.slug AS category_slug, p.file_path AS photo_path, (SELECT MIN(COALESCE(v.price, i.price)) FROM item_variants v WHERE v.item_id = i.id AND v.is_active = 1) AS from_price FROM items i JOIN categories c ON c.id = i.category_id LEFT JOIN item_photos p ON p.item_id = i.id AND p.is_primary = 1 WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $order;
$items = q($sql, $params)->fetch_all(MYSQLI_ASSOC);
$categories = q('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order, name')->fetch_all(MYSQLI_ASSOC);
head('Shop');
?>
<section class="section">
  <h1>Shop</h1>
  <form class="filters card-form" method="get">
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search items">
    <select name="cat"><option value="">All categories</option><?php foreach ($categories as $c) echo '<option value="' . e($c['slug']) . '"' . ($cat === $c['slug'] ? ' selected' : '') . '>' . e($c['name']) . '</option>'; ?></select>
    <select name="sort"><?php foreach (['featured' => 'Featured', 'new' => 'Newest', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name' => 'Name A-Z'] as $k => $l) echo '<option value="' . $k . '"' . ($sort === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select>
    <label class="check"><input type="checkbox" name="in_stock" value="1"<?= $inStock ? ' checked' : '' ?>> In stock only</label>
    <button class="btn">Filter</button>
  </form>
  <p class="muted"><?= count($items) ?> item<?= count($items) === 1 ? '' : 's' ?></p>
  <div class="grid">
    <?php foreach ($items as $pc) { $pc['price'] = $pc['from_price'] !== null ? $pc['from_price'] : $pc['price']; include 'partials/product-card.php'; } ?>
    <?php if (!$items) echo '<p>No items match your filters.</p>'; ?>
  </div>
</section>
<?php foot();
