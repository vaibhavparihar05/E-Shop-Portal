<?php /** @var array $timeline Steps from OrderService::timeline() */ ?>
<ol class="order-timeline" aria-label="Order status timeline">
  <?php foreach ($timeline as $step): ?>
    <li class="timeline-step is-<?= e($step['state']) ?>"<?= $step['state'] === 'current' ? ' aria-current="step"' : '' ?>>
      <span class="timeline-dot" aria-hidden="true"></span>
      <span class="timeline-label"><?= e($step['label']) ?></span>
      <?php if ($step['timestamp'] !== null): ?>
        <span class="timeline-time muted"><?= e($step['timestamp']) ?></span>
      <?php endif; ?>
    </li>
  <?php endforeach; ?>
</ol>
