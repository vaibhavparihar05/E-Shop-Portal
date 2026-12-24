<?php /** @var array $orders @var array $statuses */ ?>
<h1>Orders</h1>
<p><a class="btn btn-ghost" href="/admin">Dashboard</a></p>
<?php if ($orders === []): ?>
  <div class="empty-state"><p>No orders yet.</p></div>
<?php else: ?>
<div class="table-wrap"><table>
  <thead><tr><th>#</th><th>Customer</th><th>Total</th><th>Payment</th><th>Status</th><th>Update</th></tr></thead>
  <tbody>
  <?php foreach ($orders as $order): ?>
    <tr>
      <td><?= e($order['id']) ?></td>
      <td><?= e($order['customer_name']) ?><br><small class="muted"><?= e($order['customer_email']) ?></small></td>
      <td><?= e(format_inr($order['total'])) ?></td>
      <td><?= e(strtoupper($order['payment_method'])) ?></td>
      <td><span class="status status-<?= e($order['status']) ?>"><?= e(ucfirst($order['status'])) ?></span></td>
      <td>
        <form method="post" action="/admin/orders/<?= e($order['id']) ?>/status" class="inline-form">
          <?= csrf_field() ?>
          <label class="sr-only" for="status-<?= e($order['id']) ?>">Status for order <?= e($order['id']) ?></label>
          <select id="status-<?= e($order['id']) ?>" name="status">
            <?php foreach ($statuses as $status): ?>
              <option value="<?= e($status) ?>" <?= $order['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn" type="submit">Save</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
