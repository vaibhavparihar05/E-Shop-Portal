<?php /** @var array $product @var string $returnTo */ $saved = in_wishlist((int) $product['id']); ?>
<form method="post" action="/wishlist/toggle" class="wishlist-form">
  <?= csrf_field() ?>
  <input type="hidden" name="product_id" value="<?= e($product['id']) ?>">
  <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
  <button class="btn btn-ghost btn-block wishlist-btn<?= $saved ? ' is-saved' : '' ?>" type="submit"
          aria-pressed="<?= $saved ? 'true' : 'false' ?>"
          aria-label="<?= $saved ? 'Remove' : 'Save' ?> <?= e($product['name']) ?> <?= $saved ? 'from' : 'to' ?> wishlist">
    <?= $saved ? '♥ Saved' : '♡ Save for later' ?>
  </button>
</form>
