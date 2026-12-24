<?php
declare(strict_types=1);

/**
 * Seed local demo users with passwords hashed at runtime.
 * Usage: php database/seed.php
 * Demo credentials are for LOCAL development only (see README).
 */

use App\Config\Config;
use App\Database\Database;
use App\Repositories\UserRepository;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
Config::loadEnv($root . '/.env');

$users = new UserRepository(Database::pdo());
$demoUsers = [
    ['Admin', 'admin@eshop.local', 'Admin@123', '9876543210', 'admin'],
    ['Demo Customer', 'customer@eshop.local', 'Customer@123', '9876543211', 'customer'],
];

foreach ($demoUsers as [$name, $email, $password, $phone, $role]) {
    if ($users->findByEmail($email) !== null) {
        echo "Skipped {$email} (already exists)\n";
        continue;
    }
    $users->create($name, $email, password_hash($password, PASSWORD_DEFAULT), $phone, $role);
    echo "Created {$email} ({$role})\n";
}
echo "Done. Demo passwords are documented in README (local only).\n";
