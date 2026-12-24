<?php /** @var array $users */ ?>
<h1>Users</h1>
<p><a class="btn btn-ghost" href="/admin">Dashboard</a></p>
<div class="table-wrap"><table>
  <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Joined</th></tr></thead>
  <tbody>
  <?php foreach ($users as $user): ?>
    <tr><td><?= e($user['name']) ?></td><td><?= e($user['email']) ?></td><td><?= e($user['phone']) ?></td>
        <td><span class="status"><?= e(ucfirst($user['role'])) ?></span></td><td><?= e($user['created_at']) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
