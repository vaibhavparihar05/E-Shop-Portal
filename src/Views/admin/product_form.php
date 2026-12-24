<?php /** @var ?array $product @var array $categories @var array $errors */ $value = fn(string $key, string $default = '') => e($_POST[$key] ?? ($product[$key] ?? $default)); ?>
<h1><?= $product ? 'Edit product' : 'New product' ?></h1>
<form class="card form" method="post" action="<?= $product ? '/admin/products/' . e($product['id']) . '/edit' : '/admin/products/new' ?>">
  <?= csrf_field() ?>
  <label>Name <input name="name" required value="<?= $value('name') ?>"></label>
  <?php if (isset($errors['name'])): ?><small class="field-error"><?= e($errors['name']) ?></small><?php endif; ?>
  <label>Brand <input name="brand" value="<?= $value('brand') ?>"></label>
  <label>Category
    <select name="category_id" required>
      <option value="">Choose…</option>
      <?php foreach ($categories as $category): ?>
        <option value="<?= e($category['id']) ?>" <?= (string) ($_POST['category_id'] ?? ($product['category_id'] ?? '')) === (string) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php if (isset($errors['category_id'])): ?><small class="field-error"><?= e($errors['category_id']) ?></small><?php endif; ?>
  <label>Description <textarea name="description" rows="4"><?= $value('description') ?></textarea></label>
  <label>Price (₹, GST included) <input name="price" type="number" step="0.01" min="0" required value="<?= $value('price') ?>"></label>
  <?php if (isset($errors['price'])): ?><small class="field-error"><?= e($errors['price']) ?></small><?php endif; ?>
  <label>Stock <input name="stock" type="number" min="0" required value="<?= $value('stock', '0') ?>"></label>
  <?php if (isset($errors['stock'])): ?><small class="field-error"><?= e($errors['stock']) ?></small><?php endif; ?>
  <label class="radio"><input type="checkbox" name="is_featured" value="1" <?= !empty($_POST['is_featured']) || (int) ($product['is_featured'] ?? 0) === 1 ? 'checked' : '' ?>> Featured on home page</label>
  <button class="btn btn-primary" type="submit">Save product</button>
  <a class="btn btn-ghost" href="/admin/products">Cancel</a>
</form>
