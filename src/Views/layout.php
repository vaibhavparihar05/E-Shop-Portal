<?php /** @var string $title @var string $content */ $user = current_user(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'E-Shop Portal') ?></title>
<meta name="description" content="E-Shop Portal v2 — modern PHP/MySQL e-commerce by Vaibhav Parihar">
<meta name="theme-color" content="#4f46e5">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="/assets/icons/icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/assets/icons/icon.svg">
<link rel="stylesheet" href="<?= e(asset_url('/assets/css/app.css')) ?>">
</head>
<body>
<header class="site-header">
  <a class="brand" href="/">E-Shop<span>Portal</span></a>
  <button class="nav-toggle" aria-expanded="false" aria-controls="main-nav" data-nav-toggle>Menu</button>
  <nav id="main-nav" class="main-nav" aria-label="Main">
    <a href="/">Home</a>
    <a href="/catalog">Catalog</a>
    <a href="/contact">Contact</a>
    <?php if ($user !== null): ?>
      <a href="/orders">My orders</a>
      <a href="/loyalty">Loyalty</a>
      <?php if (is_admin()): ?><a href="/admin">Admin</a><?php endif; ?>
    <?php endif; ?>
  </nav>
  <div class="header-actions">
    <a class="cart-link" href="/wishlist" aria-label="Wishlist">Wishlist <span class="badge" data-wishlist-count><?= e(wishlist_count()) ?></span></a>
    <a class="cart-link" href="/cart" aria-label="Cart">Cart <span class="badge" data-cart-count><?= e(cart_count()) ?></span></a>
    <?php if ($user === null): ?>
      <a class="btn btn-ghost" href="/login">Sign in</a>
      <a class="btn btn-primary" href="/register">Register</a>
    <?php else: ?>
      <span class="user-chip"><?= e($user['name']) ?></span>
      <form method="post" action="/logout" class="inline-form"><?= csrf_field() ?><button class="btn btn-ghost" type="submit">Logout</button></form>
    <?php endif; ?>
  </div>
</header>
<main class="container">
  <?php if ($msg = flash('success')): ?><div class="alert alert-success" role="status"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($msg = flash('error')): ?><div class="alert alert-error" role="alert"><?= e($msg) ?></div><?php endif; ?>
  <?= $content ?>
</main>
<footer class="site-footer">
  <p>E-Shop Portal v2 — built by <a href="https://github.com/vaibhavparihar05">Vaibhav Parihar</a>.
  Capstone origin: E&amp;ICT Academy, IIT Kanpur. Demo store — no real payments are processed.
  <button class="btn btn-ghost" type="button" data-install-app hidden>Install app</button></p>
</footer>
<div class="toast" data-toast hidden></div>
<script src="<?= e(asset_url('/assets/js/app.js')) ?>" defer></script>
</body>
</html>
