<?php /** @var array $order @var array $invoice @var array $timeline */ ?>
<section class="card invoice">
  <header class="invoice-head">
    <div>
      <h1>Invoice #<?= e($order['id']) ?></h1>
      <p class="muted">E-Shop Portal · Order placed <?= e($order['created_at']) ?></p>
    </div>
    <span class="status status-<?= e($order['status']) ?>"><?= e(ucfirst($order['status'])) ?></span>
  </header>

  <div class="invoice-meta">
    <div>
      <h2>Billed to</h2>
      <p><?= e($order['customer_name']) ?><br>
      <?= e($order['customer_email']) ?><br>
      <?= e($order['address']) ?> — <?= e($order['pincode']) ?></p>
    </div>
    <div>
      <h2>Payment</h2>
      <p><?= e(strtoupper($order['payment_method'])) ?>
      <?php if ($order['payment_method'] === 'cod'): ?>(pay on delivery)<?php endif; ?><br>
      <span class="muted">Demo store — no real payment was processed.</span></p>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Item</th><th>Unit price</th><th>Qty</th><th>Line total</th></tr>
      </thead>
      <tbody>
        <?php foreach ($invoice['lines'] as $line): ?>
          <tr>
            <td><?= e($line['name']) ?></td>
            <td><?= e(format_inr($line['unit_price'])) ?></td>
            <td><?= e($line['quantity']) ?></td>
            <td><?= e(format_inr($line['line_total'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <dl class="invoice-totals">
    <div><dt>Subtotal</dt><dd><?= e(format_inr($invoice['subtotal'])) ?></dd></div>
    <?php if ($invoice['coupon_discount'] > 0): ?>
      <div class="discount-row">
        <dt>Coupon discount<?php if ($invoice['coupon_code'] !== null): ?> (<?= e($invoice['coupon_code']) ?>)<?php else: ?> (applied at checkout; code not stored)<?php endif; ?></dt>
        <dd>−<?= e(format_inr($invoice['coupon_discount'])) ?></dd>
      </div>
    <?php endif; ?>
    <?php if ($invoice['loyalty_discount'] > 0): ?>
      <div class="discount-row">
        <dt>Loyalty points redeemed (<?= e(number_format($invoice['loyalty_points_redeemed'])) ?>)</dt>
        <dd>−<?= e(format_inr($invoice['loyalty_discount'])) ?></dd>
      </div>
    <?php endif; ?>
    <div><dt>Taxable value</dt><dd><?= e(format_inr($invoice['taxable_value'])) ?></dd></div>
    <div><dt>GST included (<?= e(rtrim(rtrim(number_format($invoice['gst_rate'] * 100, 2), '0'), '.')) ?>%)</dt>
      <dd><?= e(format_inr($invoice['gst_included'])) ?></dd></div>
    <div><dt>Shipping</dt>
      <dd><?= $invoice['shipping'] > 0 ? e(format_inr($invoice['shipping'])) : 'Free' ?></dd></div>
    <div class="summary-total"><dt>Total</dt><dd><?= e(format_inr($invoice['total'])) ?></dd></div>
  </dl>
  <p class="muted">Prices are GST-inclusive; the GST component above is shown for
  transparency and is not added on top.</p>
  <?php if ($invoice['loyalty_state'] !== 'none' && $invoice['loyalty_points_earned'] > 0): ?>
    <p class="muted">Loyalty: <?= e(number_format($invoice['loyalty_points_earned'])) ?> points
    <?= $invoice['loyalty_state'] === 'earned' ? 'credited on delivery'
        : ($invoice['loyalty_state'] === 'pending' ? 'pending, credited on delivery'
        : 'reversed on cancellation') ?>.</p>
  <?php endif; ?>
  <?php if (!$invoice['consistent']): ?>
    <p class="muted">Note: stored order figures do not fully reconcile with the
    item list; totals shown are the stored order totals.</p>
  <?php endif; ?>

  <h2>Order tracking</h2>
  <?php require __DIR__ . '/partials/order_timeline.php'; ?>

  <p class="no-print">
    <button class="btn btn-primary" type="button" data-print>Print invoice</button>
    <a class="btn" href="/orders">Back to my orders</a>
  </p>
</section>
