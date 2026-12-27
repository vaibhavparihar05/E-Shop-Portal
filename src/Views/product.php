<?php /** @var array $product @var array $reviewSummary @var array $reviews @var int $reviewsPage @var int $reviewsPages @var ?array $ownReview */ ?>
<p><a href="/catalog">← Back to catalog</a></p>
<section class="product-detail">
  <div class="product-media large"><span class="product-initial"><?= e(mb_substr((string) $product['name'], 0, 1)) ?></span></div>
  <div>
    <p class="eyebrow"><?= e($product['category_name']) ?> · <?= e($product['brand']) ?></p>
    <h1><?= e($product['name']) ?></h1>
    <p class="price large-price"><?= e(format_inr($product['price'])) ?> <small class="muted">GST included</small></p>
    <p><?= rating_html($product) ?></p>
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

<section id="reviews" class="reviews">
  <h2>Customer reviews</h2>
  <p><?= rating_html(['review_count' => $reviewSummary['count'], 'review_average' => $reviewSummary['average']]) ?></p>

  <?php if ($reviews === []): ?>
    <div class="empty-state"><h3>No reviews yet</h3><p>Be the first to review this product.</p></div>
  <?php else: ?>
    <ul class="review-list">
      <?php foreach ($reviews as $review): ?>
        <li class="review">
          <p class="review-head">
            <span class="rating" role="img" aria-label="Rated <?= e($review['rating']) ?> out of 5">
              <span aria-hidden="true"><?= e(\App\Services\ReviewService::stars((float) $review['rating'])) ?></span>
            </span>
            <strong><?= e($review['title']) ?></strong>
          </p>
          <p><?= e($review['body']) ?></p>
          <p class="muted">By <?= e($review['reviewer_name']) ?> · <?= e(date('d M Y', strtotime((string) $review['created_at']))) ?></p>
          <?php if (current_user() !== null && (int) current_user()['id'] === (int) $review['user_id']): ?>
            <form method="post" action="/reviews/<?= e($review['id']) ?>/delete">
              <?= csrf_field() ?>
              <button class="btn" type="submit">Delete my review</button>
            </form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($reviewsPages > 1): ?>
      <nav class="pagination" aria-label="Review pages">
        <?php for ($i = 1; $i <= $reviewsPages; $i++): ?>
          <a class="<?= $i === $reviewsPage ? 'current' : '' ?>"
             href="/product/<?= e($product['id']) ?>?reviews_page=<?= e($i) ?>#reviews"><?= e($i) ?></a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>

  <?php if (current_user() === null): ?>
    <p><a href="/login">Sign in</a> to write a review.</p>
  <?php else: ?>
    <form method="post" action="/product/<?= e($product['id']) ?>/reviews" class="form review-form">
      <?= csrf_field() ?>
      <h3><?= $ownReview === null ? 'Write a review' : 'Update your review' ?></h3>
      <label>Your rating
        <select name="rating" required>
          <option value="">Choose stars…</option>
          <?php for ($stars = 5; $stars >= 1; $stars--): ?>
            <option value="<?= e($stars) ?>" <?= $ownReview !== null && (int) $ownReview['rating'] === $stars ? 'selected' : '' ?>>
              <?= e(\App\Services\ReviewService::stars((float) $stars)) ?> (<?= e($stars) ?>)
            </option>
          <?php endfor; ?>
        </select>
      </label>
      <label>Headline
        <input type="text" name="title" maxlength="120" required
               value="<?= e($ownReview['title'] ?? '') ?>" placeholder="Sum it up in a line">
      </label>
      <label>Your review
        <textarea name="body" rows="4" minlength="10" maxlength="2000" required
                  placeholder="What did you like or dislike?"><?= e($ownReview['body'] ?? '') ?></textarea>
      </label>
      <button class="btn btn-primary" type="submit"><?= $ownReview === null ? 'Post review' : 'Update review' ?></button>
      <p class="muted">One review per customer per product — posting again updates yours.</p>
    </form>
  <?php endif; ?>
</section>
