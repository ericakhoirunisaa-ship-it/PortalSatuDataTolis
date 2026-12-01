<?php
/**
 * config.php — Application-wide constants for Satu Data Toli-Toli
 * Adjust DB_USER / DB_PASS / APP_URL for production deployment.
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'satu_data_tolitoli');
define('DB_USER', 'root');
define('DB_PASS', '');
define('APP_URL',  'http://localhost');

define('UPLOAD_DIR', dirname(__DIR__, 2) . '/uploads/datasets/');
define('UPLOAD_URL', APP_URL . '/uploads/datasets/');
define('MAX_UPLOAD_SIZE', 50 * 1024 * 1024);   // 50 MB
define('ALLOWED_FORMATS', ['csv', 'xls', 'xlsx', 'pdf', 'json', 'ods']);

define('SESSION_NAME', 'satu_data_session');
define('SECRET_KEY',   'change-this-to-random-string-in-production');

// Rate-limiting for login (max attempts / window in seconds)
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_WINDOW_SECONDS', 900);  // 15 minutes

// CORS — set to specific origin in production
define('CORS_ORIGIN', '*');
