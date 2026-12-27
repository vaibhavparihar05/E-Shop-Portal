<?php /** @var array $summary @var int $pendingPoints @var array $history @var array $rules */ ?>
<h1>Loyalty points</h1>
<section class="card summary">
  <h2>Your balance</h2>
  <p class="summary-total"><strong><?= e(number_format($summary['balance'])) ?> points</strong>
    <span class="muted">(worth <?= e(format_inr(max(0, $summary['balance']) * $rules['point_value'])) ?>)</span></p>
  <?php if ($pendingPoints > 0): ?>
    <p><?= e(number_format($pendingPoints)) ?> points pending — credited when your order is delivered.</p>
  <?php endif; ?>
  <?php if ($summary['balance'] < 0): ?>
    <p class="field-error">Your balance is negative after a cancellation reversal;
    future earned points will pay it off first.</p>
  <?php endif; ?>
  <?php if ($summary['expiring_soon_points'] > 0): ?>
    <p><?= e(number_format($summary['expiring_soon_points'])) ?> points expire within
    30 days<?php if ($summary['next_expiry'] !== null): ?> (next expiry <?= e(substr($summary['next_expiry'], 0, 10)) ?>)<?php endif; ?>.</p>
  <?php elseif ($summary['next_expiry'] !== null): ?>
    <p class="muted">Next expiry: <?= e(substr($summary['next_expiry'], 0, 10)) ?>.</p>
  <?php endif; ?>
  <?php if ($summary['expired_points'] > 0): ?>
    <p class="muted"><?= e(number_format($summary['expired_points'])) ?> points have expired unused.</p>
  <?php endif; ?>
  <p class="muted">Earn <?= e($rules['earn_per_100']) ?> points per ₹100 of order total,
  credited on delivery. Redeem from <?= e($rules['min_redeem']) ?> points in the cart,
  1 point = <?= e(format_inr($rules['point_value'])) ?>, covering at most
  <?= e((int) round($rules['max_fraction'] * 100)) ?>% of the after-coupon subtotal.
  Points expire <?= e($rules['expiry_days']) ?> days after they are credited;
  cancelling an order reverses its points and refunds any redemption.</p>
  <p><a class="btn btn-primary" href="/catalog">Shop and earn</a>
     <a class="btn" href="/cart">Redeem in cart</a></p>
</section>

<section class="card">
  <h2>History</h2>
  <?php if ($history === []): ?>
    <div class="empty-state"><p>No points activity yet. Points appear here when an
    order is delivered, and redemptions when you spend them at checkout.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Date</th><th>Activity</th><th>Order</th><th>Points</th><th>Expires</th></tr></thead>
      <tbody>
      <?php foreach ($history as $entry): ?>
        <tr>
          <td><?= e($entry['created_at']) ?></td>
          <td><?= e(\App\Services\LoyaltyService::labelFor((string) $entry['type'])) ?>
            <?php if (!empty($entry['description'])): ?><span class="muted">— <?= e($entry['description']) ?></span><?php endif; ?></td>
          <td><?php if (!empty($entry['order_id'])): ?><a href="/orders">#<?= e($entry['order_id']) ?></a><?php else: ?>—<?php endif; ?></td>
          <td><?= (int) $entry['points'] > 0 ? '+' : '' ?><?= e(number_format((int) $entry['points'])) ?></td>
          <td><?= !empty($entry['expires_at']) ? e(substr((string) $entry['expires_at'], 0, 10)) : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
