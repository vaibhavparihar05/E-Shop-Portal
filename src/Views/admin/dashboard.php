<?php /** @var array $stats @var int $productCount @var int $userCount @var int $queryCount @var array $recentOrders @var ?array $analytics */ ?>
<h1>Admin dashboard</h1>
<nav class="chip-row" aria-label="Admin">
  <a class="chip" href="/admin/products">Products</a>
  <a class="chip" href="/admin/orders">Orders</a>
  <a class="chip" href="/admin/users">Users</a>
  <a class="chip" href="/admin/queries">Queries</a>
</nav>
<div class="grid stats-grid">
  <section class="card stat"><span>Revenue (non-cancelled)</span><strong><?= e(format_inr($stats['revenue'])) ?></strong></section>
  <section class="card stat"><span>Orders</span><strong><?= e($stats['orders_count']) ?></strong></section>
  <section class="card stat"><span>Products</span><strong><?= e($productCount) ?></strong></section>
  <section class="card stat"><span>Users</span><strong><?= e($userCount) ?></strong></section>
  <section class="card stat"><span>Contact queries</span><strong><?= e($queryCount) ?></strong></section>
</div>
<h2>Recent orders</h2>
<?php if ($recentOrders === []): ?>
  <div class="empty-state"><p>No orders yet.</p></div>
<?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>#</th><th>Customer</th><th>Total</th><th>Status</th><th>Placed</th></tr></thead>
    <tbody>
    <?php foreach ($recentOrders as $order): ?>
      <tr><td><?= e($order['id']) ?></td><td><?= e($order['customer_name']) ?></td>
          <td><?= e(format_inr($order['total'])) ?></td>
          <td><span class="status status-<?= e($order['status']) ?>"><?= e(ucfirst($order['status'])) ?></span></td>
          <td><?= e($order['created_at']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>

<?php if ($analytics !== null): ?>
<h2>Analytics</h2>
<p class="muted">Demo-store figures from recorded orders only — revenue is
non-cancelled order totals by placement day, not payment settlement.
Coupon discount is derived (subtotal + shipping − total); the coupon
code is not stored on orders.</p>
<nav class="chip-row" aria-label="Revenue range">
  <a class="chip" href="/admin?range=7"<?= $analytics['range'] === 7 ? ' aria-current="true"' : '' ?>>Last 7 days</a>
  <a class="chip" href="/admin?range=30"<?= $analytics['range'] === 30 ? ' aria-current="true"' : '' ?>>Last 30 days</a>
</nav>
<div class="grid stats-grid">
  <section class="card stat"><span>Revenue (<?= e($analytics['range']) ?> days)</span>
    <strong><?= e(format_inr($analytics['windowHeadline']['revenue'])) ?></strong></section>
  <section class="card stat"><span>Average order value</span>
    <strong><?= e(format_inr($analytics['windowHeadline']['average_order_value'])) ?></strong></section>
  <section class="card stat"><span>Cancellation rate</span>
    <strong><?= e(number_format($analytics['windowHeadline']['cancellation_rate'], 1)) ?>%</strong></section>
  <section class="card stat"><span>Coupon discount given (all time, derived)</span>
    <strong><?= e(format_inr($analytics['couponDiscount']['total'])) ?></strong>
    <span><?= e($analytics['couponDiscount']['orders_with_discount']) ?> order(s)</span></section>
  <section class="card stat"><span>Review average</span>
    <strong><?= $analytics['reviews']['count'] === 0 ? '—' : e(number_format($analytics['reviews']['average'], 2)) . ' / 5' ?></strong>
    <span><?= e($analytics['reviews']['count']) ?> review(s)</span></section>
</div>

<h3>Revenue by day</h3>
<?php $maxRevenue = max(array_column($analytics['revenueByDay'], 'revenue') + [0]); ?>
<div class="table-wrap"><table>
  <thead><tr><th>Date</th><th>Orders</th><th>Revenue</th><th aria-hidden="true"></th></tr></thead>
  <tbody>
  <?php foreach ($analytics['revenueByDay'] as $day): ?>
    <tr><td><?= e($day['date']) ?></td><td><?= e($day['orders']) ?></td>
        <td><?= e(format_inr($day['revenue'])) ?></td>
        <td><span class="bar" style="width:<?= $maxRevenue > 0 ? e((int) round($day['revenue'] / $maxRevenue * 100)) : 0 ?>%"></span></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>

<h3>Orders by status (all time)</h3>
<div class="chip-row">
  <?php foreach ($analytics['ordersByStatus'] as $status => $count): ?>
    <span class="chip"><span class="status status-<?= e($status) ?>"><?= e(ucfirst($status)) ?></span> <?= e($count) ?></span>
  <?php endforeach; ?>
</div>

<h3>Top products (units, non-cancelled)</h3>
<?php if ($analytics['topProducts'] === []): ?>
  <div class="empty-state"><p>No sales yet.</p></div>
<?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Product</th><th>Units</th><th>Revenue</th></tr></thead>
    <tbody>
    <?php foreach ($analytics['topProducts'] as $product): ?>
      <tr><td><?= e($product['name']) ?></td><td><?= e($product['units']) ?></td>
          <td><?= e(format_inr($product['revenue'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>

<h3>Low-stock alerts (≤ <?= e(\App\Services\AnalyticsService::LOW_STOCK_THRESHOLD) ?>)</h3>
<?php if ($analytics['lowStock'] === []): ?>
  <div class="empty-state"><p>Nothing running low.</p></div>
<?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Product</th><th>Stock</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($analytics['lowStock'] as $product): ?>
      <tr><td><?= e($product['name']) ?></td><td><?= e($product['stock']) ?></td>
          <td><?= $product['out_of_stock'] ? '<span class="status status-cancelled">Out of stock</span>' : '' ?>
              <a href="/admin/products/<?= e($product['id']) ?>/edit">Edit</a></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>

<h3>Review distribution</h3>
<div class="chip-row">
  <?php foreach ($analytics['reviews']['distribution'] as $stars => $count): ?>
    <span class="chip"><?= e($stars) ?>★ · <?= e($count) ?></span>
  <?php endforeach; ?>
</div>
<?php endif; ?>
