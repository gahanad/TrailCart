<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden: This script may only be run from the command line.';
    exit(1);
}

use TrailCart\Core\Database;
use TrailCart\Core\Env;
use TrailCart\Core\ErrorHandler;
use TrailCart\Models\User;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

Env::load($basePath);
$appConfig = require $basePath . '/config/app.php';
date_default_timezone_set((string) $appConfig['timezone']);
ErrorHandler::register(($appConfig['debug'] ?? false) === true, $basePath . '/storage/logs/app.log');

function promptLine(string $label): string
{
    fwrite(STDOUT, $label);
    $line = fgets(STDIN);

    return $line === false ? '' : trim($line);
}

function promptPassword(string $label): string
{
    $isTty = function_exists('stream_isatty') && @stream_isatty(STDIN);

    if (!$isTty) {
        fwrite(STDOUT, $label);
        $line = fgets(STDIN);

        return $line === false ? '' : rtrim($line, "\r\n");
    }

    if (DIRECTORY_SEPARATOR === '\\') {
        fwrite(STDOUT, $label);
        $command = 'powershell -NoProfile -Command "$s = Read-Host -AsSecureString; '
            . '$b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($s); '
            . 'try { [Runtime.InteropServices.Marshal]::PtrToStringAuto($b) } '
            . 'finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) }"';
        $result = shell_exec($command);

        return $result === null ? '' : rtrim($result, "\r\n");
    }

    fwrite(STDOUT, $label);
    system('stty -echo');
    $line = fgets(STDIN);
    system('stty echo');
    fwrite(STDOUT, PHP_EOL);

    return $line === false ? '' : rtrim($line, "\r\n");
}

fwrite(STDOUT, "=== TrailCart Admin Account Creation (CLI Only) ===\n");

$name = promptLine('Full name: ');
$nameLength = mb_strlen($name, 'UTF-8');
if ($nameLength < 2 || $nameLength > 100) {
    fwrite(STDERR, "Error: Full name must be between 2 and 100 characters.\n");
    exit(1);
}

$email = User::normalizeEmail(promptLine('Email address: '));
if ($email === '' || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Error: Please enter a valid email address.\n");
    exit(1);
}

$adminPassword = promptPassword('Password (min 8 characters): ');
if (strlen($adminPassword) < 8) {
    fwrite(STDERR, "Error: Password must be at least 8 characters long.\n");
    exit(1);
}

$confirmation = promptPassword('Confirm password: ');
if (!hash_equals($adminPassword, $confirmation)) {
    fwrite(STDERR, "Error: Passwords do not match.\n");
    exit(1);
}

try {
    $dbConfig = require $basePath . '/config/database.php';
    $pdo = Database::connect($dbConfig);
    $users = new User($pdo);

    if ($users->emailExists($email)) {
        fwrite(STDERR, "Error: An account with this email already exists.\n");
        exit(1);
    }

    $hash = password_hash($adminPassword, PASSWORD_DEFAULT);
    $userId = $users->create($name, $email, $hash, User::ROLE_ADMIN);

    fwrite(STDOUT, "Success: Admin account created (id={$userId}, email={$email}, role=admin).\n");
    exit(0);
} catch (PDOException $e) {
    if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
        fwrite(STDERR, "Error: An account with this email already exists.\n");
        exit(1);
    }

    fwrite(STDERR, "Error: Unable to create admin account due to a database error.\n");
    exit(1);
}
