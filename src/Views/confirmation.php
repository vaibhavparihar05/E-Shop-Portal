<?php /** @var int $orderId */ ?>
<div class="empty-state success-state">
  <h1>Order placed</h1>
  <p>Your order <strong>#<?= e($orderId) ?></strong> has been recorded. Track its status under My orders.</p>
  <p><a class="btn btn-primary" href="/orders">View my orders</a> <a class="btn btn-ghost" href="/catalog">Continue shopping</a></p>
</div>
