<?php /** @var array $errors */ ?>
<section class="auth-card card">
  <h1>Create account</h1>
  <form class="form" method="post" action="/register">
    <?= csrf_field() ?>
    <label>Full name <input name="name" required autocomplete="name" value="<?= e($_POST['name'] ?? '') ?>"></label>
    <?php if (isset($errors['name'])): ?><small class="field-error"><?= e($errors['name']) ?></small><?php endif; ?>
    <label>Email <input type="email" name="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>"></label>
    <?php if (isset($errors['email'])): ?><small class="field-error"><?= e($errors['email']) ?></small><?php endif; ?>
    <label>Mobile (optional) <input name="phone" inputmode="numeric" autocomplete="tel" value="<?= e($_POST['phone'] ?? '') ?>"></label>
    <?php if (isset($errors['phone'])): ?><small class="field-error"><?= e($errors['phone']) ?></small><?php endif; ?>
    <label>Password <input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <?php if (isset($errors['password'])): ?><small class="field-error"><?= e($errors['password']) ?></small><?php endif; ?>
    <button class="btn btn-primary btn-block" type="submit">Register</button>
  </form>
  <p class="muted">Already registered? <a href="/login">Sign in</a></p>
</section>
