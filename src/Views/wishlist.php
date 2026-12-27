<?php /** @var array $items */ ?>
<h1>Your wishlist</h1>
<?php if ($items === []): ?>
  <div class="empty-state">
    <h2>Nothing saved yet</h2>
    <p>Tap “Save for later” on any product and it will wait for you here.</p>
    <a class="btn btn-primary" href="/catalog">Browse catalog</a>
  </div>
<?php else: ?>
  <p class="muted"><?= e(count($items)) ?> saved item<?= count($items) === 1 ? '' : 's' ?> — saved in this browser session, no account needed.</p>
  <div class="table-wrap"><table>
    <thead><tr><th>Product</th><th>Price</th><th>Stock</th><th></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $product): ?>
      <tr>
        <td><a href="/product/<?= e($product['id']) ?>"><?= e($product['name']) ?></a></td>
        <td><?= e(format_inr($product['price'])) ?></td>
        <td><?= (int) $product['stock'] > 0 ? 'In stock (' . e($product['stock']) . ')' : 'Out of stock' ?></td>
        <td>
          <?php if ((int) $product['stock'] > 0): ?>
            <form method="post" action="/wishlist/move-to-cart" class="inline-form">
              <?= csrf_field() ?><input type="hidden" name="product_id" value="<?= e($product['id']) ?>">
              <button class="btn btn-primary" type="submit">Move to cart</button>
            </form>
          <?php else: ?>
            <button class="btn" disabled>Unavailable</button>
          <?php endif; ?>
        </td>
        <td>
          <form method="post" action="/wishlist/remove" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="product_id" value="<?= e($product['id']) ?>">
            <button class="btn btn-ghost" type="submit" aria-label="Remove <?= e($product['name']) ?> from wishlist">Remove</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p><a href="/catalog">← Continue shopping</a></p>
<?php endif; ?>
