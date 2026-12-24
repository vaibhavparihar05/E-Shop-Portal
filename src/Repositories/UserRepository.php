<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class UserRepository
{
    public function __construct(private PDO $pdo) {}

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function create(string $name, string $email, string $passwordHash, string $phone, string $role = 'customer'): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, phone, role) VALUES (:name, :email, :hash, :phone, :role)'
        );
        $stmt->execute(['name' => $name, 'email' => $email, 'hash' => $passwordHash, 'phone' => $phone, 'role' => $role]);
        return (int) $this->pdo->lastInsertId();
    }

    public function all(): array
    {
        return $this->pdo
            ->query('SELECT id, name, email, phone, role, created_at FROM users ORDER BY created_at DESC')
            ->fetchAll();
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }
}
