<?php /** @var array $product */ ?>
<article class="card product-card">
  <a class="product-media" href="/product/<?= e($product['id']) ?>" aria-label="<?= e($product['name']) ?>">
    <span class="product-initial"><?= e(mb_substr((string) $product['name'], 0, 1)) ?></span>
  </a>
  <div class="card-body">
    <p class="eyebrow"><?= e($product['category_name'] ?? '') ?> · <?= e($product['brand'] ?? '') ?></p>
    <h3><a href="/product/<?= e($product['id']) ?>"><?= e($product['name']) ?></a></h3>
    <p class="price"><?= e(format_inr($product['price'])) ?></p>
    <p><?= rating_html($product) ?></p>
    <?php if ((int) $product['stock'] > 0): ?>
      <p class="stock in-stock">In stock (<?= e($product['stock']) ?>)</p>
      <form method="post" action="/cart/add" data-add-to-cart>
        <?= csrf_field() ?>
        <input type="hidden" name="product_id" value="<?= e($product['id']) ?>">
        <button class="btn btn-primary btn-block" type="submit">Add to cart</button>
      </form>
    <?php else: ?>
      <p class="stock out-stock">Out of stock</p>
      <button class="btn btn-block" disabled>Unavailable</button>
    <?php endif; ?>
    <?php $returnTo = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/catalog', PHP_URL_PATH) ?: '/catalog');
          require __DIR__ . '/wishlist_button.php'; ?>
  </div>
</article>
