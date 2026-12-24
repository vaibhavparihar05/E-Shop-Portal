<?php /** @var array $lines @var array $totals */ ?>
<h1>Your cart</h1>
<?php if ($lines === []): ?>
  <div class="empty-state"><h2>Your cart is empty</h2><p>Add something from the catalog.</p><a class="btn btn-primary" href="/catalog">Browse catalog</a></div>
<?php else: ?>
  <form method="post" action="/cart/update">
    <?= csrf_field() ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Product</th><th>Unit price</th><th>Quantity</th><th>Line total</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($lines as $id => $line): ?>
        <tr>
          <td><a href="/product/<?= e($id) ?>"><?= e($line['product']['name']) ?></a></td>
          <td><?= e(format_inr($line['price'])) ?></td>
          <td><label class="sr-only" for="qty-<?= e($id) ?>">Quantity for <?= e($line['product']['name']) ?></label>
              <input id="qty-<?= e($id) ?>" type="number" name="quantities[<?= e($id) ?>]" value="<?= e($line['quantity']) ?>" min="0" max="10"></td>
          <td><?= e(format_inr($line['price'] * $line['quantity'])) ?></td>
          <td>
            <button class="btn btn-ghost" type="submit" form="remove-<?= e($id) ?>">Remove</button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <button class="btn" type="submit">Update quantities</button>
  </form>
  <?php foreach ($lines as $id => $line): ?>
    <form id="remove-<?= e($id) ?>" method="post" action="/cart/remove" class="inline-form">
      <?= csrf_field() ?><input type="hidden" name="product_id" value="<?= e($id) ?>">
    </form>
  <?php endforeach; ?>
  <section class="summary card">
    <h2>Summary</h2>
    <dl>
      <div><dt>Subtotal</dt><dd><?= e(format_inr($totals['subtotal'])) ?></dd></div>
      <div><dt>GST included (18%)</dt><dd><?= e(format_inr($totals['gst_included'])) ?></dd></div>
      <div><dt>Shipping</dt><dd><?= $totals['shipping'] === 0.0 ? 'Free' : e(format_inr($totals['shipping'])) ?></dd></div>
      <div class="summary-total"><dt>Total</dt><dd><?= e(format_inr($totals['total'])) ?></dd></div>
    </dl>
    <a class="btn btn-primary btn-block" href="/checkout">Proceed to checkout</a>
  </section>
<?php endif; ?>
