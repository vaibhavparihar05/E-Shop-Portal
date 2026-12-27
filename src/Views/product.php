<?php /** @var array $product */ ?>
<p><a href="/catalog">← Back to catalog</a></p>
<section class="product-detail">
  <div class="product-media large"><span class="product-initial"><?= e(mb_substr((string) $product['name'], 0, 1)) ?></span></div>
  <div>
    <p class="eyebrow"><?= e($product['category_name']) ?> · <?= e($product['brand']) ?></p>
    <h1><?= e($product['name']) ?></h1>
    <p class="price large-price"><?= e(format_inr($product['price'])) ?> <small class="muted">GST included</small></p>
    <p><?= e($product['description']) ?></p>
    <?php if ((int) $product['stock'] > 0): ?>
      <p class="stock in-stock">In stock — <?= e($product['stock']) ?> available</p>
      <form method="post" action="/cart/add" class="qty-form" data-add-to-cart>
        <?= csrf_field() ?>
        <input type="hidden" name="product_id" value="<?= e($product['id']) ?>">
        <label>Quantity <input type="number" name="quantity" value="1" min="1" max="10"></label>
        <button class="btn btn-primary" type="submit">Add to cart</button>
      </form>
    <?php else: ?>
      <p class="stock out-stock">Out of stock</p>
    <?php endif; ?>
    <?php $returnTo = '/product/' . (int) $product['id'];
          require __DIR__ . '/partials/wishlist_button.php'; ?>
    <ul class="trust-list">
      <li>Free shipping above ₹999</li>
      <li>COD, UPI or card recorded at checkout (demo — no gateway)</li>
      <li>Order tracking under “My orders”</li>
    </ul>
  </div>
</section>
