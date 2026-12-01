<?php
/**
 * v1/auth.php — Login / logout / session check
 */

declare(strict_types=1);

function handleAuth(string $method, string $action): void
{
    switch ($action) {
        case 'login':
            if ($method !== 'POST') apiError('Method not allowed', 405);
            doLogin();
            break;
        case 'logout':
            if ($method !== 'POST') apiError('Method not allowed', 405);
            doLogout();
            break;
        case 'check':
            if ($method !== 'GET') apiError('Method not allowed', 405);
            checkSession();
            break;
        default:
            apiError('Unknown auth action', 404);
    }
}

function doLogin(): void
{
    $db   = getDB();
    $data = getRequestBody();

    // Also accept form-encoded data
    if (empty($data)) {
        $data = $_POST;
    }

    $username = trim($data['username'] ?? '');
    $password = $data['password'] ?? '';

    if ($username === '' || $password === '') {
        apiError('Username and password are required', 422);
    }

    // ── Rate limiting ─────────────────────────────────────────────────────────
    $ip      = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $rateKey = 'login_attempts_' . md5($ip);

    $attempts  = $_SESSION[$rateKey]['count']       ?? 0;
    $windowEnd = $_SESSION[$rateKey]['window_end']  ?? 0;

    if ($windowEnd < time()) {
        // Reset window
        $attempts  = 0;
        $windowEnd = time() + LOGIN_WINDOW_SECONDS;
    }

    if ($attempts >= LOGIN_MAX_ATTEMPTS) {
        $remaining = $windowEnd - time();
        apiError(
            "Too many login attempts. Please wait {$remaining} seconds.",
            429
        );
    }

    // ── Verify credentials ────────────────────────────────────────────────────
    $stmt = $db->prepare(
        "SELECT id, username, email, full_name, password_hash, role, is_active
           FROM users
          WHERE username = :uname OR email = :email
          LIMIT 1"
    );
    $stmt->execute([':uname' => $username, ':email' => $username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        // Record failed attempt
        $_SESSION[$rateKey] = [
            'count'      => $attempts + 1,
            'window_end' => $windowEnd,
        ];
        apiError('Invalid username or password', 401);
    }

    if (!$user['is_active']) {
        apiError('Account is disabled. Contact the administrator.', 403);
    }

    // ── Success ───────────────────────────────────────────────────────────────
    // Clear rate limit
    unset($_SESSION[$rateKey]);

    // Regenerate session ID to prevent fixation
    session_regenerate_id(true);

    $_SESSION['user_id']   = $user['id'];
    $_SESSION['username']  = $user['username'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role']      = $user['role'];
    $_SESSION['email']     = $user['email'];

    // Update last_login
    $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id")
       ->execute([':id' => $user['id']]);

    apiSuccess([
        'id'        => (int)$user['id'],
        'username'  => $user['username'],
        'email'     => $user['email'],
        'full_name' => $user['full_name'],
        'role'      => $user['role'],
    ]);
}

function doLogout(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_destroy();
    }
    apiSuccess(['message' => 'Logged out successfully']);
}

function checkSession(): void
{
    if (empty($_SESSION['user_id'])) {
        apiError('Not authenticated', 401);
    }

    apiSuccess([
        'id'        => (int)$_SESSION['user_id'],
        'username'  => $_SESSION['username']  ?? '',
        'full_name' => $_SESSION['full_name'] ?? '',
        'role'      => $_SESSION['role']      ?? '',
        'email'     => $_SESSION['email']     ?? '',
    ]);
}
