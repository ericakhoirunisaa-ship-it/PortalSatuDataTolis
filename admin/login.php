<?php
/**
 * admin/login.php — Admin login page
 */

declare(strict_types=1);

$configFile = dirname(__DIR__) . '/api/config/config.php';
if (file_exists($configFile)) require_once $configFile;

$sessionName = defined('SESSION_NAME') ? SESSION_NAME : 'satu_data_session';
session_name($sessionName);
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','httponly'=>true,'samesite'=>'Lax','secure'=>isset($_SERVER['HTTPS'])]);
    session_start();
}

// Already logged in
if (!empty($_SESSION['user_id'])) {
    header('Location: /admin/');
    exit;
}

$error      = '';
$username   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once dirname(__DIR__) . '/api/config/db.php';

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        // Rate limit
        $ip      = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
        $rateKey = 'login_' . md5($ip);
        $maxAtt  = defined('LOGIN_MAX_ATTEMPTS')  ? LOGIN_MAX_ATTEMPTS  : 5;
        $window  = defined('LOGIN_WINDOW_SECONDS') ? LOGIN_WINDOW_SECONDS : 900;

        $attempts  = $_SESSION[$rateKey]['count']      ?? 0;
        $windowEnd = $_SESSION[$rateKey]['window_end'] ?? 0;
        if ($windowEnd < time()) { $attempts = 0; $windowEnd = time() + $window; }

        if ($attempts >= $maxAtt) {
            $remaining = $windowEnd - time();
            $error = "Terlalu banyak percobaan login. Coba lagi dalam {$remaining} detik.";
        } else {
            $db   = getDB();
            $stmt = $db->prepare(
                "SELECT id, username, email, full_name, password_hash, role, is_active
                   FROM users
                  WHERE (username = :u OR email = :u)
                  LIMIT 1"
            );
            $stmt->execute([':u' => $username]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                $_SESSION[$rateKey] = ['count' => $attempts + 1, 'window_end' => $windowEnd];
                $error = 'Username atau password salah.';
            } elseif (!$user['is_active']) {
                $error = 'Akun Anda dinonaktifkan. Hubungi administrator.';
            } else {
                unset($_SESSION[$rateKey]);
                session_regenerate_id(true);
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['username']  = $user['username'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['email']     = $user['email'];

                $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id")
                   ->execute([':id' => $user['id']]);

                $redirect = $_GET['redirect'] ?? '/admin/';
                header('Location: ' . $redirect);
                exit;
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login — Panel Admin Satu Data Toli-Toli</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="/admin/assets/css/admin.css">
</head>
<body>
<div class="login-page">
  <div class="login-card">
    <div class="login-logo">
      <i class="fas fa-database"></i>
      <h2>Panel Admin</h2>
      <p>Satu Data Toli-Toli</p>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger d-flex align-items-center gap-2 py-2">
        <i class="fas fa-exclamation-circle"></i>
        <span><?= htmlspecialchars($error) ?></span>
      </div>
    <?php endif ?>

    <form method="POST" class="needs-validation" novalidate>
      <div class="mb-3">
        <label for="username" class="form-label">Username / Email</label>
        <div class="input-group">
          <span class="input-group-text"><i class="fas fa-user"></i></span>
          <input
            type="text"
            class="form-control"
            id="username"
            name="username"
            value="<?= htmlspecialchars($username) ?>"
            placeholder="Masukkan username"
            required
            autofocus
          >
        </div>
      </div>

      <div class="mb-3">
        <label for="password" class="form-label">Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="fas fa-lock"></i></span>
          <input
            type="password"
            class="form-control"
            id="password"
            name="password"
            placeholder="Masukkan password"
            required
          >
          <button type="button" class="btn btn-outline-secondary" onclick="togglePassword()" title="Tampilkan/sembunyikan">
            <i class="fas fa-eye" id="eye-icon"></i>
          </button>
        </div>
      </div>

      <div class="mb-3 d-flex align-items-center justify-content-between">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="remember" name="remember">
          <label class="form-check-label small" for="remember">Ingat saya</label>
        </div>
      </div>

      <button type="submit" class="btn btn-primary login-btn">
        <i class="fas fa-sign-in-alt me-2"></i>Masuk
      </button>
    </form>

    <div class="text-center mt-3">
      <a href="/" class="text-muted small"><i class="fas fa-arrow-left me-1"></i>Kembali ke Portal</a>
    </div>
  </div>
</div>
<script>
function togglePassword() {
  const inp  = document.getElementById('password');
  const icon = document.getElementById('eye-icon');
  if (inp.type === 'password') {
    inp.type = 'text';
    icon.className = 'fas fa-eye-slash';
  } else {
    inp.type = 'password';
    icon.className = 'fas fa-eye';
  }
}
</script>
</body>
</html>
