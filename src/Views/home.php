<?php /** @var array $featured @var array $categories */ ?>
<section class="hero">
  <div>
    <p class="eyebrow">E-Shop Portal v2</p>
    <h1>Phones, TVs, laptops &amp; accessories — a cleaner, safer store.</h1>
    <p>Rebuilt from the original capstone with secure auth, a real cart and checkout,
       admin tooling, tests and CI. Prices include GST; shipping is free above ₹999.</p>
    <p><a class="btn btn-primary" href="/catalog">Browse catalog</a>
       <a class="btn btn-ghost" href="/contact">Talk to us</a></p>
  </div>
  <div class="hero-panel" aria-hidden="true"><span>₹</span><strong>Secure checkout</strong><small>CSRF · hashed passwords · prepared statements</small></div>
</section>

<section>
  <h2>Shop by category</h2>
  <div class="chip-row">
    <?php foreach ($categories as $category): ?>
      <a class="chip" href="/catalog?category=<?= e($category['id']) ?>"><?= e($category['name']) ?></a>
    <?php endforeach; ?>
  </div>
</section>

<section>
  <h2>Featured products</h2>
  <?php if ($featured === []): ?>
    <div class="empty-state"><h3>No featured products yet</h3><p>Seed the database or add products from the admin panel.</p></div>
  <?php else: ?>
    <div class="grid">
      <?php foreach ($featured as $product): ?><?php require __DIR__ . '/partials/product_card.php'; ?><?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
