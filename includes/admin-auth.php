<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function startAdminSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function requireAdmin(): void
{
    startAdminSession();
    if (empty($_SESSION['admin_user_id'])) {
        header('Location: login.php', true, 303);
        exit;
    }
}

function adminCsrfToken(): string
{
    startAdminSession();
    $_SESSION['admin_csrf_token'] ??= bin2hex(random_bytes(32));
    return $_SESSION['admin_csrf_token'];
}

function verifyAdminCsrfToken(mixed $token): void
{
    if (!is_string($token) || !isset($_SESSION['admin_csrf_token'])
        || !hash_equals($_SESSION['admin_csrf_token'], $token)) {
        http_response_code(400);
        throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

function adminEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
