<?php /** @var int $orderId @var int $pointsToEarn @var int $pointsRedeemed */ ?>
<div class="empty-state success-state">
  <h1>Order placed</h1>
  <p>Your order <strong>#<?= e($orderId) ?></strong> has been recorded. Track its status under My orders.</p>
  <?php if (($pointsRedeemed ?? 0) > 0): ?>
    <p><?= e(number_format($pointsRedeemed)) ?> loyalty points were redeemed on this order.</p>
  <?php endif; ?>
  <?php if (($pointsToEarn ?? 0) > 0): ?>
    <p>You'll earn <strong><?= e(number_format($pointsToEarn)) ?> loyalty points</strong>
    when this order is delivered. <a href="/loyalty">See your points</a></p>
  <?php endif; ?>
  <p><a class="btn btn-primary" href="/orders">View my orders</a> <a class="btn btn-ghost" href="/catalog">Continue shopping</a></p>
</div>
