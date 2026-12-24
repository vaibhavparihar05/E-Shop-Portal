<?php /** @var array $items @var array $categories @var ?int $categoryId @var string $query @var string $sort @var int $page @var int $pages @var int $total */ ?>
<h1>Catalog</h1>
<form class="filters" method="get" action="/catalog" role="search">
  <label>Search
    <input type="search" name="q" value="<?= e($query) ?>" placeholder="iPhone, Sony, laptop…" data-search-input>
  </label>
  <label>Category
    <select name="category">
      <option value="">All categories</option>
      <?php foreach ($categories as $category): ?>
        <option value="<?= e($category['id']) ?>" <?= $categoryId === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Sort
    <select name="sort">
      <?php foreach (['featured' => 'Featured', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name_asc' => 'Name A–Z'] as $value => $label): ?>
        <option value="<?= e($value) ?>" <?= $sort === $value ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button class="btn btn-primary" type="submit">Apply</button>
</form>
<p class="muted"><?= e($total) ?> product(s) found</p>
<?php if ($items === []): ?>
  <div class="empty-state"><h2>Nothing matched</h2><p>Try a different search or category.</p><a class="btn btn-primary" href="/catalog">Reset filters</a></div>
<?php else: ?>
  <div class="grid">
    <?php foreach ($items as $product): ?><?php require __DIR__ . '/partials/product_card.php'; ?><?php endforeach; ?>
  </div>
  <?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="Catalog pages">
      <?php for ($i = 1; $i <= $pages; $i++): ?>
        <?php $params = http_build_query(['q' => $query, 'category' => $categoryId, 'sort' => $sort, 'page' => $i]); ?>
        <a class="<?= $i === $page ? 'current' : '' ?>" href="/catalog?<?= e($params) ?>"><?= e($i) ?></a>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>
