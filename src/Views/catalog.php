<?php /** @var array $items @var array $categories @var ?int $categoryId @var string $query @var string $sort @var int $page @var int $pages @var int $total @var string[] $didYouMean @var string[] $recentSearches */ ?>
<h1>Catalog</h1>
<form class="filters" method="get" action="/catalog" role="search">
  <label>Search
    <input type="search" name="q" value="<?= e($query) ?>" placeholder="iPhone, Sony, laptop…" autocomplete="off" list="search-suggestions" data-search-input>
    <datalist id="search-suggestions" data-search-suggestions></datalist>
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
      <?php foreach (['relevance' => 'Best match', 'featured' => 'Featured', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name_asc' => 'Name A–Z'] as $value => $label): ?>
        <option value="<?= e($value) ?>" <?= $sort === $value ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button class="btn btn-primary" type="submit">Apply</button>
</form>
<?php if ($recentSearches !== []): ?>
  <div class="recent-searches">
    <span class="muted">Recent:</span>
    <?php foreach ($recentSearches as $recent): ?>
      <a class="chip chip-small" href="/catalog?q=<?= e(urlencode($recent)) ?>"><?= e($recent) ?></a>
    <?php endforeach; ?>
    <form method="post" action="/search/recent/clear" class="inline-form"><?= csrf_field() ?><button class="link-button" type="submit">Clear</button></form>
  </div>
<?php endif; ?>
<p class="muted"><?= e($total) ?> product(s) found<?= $query !== '' ? ' for “' . e($query) . '”' : '' ?></p>
<?php if ($items === []): ?>
  <div class="empty-state">
    <h2>Nothing matched</h2>
    <?php if ($didYouMean !== []): ?>
      <p>Did you mean
        <?php foreach ($didYouMean as $i => $suggestion): ?><?= $i > 0 ? ' or ' : '' ?><a href="/catalog?q=<?= e(urlencode($suggestion)) ?>"><?= e($suggestion) ?></a><?php endforeach; ?>?
      </p>
    <?php else: ?>
      <p>Try a different search or category.</p>
    <?php endif; ?>
    <a class="btn btn-primary" href="/catalog">Reset filters</a>
  </div>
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
