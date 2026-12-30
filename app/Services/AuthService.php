<?php

declare(strict_types=1);

namespace TrailCart\Services;

use PDO;
use PDOException;
use TrailCart\Core\Csrf;
use TrailCart\Core\Session;
use TrailCart\Models\User;

class AuthService
{
    public const MAX_FAILED_ATTEMPTS = 5;
    public const LOCKOUT_WINDOW_MINUTES = 15;

    private const MIN_NAME_LENGTH = 2;
    private const MAX_NAME_LENGTH = 100;
    private const MAX_EMAIL_LENGTH = 255;
    private const MIN_PASSWORD_LENGTH = 8;
    private const MAX_PASSWORD_LENGTH = 4096;

    private const DUMMY_PASSWORD_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    private User $users;

    public function __construct(private readonly PDO $db)
    {
        $this->users = new User($db);
    }

    /**
     * @return array{ok: bool, user_id?: int, errors?: array<string, string>}
     */
    public function register(
        string $name,
        string $email,
        string $password,
        string $passwordConfirmation
    ): array {
        $trimmedName = trim($name);
        $normalizedEmail = User::normalizeEmail($email);
        $errors = [];

        if ($trimmedName === '') {
            $errors['name'] = 'Full name is required.';
        } else {
            $nameLength = mb_strlen($trimmedName, 'UTF-8');
            if ($nameLength < self::MIN_NAME_LENGTH || $nameLength > self::MAX_NAME_LENGTH) {
                $errors['name'] = 'Full name must be between 2 and 100 characters.';
            }
        }

        if ($normalizedEmail === '') {
            $errors['email'] = 'Email address is required.';
        } elseif (
            strlen($normalizedEmail) > self::MAX_EMAIL_LENGTH
            || filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        if ($password === '') {
            $errors['password'] = 'Password is required.';
        } elseif (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $errors['password'] = 'Password must be at least 8 characters long.';
        } elseif (strlen($password) > self::MAX_PASSWORD_LENGTH) {
            $errors['password'] = 'Password is too long.';
        }

        if ($passwordConfirmation === '') {
            $errors['password_confirmation'] = 'Please confirm your password.';
        } elseif (!hash_equals($password, $passwordConfirmation)) {
            $errors['password_confirmation'] = 'Passwords do not match.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        try {
            if ($this->users->emailExists($normalizedEmail)) {
                return [
                    'ok' => false,
                    'errors' => ['email' => 'An account with this email address already exists.'],
                ];
            }

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            // Always assign customer role server-side; ignore any browser-supplied role.
            $userId = $this->users->create(
                $trimmedName,
                $normalizedEmail,
                $passwordHash,
                User::ROLE_CUSTOMER
            );

            return ['ok' => true, 'user_id' => $userId];
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return [
                    'ok' => false,
                    'errors' => ['email' => 'An account with this email address already exists.'],
                ];
            }

            $this->logDatabaseError('registration', $e);

            return [
                'ok' => false,
                'errors' => ['general' => 'Unable to create your account right now. Please try again.'],
            ];
        }
    }

    /**
     * @return array{ok: bool, role?: string, error?: string, status?: int}
     */
    public function attemptLogin(string $email, string $password, string $ipAddress): array
    {
        $normalizedEmail = User::normalizeEmail($email);
        $safeIp = $this->normalizeIp($ipAddress);

        if ($normalizedEmail === '' || $password === '') {
            return [
                'ok' => false,
                'error' => 'Invalid email or password.',
                'status' => 422,
            ];
        }

        try {
            if ($this->isRateLimited($normalizedEmail, $safeIp)) {
                return [
                    'ok' => false,
                    'error' => 'Too many failed login attempts. Please wait 15 minutes and try again.',
                    'status' => 429,
                ];
            }

            $user = $this->users->findByEmail($normalizedEmail);
            $hashToVerify = is_array($user) ? (string) $user['password'] : self::DUMMY_PASSWORD_HASH;
            $passwordMatches = password_verify($password, $hashToVerify);

            if (!is_array($user) || !$passwordMatches || (int) $user['is_active'] !== 1) {
                $this->recordAttempt($normalizedEmail, $safeIp, false);

                return [
                    'ok' => false,
                    'error' => 'Invalid email or password.',
                    'status' => 401,
                ];
            }

            if (password_needs_rehash((string) $user['password'], PASSWORD_DEFAULT)) {
                $this->users->updatePasswordHash(
                    (int) $user['id'],
                    password_hash($password, PASSWORD_DEFAULT)
                );
            }

            $this->resetFailedAttempts($normalizedEmail, $safeIp);
            $this->recordAttempt($normalizedEmail, $safeIp, true);

            Session::regenerate();
            Csrf::rotate();

            Session::set('user', [
                'id' => (int) $user['id'],
                'name' => (string) $user['name'],
                'email' => (string) $user['email'],
                'role' => (string) $user['role'],
            ]);

            return [
                'ok' => true,
                'role' => (string) $user['role'],
            ];
        } catch (PDOException $e) {
            $this->logDatabaseError('login', $e);

            return [
                'ok' => false,
                'error' => 'Unable to process sign-in right now. Please try again.',
                'status' => 500,
            ];
        }
    }

    public function logout(): void
    {
        Session::destroy();
    }

    public function isRateLimited(string $email, string $ipAddress): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM login_attempts
             WHERE email = :email
               AND ip_address = :ip_address
               AND successful = 0
               AND attempted_at >= DATE_SUB(NOW(), INTERVAL ' . self::LOCKOUT_WINDOW_MINUTES . ' MINUTE)'
        );
        $stmt->execute([
            'email' => User::normalizeEmail($email),
            'ip_address' => $this->normalizeIp($ipAddress),
        ]);

        return (int) $stmt->fetchColumn() >= self::MAX_FAILED_ATTEMPTS;
    }

    private function recordAttempt(string $email, string $ipAddress, bool $successful): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO login_attempts (email, ip_address, attempted_at, successful)
             VALUES (:email, :ip_address, NOW(), :successful)'
        );
        $stmt->execute([
            'email' => $email,
            'ip_address' => $ipAddress,
            'successful' => $successful ? 1 : 0,
        ]);
    }

    private function resetFailedAttempts(string $email, string $ipAddress): void
    {
        $stmt = $this->db->prepare(
            'DELETE FROM login_attempts
             WHERE email = :email
               AND ip_address = :ip_address
               AND successful = 0'
        );
        $stmt->execute([
            'email' => $email,
            'ip_address' => $ipAddress,
        ]);
    }

    private function normalizeIp(string $ipAddress): string
    {
        $trimmed = trim($ipAddress);

        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_IP) === false) {
            return '0.0.0.0';
        }

        return substr($trimmed, 0, 45);
    }

    private function logDatabaseError(string $context, PDOException $exception): void
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir) || !is_writable($logDir)) {
            return;
        }

        $line = sprintf(
            "[%s] AUTH_DB_ERROR (%s): %s\n",
            date('Y-m-d H:i:s'),
            $context,
            $exception->getCode()
        );
        @file_put_contents($logDir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
