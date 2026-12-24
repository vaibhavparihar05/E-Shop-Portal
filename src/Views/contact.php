<?php /** @var array $errors */ ?>
<section class="auth-card card">
  <h1>Contact us</h1>
  <p class="muted">Questions about an order or product? Send a query — it is stored for the admin to review.</p>
  <form class="form" method="post" action="/contact">
    <?= csrf_field() ?>
    <label>Name <input name="name" required value="<?= e($_POST['name'] ?? (current_user()['name'] ?? '')) ?>"></label>
    <?php if (isset($errors['name'])): ?><small class="field-error"><?= e($errors['name']) ?></small><?php endif; ?>
    <label>Email <input type="email" name="email" required value="<?= e($_POST['email'] ?? (current_user()['email'] ?? '')) ?>"></label>
    <?php if (isset($errors['email'])): ?><small class="field-error"><?= e($errors['email']) ?></small><?php endif; ?>
    <label>Subject <input name="subject" value="<?= e($_POST['subject'] ?? '') ?>"></label>
    <label>Message <textarea name="message" rows="5" required><?= e($_POST['message'] ?? '') ?></textarea></label>
    <?php if (isset($errors['message'])): ?><small class="field-error"><?= e($errors['message']) ?></small><?php endif; ?>
    <button class="btn btn-primary btn-block" type="submit">Send query</button>
  </form>
</section>
