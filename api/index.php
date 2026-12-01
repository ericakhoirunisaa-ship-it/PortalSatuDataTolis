<?php
/**
 * api/index.php — REST API entry point / router
 * Handles all /api/v1/* requests.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';

// ── CORS ────────────────────────────────────────────────────────────────────
header('Access-Control-Allow-Origin: ' . CORS_ORIGIN);
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Credentials: true');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ── SESSION ──────────────────────────────────────────────────────────────────
session_name(SESSION_NAME);
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => isset($_SERVER['HTTPS']),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// ── ROUTE ────────────────────────────────────────────────────────────────────
$route  = trim($_GET['route'] ?? '', '/');
$method = strtoupper($_SERVER['REQUEST_METHOD']);

// Split route into segments: v1/datasets/5 → ['v1','datasets','5']
$segments = $route ? explode('/', $route) : [];

// Expect at minimum: v1 / <resource>
if (count($segments) < 2 || $segments[0] !== 'v1') {
    apiError('Not found', 404);
}

$resource = $segments[1];            // e.g. "datasets"
$id       = $segments[2] ?? null;    // optional id/slug
$sub      = $segments[3] ?? null;    // optional sub-resource

// ── DISPATCH ─────────────────────────────────────────────────────────────────
switch ($resource) {
    case 'datasets':
        require_once __DIR__ . '/v1/datasets.php';
        handleDatasets($method, $id);
        break;

    case 'organizations':
        require_once __DIR__ . '/v1/organizations.php';
        handleOrganizations($method, $id);
        break;

    case 'categories':
        require_once __DIR__ . '/v1/categories.php';
        handleCategories($method, $id);
        break;

    case 'stats':
        require_once __DIR__ . '/v1/stats.php';
        handleStats($method);
        break;

    case 'download':
        if ($id === null) apiError('File ID required', 400);
        require_once __DIR__ . '/v1/download.php';
        handleDownload((int)$id);
        break;

    case 'upload':
        require_once __DIR__ . '/v1/upload.php';
        handleUpload($method);
        break;

    case 'auth':
        $action = $id ?? 'check';   // login | logout | check
        require_once __DIR__ . '/v1/auth.php';
        handleAuth($method, $action);
        break;

    default:
        apiError('Endpoint not found', 404);
}

// ── HELPERS ──────────────────────────────────────────────────────────────────

/**
 * Send a JSON error response and exit.
 */
function apiError(string $message, int $code = 400): never
{
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $message, 'code' => $code]);
    exit;
}

/**
 * Send a successful JSON response.
 */
function apiSuccess(mixed $data, array $meta = [], int $code = 200): never
{
    http_response_code($code);
    $response = ['success' => true, 'data' => $data];
    if (!empty($meta)) {
        $response['meta'] = $meta;
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Decode JSON request body.
 */
function getRequestBody(): array
{
    $raw = file_get_contents('php://input');
    if (empty($raw)) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/**
 * Require authenticated session or abort.
 */
function requireAuth(): void
{
    if (empty($_SESSION['user_id'])) {
        apiError('Unauthorized', 401);
    }
}

/**
 * Generate a URL-friendly slug from a string.
 */
function makeSlug(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    // Replace common Indonesian/extended chars
    $trans = [
        'à'=>'a','á'=>'a','â'=>'a','ã'=>'a','ä'=>'a',
        'è'=>'e','é'=>'e','ê'=>'e','ë'=>'e',
        'ì'=>'i','í'=>'i','î'=>'i','ï'=>'i',
        'ò'=>'o','ó'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
        'ù'=>'u','ú'=>'u','û'=>'u','ü'=>'u',
        'ñ'=>'n','ç'=>'c',
    ];
    $text = strtr($text, $trans);
    $text = preg_replace('/[^a-z0-9\s-]/', '', $text);
    $text = preg_replace('/[\s-]+/', '-', trim($text));
    return rtrim($text, '-');
}
