<?php
/**
 * admin/logout.php — Destroy session and redirect to login
 */
declare(strict_types=1);

$configFile = dirname(__DIR__) . '/api/config/config.php';
if (file_exists($configFile)) require_once $configFile;

$sessionName = defined('SESSION_NAME') ? SESSION_NAME : 'satu_data_session';
session_name($sessionName);
if (session_status() === PHP_SESSION_NONE) session_start();

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']
    );
}
session_destroy();

header('Location: /admin/login.php');
exit;
