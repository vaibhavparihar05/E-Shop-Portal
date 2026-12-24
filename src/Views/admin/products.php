<?php /** @var array $items */ ?>
<h1>Products</h1>
<p><a class="btn btn-primary" href="/admin/products/new">New product</a> <a class="btn btn-ghost" href="/admin">Dashboard</a></p>
<div class="table-wrap"><table>
  <thead><tr><th>Name</th><th>Category</th><th>Price</th><th>Stock</th><th>Featured</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($items as $product): ?>
    <tr>
      <td><?= e($product['name']) ?></td><td><?= e($product['category_name']) ?></td>
      <td><?= e(format_inr($product['price'])) ?></td><td><?= e($product['stock']) ?></td>
      <td><?= (int) $product['is_featured'] === 1 ? 'Yes' : 'No' ?></td>
      <td class="actions">
        <a class="btn btn-ghost" href="/admin/products/<?= e($product['id']) ?>/edit">Edit</a>
        <form method="post" action="/admin/products/<?= e($product['id']) ?>/delete" class="inline-form" data-confirm="Delete this product?">
          <?= csrf_field() ?><button class="btn btn-danger" type="submit">Delete</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
