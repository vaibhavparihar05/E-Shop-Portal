<?php /** @var array $stats @var int $productCount @var int $userCount @var int $queryCount @var array $recentOrders */ ?>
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
