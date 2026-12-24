<?php /** @var array $queries */ ?>
<h1>Contact queries</h1>
<p><a class="btn btn-ghost" href="/admin">Dashboard</a></p>
<?php if ($queries === []): ?>
  <div class="empty-state"><p>No queries yet.</p></div>
<?php else: ?>
  <?php foreach ($queries as $query): ?>
    <section class="card">
      <strong><?= e($query['subject']) ?></strong>
      <p class="muted"><?= e($query['name']) ?> · <?= e($query['email']) ?> · <?= e($query['created_at']) ?></p>
      <p><?= nl2br(e($query['message'])) ?></p>
    </section>
  <?php endforeach; ?>
<?php endif; ?>
