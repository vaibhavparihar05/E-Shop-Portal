<?php /** @var array $orders */ ?>
<h1>My orders</h1>
<?php if ($orders === []): ?>
  <div class="empty-state"><h2>No orders yet</h2><p>When you place an order it will appear here.</p><a class="btn btn-primary" href="/catalog">Browse catalog</a></div>
<?php else: ?>
  <?php foreach ($orders as $order): ?>
    <section class="card order-card">
      <header>
        <strong>Order #<?= e($order['id']) ?></strong>
        <span class="status status-<?= e($order['status']) ?>"><?= e(ucfirst($order['status'])) ?></span>
        <span class="muted"><?= e($order['created_at']) ?> · <?= e(strtoupper($order['payment_method'])) ?></span>
      </header>
      <ul>
        <?php foreach ($order['items'] as $item): ?>
          <li><?= e($item['product_name']) ?> × <?= e($item['quantity']) ?> — <?= e(format_inr($item['unit_price'] * $item['quantity'])) ?></li>
        <?php endforeach; ?>
      </ul>
      <p class="muted">Deliver to: <?= e($order['address']) ?> — <?= e($order['pincode']) ?></p>
      <?php $timeline = $order['timeline']; require __DIR__ . '/partials/order_timeline.php'; ?>
      <p><strong>Total: <?= e(format_inr($order['total'])) ?></strong>
        · <a href="/orders/<?= e($order['id']) ?>/invoice">View / print invoice</a></p>
    </section>
  <?php endforeach; ?>
<?php endif; ?>
