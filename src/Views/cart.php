<?php /** @var array $lines @var array $totals @var string $couponCode @var array $coupons @var int $loyaltyPoints */ ?>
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
    <?php if ($totals['coupon_code'] !== null): ?>
      <p class="coupon-applied">Coupon <strong><?= e($totals['coupon_code']) ?></strong> applied
        — <?= e($coupons[$totals['coupon_code']]['description'] ?? '') ?></p>
      <form method="post" action="/cart/coupon/remove" class="inline-form">
        <?= csrf_field() ?><button class="btn btn-ghost" type="submit">Remove coupon</button>
      </form>
    <?php else: ?>
      <form method="post" action="/cart/coupon" class="coupon-form">
        <?= csrf_field() ?>
        <label class="sr-only" for="coupon-code">Coupon code</label>
        <input id="coupon-code" name="coupon_code" value="<?= e($couponCode) ?>"
               placeholder="Coupon code" autocomplete="off" maxlength="32">
        <button class="btn" type="submit">Apply</button>
      </form>
      <?php if ($totals['coupon_error'] !== null): ?>
        <p class="field-error"><?= e($totals['coupon_error']) ?></p>
      <?php endif; ?>
      <p class="muted coupon-hint">Demo coupons:
        <?php foreach ($coupons as $code => $coupon): ?>
          <code><?= e($code) ?></code> (<?= e($coupon['description']) ?>)<?php endforeach; ?>
      </p>
    <?php endif; ?>
    <?php if (current_user() === null): ?>
      <p class="muted">Sign in to earn and redeem <a href="/loyalty">loyalty points</a>
      (5 points per ₹100, credited on delivery).</p>
    <?php elseif ($totals['loyalty_points_redeemed'] > 0): ?>
      <p class="coupon-applied"><strong><?= e(number_format($totals['loyalty_points_redeemed'])) ?>
        loyalty points</strong> applied (−<?= e(format_inr($totals['loyalty_discount'])) ?>)</p>
      <form method="post" action="/cart/loyalty/remove" class="inline-form">
        <?= csrf_field() ?><button class="btn btn-ghost" type="submit">Remove points</button>
      </form>
    <?php else: ?>
      <form method="post" action="/cart/loyalty" class="coupon-form">
        <?= csrf_field() ?>
        <label class="sr-only" for="loyalty-points">Loyalty points to redeem</label>
        <input id="loyalty-points" name="loyalty_points" type="number" min="10" step="1"
               value="<?= e($loyaltyPoints > 0 ? $loyaltyPoints : '') ?>"
               placeholder="Points to redeem" autocomplete="off">
        <button class="btn" type="submit">Redeem</button>
      </form>
      <?php if ($totals['loyalty_error'] !== null): ?>
        <p class="field-error"><?= e($totals['loyalty_error']) ?></p>
      <?php endif; ?>
      <p class="muted coupon-hint">Balance: <?= e(number_format($totals['loyalty_balance'])) ?> points.
        <?php if ($totals['loyalty_max_redeemable'] > 0): ?>
          You can redeem up to <?= e(number_format($totals['loyalty_max_redeemable'])) ?> here
          (20% cap, 1 point = ₹1).
        <?php else: ?>Minimum redemption is 10 points, capped at 20% of the order.<?php endif; ?>
        <a href="/loyalty">Points history</a></p>
    <?php endif; ?>
    <dl>
      <div><dt>Subtotal</dt><dd><?= e(format_inr($totals['subtotal'])) ?></dd></div>
      <?php if ($totals['coupon_discount'] > 0): ?>
        <div class="discount-row"><dt>Coupon discount</dt><dd>−<?= e(format_inr($totals['coupon_discount'])) ?></dd></div>
      <?php endif; ?>
      <?php if ($totals['loyalty_discount'] > 0): ?>
        <div class="discount-row"><dt>Loyalty points (<?= e(number_format($totals['loyalty_points_redeemed'])) ?>)</dt><dd>−<?= e(format_inr($totals['loyalty_discount'])) ?></dd></div>
      <?php endif; ?>
      <div><dt>GST included (18%)</dt><dd><?= e(format_inr($totals['gst_included'])) ?></dd></div>
      <div><dt>Shipping</dt><dd><?= $totals['shipping'] === 0.0 ? 'Free' : e(format_inr($totals['shipping'])) ?></dd></div>
      <div class="summary-total"><dt>Total</dt><dd><?= e(format_inr($totals['total'])) ?></dd></div>
    </dl>
    <?php if ($totals['loyalty_points_to_earn'] > 0): ?>
      <p class="muted">You'll earn <?= e(number_format($totals['loyalty_points_to_earn'])) ?>
      loyalty points on this order, credited when it's delivered.</p>
    <?php endif; ?>
    <a class="btn btn-primary btn-block" href="/checkout">Proceed to checkout</a>
  </section>
<?php endif; ?>
