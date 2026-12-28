<?php require 'config.php';
$slug = trim((string)($_GET['slug'] ?? ''));
$id = (int)($_GET['id'] ?? 0);
$item = null;
if ($slug !== '') {
    $item = q('SELECT i.*, c.name AS category_name, c.slug AS category_slug FROM items i JOIN categories c ON c.id = i.category_id WHERE i.slug = ? AND i.is_active = 1', [$slug])->fetch_assoc();
} elseif ($id) {
    $item = q('SELECT i.*, c.name AS category_name, c.slug AS category_slug FROM items i JOIN categories c ON c.id = i.category_id WHERE i.id = ? AND i.is_active = 1', [$id])->fetch_assoc();
}
if (!$item) {
    http_response_code(404);
    head('Not found');
    echo '<section class="section"><h1>Item not found</h1><p><a class="btn" href="shop.php">Back to shop</a></p></section>';
    foot();
    exit;
}
$photos = q('SELECT * FROM item_photos WHERE item_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC', [$item['id']])->fetch_all(MYSQLI_ASSOC);
$variants = q('SELECT * FROM item_variants WHERE item_id = ? AND is_active = 1 ORDER BY size, color', [$item['id']])->fetch_all(MYSQLI_ASSOC);
$inStock = false;
foreach ($variants as $v) if ((int)$v['stock'] > 0) { $inStock = true; break; }
$basePrice = (float)$item['price'];
head($item['name']);
$main = product_photo(['photo_path' => $photos[0]['file_path'] ?? '', 'category_slug' => $item['category_slug']]);
?>
<nav class="crumbs"><a href="index.php">Home</a><span>/</span><a href="shop.php">Shop</a><span>/</span><a href="shop.php?cat=<?= e($item['category_slug']) ?>"><?= e($item['category_name']) ?></a><span>/</span><span><?= e($item['name']) ?></span></nav>
<section class="product">
  <div class="product-media">
    <img id="mainImg" src="<?= e($main) ?>" alt="<?= e($item['name']) ?>">
    <?php if (count($photos) > 1): ?>
      <div class="thumbs">
        <?php foreach ($photos as $p): ?>
          <button type="button" class="thumb" data-src="<?= e($p['file_path']) ?>"><img src="<?= e($p['file_path']) ?>" alt="<?= e($p['alt_text'] !== '' ? $p['alt_text'] : $item['name']) ?>"></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="product-info">
    <span class="cat"><?= e($item['category_name']) ?></span>
    <h1><?= e($item['name']) ?></h1>
    <p class="price big"><?php if ($item['compare_at_price'] !== null): ?><s><?= money($item['compare_at_price']) ?></s> <?php endif; ?><b id="price"><?= money($item['price']) ?></b></p>
    <p><?= nl2br(e($item['description'])) ?></p>
    <?php if (!$variants): ?>
      <p class="error">This item is not available right now.</p>
    <?php elseif (!$inStock): ?>
      <p class="error">Out of stock</p>
    <?php else: ?>
      <form method="post" action="bag.php" class="buy-form"><?= token() ?><input type="hidden" name="action" value="add"><input type="hidden" name="variant_id" id="variant_id" value="">
        <div class="variant-pickers" id="variantPickers"></div>
        <label>Quantity <input type="number" name="qty" id="qty" min="1" max="99" value="1"></label>
        <p id="stockMsg" class="muted"></p>
        <button class="btn" id="addBtn">Add to bag</button>
      </form>
    <?php endif; ?>
  </div>
</section>
<script>
const variants = <?= json_encode(array_map(function ($v) use ($basePrice) {
    return ['id' => (int)$v['id'], 'size' => $v['size'], 'color' => $v['color'], 'price' => $v['price'] !== null ? (float)$v['price'] : $basePrice, 'stock' => (int)$v['stock']];
}, $variants)) ?>;
const money = <?= json_encode(CURRENCY) ?>;
function fmt(n) { return money + Number(n).toFixed(2); }
const pickers = document.getElementById('variantPickers');
const vid = document.getElementById('variant_id');
const stockMsg = document.getElementById('stockMsg');
const priceEl = document.getElementById('price');
const qty = document.getElementById('qty');
const addBtn = document.getElementById('addBtn');
const sizes = [...new Set(variants.map(v => v.size).filter(s => s !== ''))];
const colors = [...new Set(variants.map(v => v.color).filter(c => c !== ''))];
function el(tag, attrs) { const e = document.createElement(tag); for (const k in attrs) e.setAttribute(k, attrs[k]); return e; }
let sizeSel, colorSel;
if (sizes.length) {
    const l = el('label', {});
    const s = el('select', { id: 'sizeSel' });
    const o0 = el('option', { value: '' }); o0.textContent = 'Choose size'; s.appendChild(o0);
    sizes.forEach(x => { const o = el('option', { value: x }); o.textContent = x; s.appendChild(o); });
    l.appendChild(document.createTextNode('Size ')); l.appendChild(s); pickers.appendChild(l); sizeSel = s;
}
if (colors.length) {
    const l = el('label', {});
    const c = el('select', { id: 'colorSel' });
    const o0 = el('option', { value: '' }); o0.textContent = 'Choose colour'; c.appendChild(o0);
    colors.forEach(x => { const o = el('option', { value: x }); o.textContent = x; c.appendChild(o); });
    l.appendChild(document.createTextNode('Colour ')); l.appendChild(c); pickers.appendChild(l); colorSel = c;
}
function current() { return variants.find(v => (!sizeSel || v.size === sizeSel.value) && (!colorSel || v.color === colorSel.value)); }
function update() {
    const v = current();
    if (!v) { vid.value = ''; stockMsg.textContent = 'Choose an option'; addBtn.disabled = true; return; }
    vid.value = v.id;
    priceEl.textContent = fmt(v.price);
    const max = Math.min(99, v.stock);
    qty.max = max;
    if (+qty.value > max) qty.value = max;
    stockMsg.textContent = v.stock > 0 ? v.stock + ' in stock' : 'Out of stock';
    addBtn.disabled = v.stock < 1;
}
if (sizeSel) sizeSel.onchange = update;
if (colorSel) colorSel.onchange = update;
qty.oninput = update;
update();
document.querySelectorAll('.thumb').forEach(b => b.onclick = () => { document.getElementById('mainImg').src = b.dataset.src; });
</script>
<?php foot();
