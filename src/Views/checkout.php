<?php /** @var array $lines @var array $totals @var array $errors */ ?>
<h1>Checkout</h1>
<div class="checkout-grid">
  <form class="card form" method="post" action="/checkout">
    <?= csrf_field() ?>
    <label>Delivery address
      <textarea name="address" rows="3" required placeholder="House no., street, city, state"><?= e($_POST['address'] ?? '') ?></textarea>
      <?php if (isset($errors['address'])): ?><small class="field-error"><?= e($errors['address']) ?></small><?php endif; ?>
    </label>
    <label>Pincode
      <input name="pincode" inputmode="numeric" maxlength="6" required value="<?= e($_POST['pincode'] ?? '') ?>">
      <?php if (isset($errors['pincode'])): ?><small class="field-error"><?= e($errors['pincode']) ?></small><?php endif; ?>
    </label>
    <fieldset>
      <legend>Payment method (recorded choice — demo, no gateway)</legend>
      <?php foreach (['cod' => 'Cash on delivery', 'upi' => 'UPI', 'card' => 'Card'] as $value => $label): ?>
        <label class="radio"><input type="radio" name="payment_method" value="<?= e($value) ?>" <?= (($_POST['payment_method'] ?? 'cod') === $value) ? 'checked' : '' ?>> <?= e($label) ?></label>
      <?php endforeach; ?>
      <?php if (isset($errors['payment_method'])): ?><small class="field-error"><?= e($errors['payment_method']) ?></small><?php endif; ?>
    </fieldset>
    <button class="btn btn-primary btn-block" type="submit">Place order · <?= e(format_inr($totals['total'])) ?></button>
  </form>
  <section class="card summary">
    <h2>Order summary</h2>
    <ul class="summary-lines">
      <?php foreach ($lines as $line): ?>
        <li><span><?= e($line['product']['name']) ?> × <?= e($line['quantity']) ?></span><strong><?= e(format_inr($line['price'] * $line['quantity'])) ?></strong></li>
      <?php endforeach; ?>
    </ul>
    <dl>
      <div><dt>Subtotal</dt><dd><?= e(format_inr($totals['subtotal'])) ?></dd></div>
      <?php if ($totals['coupon_discount'] > 0): ?>
        <div class="discount-row"><dt>Coupon <?= e($totals['coupon_code']) ?></dt><dd>−<?= e(format_inr($totals['coupon_discount'])) ?></dd></div>
      <?php elseif ($totals['coupon_code'] !== null): ?>
        <div class="discount-row"><dt>Coupon <?= e($totals['coupon_code']) ?></dt><dd>Applied</dd></div>
      <?php endif; ?>
      <?php if ($totals['loyalty_discount'] > 0): ?>
        <div class="discount-row"><dt>Loyalty points (<?= e(number_format($totals['loyalty_points_redeemed'])) ?>)</dt><dd>−<?= e(format_inr($totals['loyalty_discount'])) ?></dd></div>
      <?php endif; ?>
      <?php if ($totals['coupon_error'] !== null): ?>
        <div><dt>Coupon</dt><dd class="field-error"><?= e($totals['coupon_error']) ?> <a href="/cart">Fix in cart</a></dd></div>
      <?php endif; ?>
      <div><dt>GST included</dt><dd><?= e(format_inr($totals['gst_included'])) ?></dd></div>
      <div><dt>Shipping</dt><dd><?= $totals['shipping'] === 0.0 ? 'Free' : e(format_inr($totals['shipping'])) ?></dd></div>
      <div class="summary-total"><dt>Total</dt><dd><?= e(format_inr($totals['total'])) ?></dd></div>
    </dl>
    <?php if ($totals['loyalty_points_to_earn'] > 0): ?>
      <p class="muted">You'll earn <?= e(number_format($totals['loyalty_points_to_earn'])) ?>
      loyalty points, credited on delivery.</p>
    <?php endif; ?>
  </section>
</div>
