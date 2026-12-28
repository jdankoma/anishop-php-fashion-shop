<?php
$src = e(product_photo($pc));
$href = 'product.php?slug=' . rawurlencode($pc['slug']);
$isNew = !empty($pc['created_at']) && strtotime($pc['created_at']) > time() - 14 * 86400;
$badge = !empty($pc['is_featured']) ? 'Featured' : ($isNew ? 'New' : '');
?>
<article class="card">
  <a class="card-media" href="<?= $href ?>"><img src="<?= $src ?>" alt="<?= e($pc['name']) ?>" loading="lazy"></a>
  <?php if ($badge !== ''): ?><span class="badge"><?= e($badge) ?></span><?php endif; ?>
  <div class="card-body">
    <span class="cat"><?= e($pc['category_name']) ?></span>
    <h3><a href="<?= $href ?>"><?= e($pc['name']) ?></a></h3>
    <p class="price"><?php if (!empty($pc['compare_at_price'])): ?><s><?= money($pc['compare_at_price']) ?></s> <?php endif; ?><b><?= money($pc['price']) ?></b></p>
    <a class="btn small" href="<?= $href ?>">View item</a>
  </div>
</article>
