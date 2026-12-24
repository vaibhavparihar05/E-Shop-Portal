<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class QueryRepository
{
    public function __construct(private PDO $pdo) {}

    public function create(string $name, string $email, string $subject, string $message): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO contact_queries (name, email, subject, message) VALUES (:name, :email, :subject, :message)'
        );
        $stmt->execute(['name' => $name, 'email' => $email, 'subject' => $subject, 'message' => $message]);
    }

    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM contact_queries ORDER BY id DESC')->fetchAll();
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM contact_queries')->fetchColumn();
    }
}
