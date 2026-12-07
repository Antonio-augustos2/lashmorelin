<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/helpers.php';

function startAdminSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');

    session_name('HM_ADMIN_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function getCsrfToken(): string
{
    startAdminSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool
{
    startAdminSession();
    if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals((string) $_SESSION['csrf_token'], $token);
}

/**
 * Caso a tabela admin_users ainda esteja vazia após importação do schema.sql,
 * cria automaticamente a conta inicial definida no .env com hash bcrypt seguro.
 */
function ensureInitialAdminUser(PDO $pdo): void
{
    $count = (int) $pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $hash = password_hash(ADMIN_DEFAULT_PASSWORD, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare(
        'INSERT INTO admin_users (username, display_name, password_hash) VALUES (:username, :display_name, :password_hash)'
    );
    $stmt->execute([
        ':username' => ADMIN_DEFAULT_USER,
        ':display_name' => ADMIN_DEFAULT_DISPLAY_NAME,
        ':password_hash' => $hash,
    ]);
}

function getAuthenticatedAdmin(): ?array
{
    startAdminSession();
    if (empty($_SESSION['admin_user']) || !is_array($_SESSION['admin_user'])) {
        return null;
    }
    return $_SESSION['admin_user'];
}

function attemptAdminLogin(PDO $pdo, string $username, string $password): ?array
{
    ensureInitialAdminUser($pdo);

    $stmt = $pdo->prepare('SELECT id, username, display_name, password_hash FROM admin_users WHERE username = :username LIMIT 1');
    $stmt->execute([':username' => trim($username)]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        return null;
    }

    startAdminSession();
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $sessionUser = [
        'id' => (int) $user['id'],
        'username' => (string) $user['username'],
        'display_name' => (string) $user['display_name'],
    ];
    $_SESSION['admin_user'] = $sessionUser;

    return $sessionUser;
}

function logoutAdmin(): void
{
    startAdminSession();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

function requireAdminApi(): array
{
    $admin = getAuthenticatedAdmin();
    if ($admin === null) {
        jsonResponse(['error' => 'Sessão expirada ou não autenticada.'], 401);
    }

    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!verifyCsrfToken(is_string($token) ? $token : null)) {
            jsonResponse(['error' => 'Token de segurança inválido. Atualize a página e tente novamente.'], 403);
        }
    }

    return $admin;
}
