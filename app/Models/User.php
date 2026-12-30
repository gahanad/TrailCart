<?php

declare(strict_types=1);

namespace TrailCart\Models;

use InvalidArgumentException;
use PDO;

class User
{
    public const ROLE_CUSTOMER = 'customer';
    public const ROLE_ADMIN = 'admin';

    private const ALLOWED_ROLES = [
        self::ROLE_CUSTOMER,
        self::ROLE_ADMIN,
    ];

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, name, email, password, role, is_active, created_at, updated_at
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => self::normalizeEmail($email)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, name, email, role, is_active, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function emailExists(string $email): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => self::normalizeEmail($email)]);

        return $stmt->fetchColumn() !== false;
    }

    public function create(
        string $name,
        string $email,
        string $passwordHash,
        string $role = self::ROLE_CUSTOMER
    ): int {
        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            throw new InvalidArgumentException('Invalid user role.');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO users (name, email, password, role, is_active)
             VALUES (:name, :email, :password, :role, 1)'
        );
        $stmt->execute([
            'name' => trim($name),
            'email' => self::normalizeEmail($email),
            'password' => $passwordHash,
            'role' => $role,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function updatePasswordHash(int $userId, string $passwordHash): void
    {
        $stmt = $this->db->prepare(
            'UPDATE users SET password = :password WHERE id = :id LIMIT 1'
        );
        $stmt->execute([
            'password' => $passwordHash,
            'id' => $userId,
        ]);
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }
}
