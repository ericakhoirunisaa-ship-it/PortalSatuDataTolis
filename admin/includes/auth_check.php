<?php
/**
 * auth_check.php — Session authentication middleware for the admin panel.
 * Include this at the very top of every protected admin page.
 */

declare(strict_types=1);

$configFile = dirname(__DIR__, 2) . '/api/config/config.php';
if (file_exists($configFile)) {
    require_once $configFile;
}

$sessionName = defined('SESSION_NAME') ? SESSION_NAME : 'satu_data_session';
session_name($sessionName);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (empty($_SESSION['user_id'])) {
    $loginUrl = dirname($_SERVER['SCRIPT_NAME']);
    // Walk up to find admin root
    $parts    = explode('/', rtrim($_SERVER['SCRIPT_NAME'], '/'));
    $adminIdx = array_search('admin', $parts);
    $base     = $adminIdx !== false
        ? implode('/', array_slice($parts, 0, $adminIdx + 1))
        : '/admin';

    header('Location: ' . $base . '/login.php');
    exit;
}

// Make session data available globally
$currentUser = [
    'id'        => (int)$_SESSION['user_id'],
    'username'  => $_SESSION['username']  ?? '',
    'full_name' => $_SESSION['full_name'] ?? '',
    'role'      => $_SESSION['role']      ?? 'editor',
    'email'     => $_SESSION['email']     ?? '',
];

/**
 * Check if current user has at least the given role.
 */
function hasRole(string $required): bool
{
    global $currentUser;
    $hierarchy = ['editor' => 1, 'admin' => 2, 'super_admin' => 3];
    $userLevel = $hierarchy[$currentUser['role']] ?? 0;
    $reqLevel  = $hierarchy[$required]            ?? 99;
    return $userLevel >= $reqLevel;
}

/**
 * Abort with a 403 message if the user lacks the required role.
 */
function requireRole(string $role): void
{
    if (!hasRole($role)) {
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><title>Akses Ditolak</title></head><body style="font-family:sans-serif;text-align:center;padding:3rem">';
        echo '<h2>403 — Akses Ditolak</h2><p>Anda tidak memiliki izin untuk halaman ini.</p>';
        echo '<a href="/admin/">Kembali ke Dashboard</a></body></html>';
        exit;
    }
}
