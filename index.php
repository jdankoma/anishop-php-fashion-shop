<?php require 'config.php';
head('Home');
$categories = q('SELECT c.*, (SELECT COUNT(*) FROM items i WHERE i.category_id = c.id AND i.is_active = 1) AS item_count FROM categories c WHERE c.is_active = 1 ORDER BY c.sort_order, c.name')->fetch_all(MYSQLI_ASSOC);
$featured = q('SELECT i.*, c.name AS category_name, c.slug AS category_slug, p.file_path AS photo_path FROM items i JOIN categories c ON c.id = i.category_id LEFT JOIN item_photos p ON p.item_id = i.id AND p.is_primary = 1 WHERE i.is_active = 1 AND i.is_featured = 1 ORDER BY i.sort_order, i.created_at DESC LIMIT 8')->fetch_all(MYSQLI_ASSOC);
$new = q('SELECT i.*, c.name AS category_name, c.slug AS category_slug, p.file_path AS photo_path FROM items i JOIN categories c ON c.id = i.category_id LEFT JOIN item_photos p ON p.item_id = i.id AND p.is_primary = 1 WHERE i.is_active = 1 ORDER BY i.created_at DESC, i.id DESC LIMIT 8')->fetch_all(MYSQLI_ASSOC);
$heroItem = $featured[0] ?? $new[0] ?? null;
$heroImage = setting('hero_image', '');
$heroImage = $heroImage !== '' ? img_url($heroImage) : img_url('assets/img/hero.svg');
?>
<section class="hero">
  <div class="hero-copy">
    <p class="eyebrow">New season edit</p>
    <h1>Beauty, fashion &amp; essentials</h1>
    <p>Wigs, clothing, shoes, bags, cosmetics and accessories — request what you love and we will confirm availability quickly.</p>
    <div class="hero-actions"><a class="btn" href="shop.php">Shop now</a><a class="btn ghost" href="#categories">Browse categories</a></div>
  </div>
  <div class="hero-media">
    <div class="hero-frame"><img src="<?= e($heroImage) ?>" alt="<?= e(shop_name()) ?> edit"></div>
    <?php if ($heroItem): ?>
      <a class="hero-card" href="product.php?slug=<?= e($heroItem['slug']) ?>"><img src="<?= e(product_photo($heroItem)) ?>" alt="<?= e($heroItem['name']) ?>"><span><b><?= e($heroItem['name']) ?></b><small><?= money($heroItem['price']) ?></small></span></a>
    <?php endif; ?>
  </div>
</section>

<section id="categories" class="section">
  <h2>Categories</h2>
  <div class="cat-grid">
    <?php foreach ($categories as $c): ?>
      <a class="cat-card cat-<?= e($c['slug']) ?><?= $c['image'] !== '' ? ' has-image' : '' ?>" href="shop.php?cat=<?= e($c['slug']) ?>" data-letter="<?= e(mb_substr($c['name'], 0, 1)) ?>"<?php if ($c['image'] !== ''): ?> style="background-image:url('<?= e(img_url($c['image'])) ?>')"<?php endif; ?>><span><?= e($c['name']) ?></span><small><?= (int)$c['item_count'] ?> items</small><em>Shop now →</em></a>
    <?php endforeach; ?>
    <?php if (!$categories) echo '<p>Categories are coming soon.</p>'; ?>
  </div>
</section>

<section class="section">
  <div class="section-head"><h2>Featured</h2><a href="shop.php">View all</a></div>
  <div class="grid">
    <?php foreach ($featured as $pc) include 'partials/product-card.php'; ?>
    <?php if (!$featured) echo '<p>No featured items yet.</p>'; ?>
  </div>
</section>

<section class="section">
  <div class="section-head"><h2>New arrivals</h2><a href="shop.php?sort=new">View all</a></div>
  <div class="grid">
    <?php foreach ($new as $pc) include 'partials/product-card.php'; ?>
    <?php if (!$new) echo '<p>New items are coming soon.</p>'; ?>
  </div>
</section>
<?php foot();
