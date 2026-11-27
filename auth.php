<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function current_user(): ?array
{
    if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
        return null;
    }

    $user = $_SESSION['user'];
    if (
        !isset($user['id'], $user['role'])
        || !is_int($user['id'])
        || !in_array($user['role'], ['employer', 'applicant'], true)
    ) {
        unset($_SESSION['user'], $_SESSION['csrf_token']);
        return null;
    }

    global $pdo;
    $statement = $pdo->prepare('SELECT id FROM users WHERE id = :id AND role = :role');
    $statement->execute([
        'id' => $user['id'],
        'role' => $user['role'],
    ]);

    if (!$statement->fetch()) {
        unset($_SESSION['user'], $_SESSION['csrf_token']);
        return null;
    }

    return $user;
}

function require_login(): array
{
    $user = current_user();

    if ($user === null) {
        header('Location: login.php');
        exit;
    }

    return $user;
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_token_is_valid($submittedToken): bool
{
    return is_string($submittedToken)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $submittedToken);
}
