<?php
/**
 * Admin session helpers. Included by every /api/admin/*.php endpoint.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('praeworks_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
}

function pw_admin_logged_in(): bool
{
    return !empty($_SESSION['admin']);
}

function pw_require_admin(): void
{
    if (!pw_admin_logged_in()) {
        pw_json(401, ['ok' => false, 'error' => 'Not authenticated']);
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!hash_equals($_SESSION['csrf'], (string) $token)) {
            pw_json(419, ['ok' => false, 'error' => 'Session expired. Please sign in again.']);
        }
    }
}

function pw_check_password(string $password): bool
{
    $hash = (string) pw_setting('admin_password_hash', '');

    if ($hash !== '') {
        return password_verify($password, $hash);
    }

    // Fallback for a fresh install where the hash setting is missing.
    $expected = (string) pw_env('ADMIN_PASSWORD', 'praeworks');
    return hash_equals($expected, $password);
}

function pw_slugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    return trim($value, '-');
}
