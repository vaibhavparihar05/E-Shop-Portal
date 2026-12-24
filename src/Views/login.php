<?php /** @var array $errors */ ?>
<section class="auth-card card">
  <h1>Sign in</h1>
  <form class="form" method="post" action="/login">
    <?= csrf_field() ?>
    <label>Email <input type="email" name="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>"></label>
    <?php if (isset($errors['email'])): ?><small class="field-error"><?= e($errors['email']) ?></small><?php endif; ?>
    <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn btn-primary btn-block" type="submit">Sign in</button>
  </form>
  <p class="muted">New here? <a href="/register">Create an account</a></p>
  <p class="muted">Local demo accounts are documented in the README.</p>
</section>
