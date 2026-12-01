<?php
/**
 * functions.php — Shared helper functions for the admin panel
 */

declare(strict_types=1);

/**
 * Escape output for HTML contexts.
 */
function h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Format a number with Indonesian locale.
 */
function numFmt(int|float $n, int $decimals = 0): string
{
    return number_format($n, $decimals, ',', '.');
}

/**
 * Format a date string to Indonesian long format.
 */
function dateFmt(?string $date, string $format = 'd M Y'): string
{
    if (!$date) return '-';
    $months = [
        '01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr',
        '05' => 'Mei', '06' => 'Jun', '07' => 'Jul', '08' => 'Agu',
        '09' => 'Sep', '10' => 'Okt', '11' => 'Nov', '12' => 'Des',
    ];
    $ts    = strtotime($date);
    if ($ts === false) return $date;
    $d = date('d', $ts);
    $m = $months[date('m', $ts)] ?? date('M', $ts);
    $y = date('Y', $ts);
    return "{$d} {$m} {$y}";
}

/**
 * Redirect to a URL.
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Set a one-time flash message in the session.
 */
function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Retrieve and clear the flash message.
 */
function getFlash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

/**
 * Render the flash message as an HTML alert.
 */
function renderFlash(): void
{
    $f = getFlash();
    if (!$f) return;
    $type = $f['type'] === 'success' ? 'success' : ($f['type'] === 'danger' ? 'danger' : 'warning');
    $icon = match ($type) {
        'success' => 'fa-check-circle',
        'danger'  => 'fa-exclamation-circle',
        default   => 'fa-info-circle',
    };
    echo "<div class=\"alert alert-{$type} alert-dismissible fade show\" role=\"alert\">";
    echo "<i class=\"fas {$icon} me-2\"></i>" . h($f['message']);
    echo '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
    echo '</div>';
}

/**
 * Generate a URL slug.
 */
function slugify(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $trans = ['à'=>'a','á'=>'a','â'=>'a','è'=>'e','é'=>'e','ê'=>'e','ì'=>'i','í'=>'i','ò'=>'o','ó'=>'o','ù'=>'u','ú'=>'u','ñ'=>'n'];
    $text  = strtr($text, $trans);
    $text  = preg_replace('/[^a-z0-9\s-]/', '', $text);
    return trim(preg_replace('/[\s-]+/', '-', $text), '-');
}

/**
 * Format file size in human-readable units.
 */
function fileSizeFmt(int $bytes): string
{
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024)    return round($bytes / 1024,    1) . ' KB';
    return $bytes . ' B';
}

/**
 * Sanitize a string for safe DB-free output.
 */
function sanitize(string $input): string
{
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

/**
 * Build a pagination HTML string.
 *
 * @param int    $total      Total number of records
 * @param int    $perPage    Records per page
 * @param int    $currentPage Current page (1-indexed)
 * @param string $urlPattern  URL with {page} placeholder
 */
function paginationHtml(int $total, int $perPage, int $currentPage, string $urlPattern): string
{
    if ($perPage <= 0) return '';
    $totalPages = (int)ceil($total / $perPage);
    if ($totalPages <= 1) return '';

    $html = '<nav><ul class="pagination pagination-sm justify-content-center mb-0">';

    // Previous
    $prevDisabled = $currentPage <= 1 ? 'disabled' : '';
    $prevUrl      = str_replace('{page}', (string)($currentPage - 1), $urlPattern);
    $html .= "<li class=\"page-item {$prevDisabled}\"><a class=\"page-link\" href=\"{$prevUrl}\">&laquo;</a></li>";

    // Page numbers (show at most 5 around current)
    $start = max(1, $currentPage - 2);
    $end   = min($totalPages, $currentPage + 2);
    if ($start > 1) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';

    for ($i = $start; $i <= $end; $i++) {
        $active  = $i === $currentPage ? 'active' : '';
        $pageUrl = str_replace('{page}', (string)$i, $urlPattern);
        $html   .= "<li class=\"page-item {$active}\"><a class=\"page-link\" href=\"{$pageUrl}\">{$i}</a></li>";
    }

    if ($end < $totalPages) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';

    // Next
    $nextDisabled = $currentPage >= $totalPages ? 'disabled' : '';
    $nextUrl      = str_replace('{page}', (string)($currentPage + 1), $urlPattern);
    $html .= "<li class=\"page-item {$nextDisabled}\"><a class=\"page-link\" href=\"{$nextUrl}\">&raquo;</a></li>";

    $html .= '</ul></nav>';
    return $html;
}

/**
 * Log an admin activity.
 */
function logAdminActivity(PDO $db, string $action, string $targetType, int $targetId, string $desc): void
{
    global $currentUser;
    try {
        $db->prepare(
            "INSERT INTO activity_logs (user_id, action, target_type, target_id, description)
             VALUES (:uid, :action, :ttype, :tid, :desc)"
        )->execute([
            ':uid'    => $currentUser['id'],
            ':action' => $action,
            ':ttype'  => $targetType,
            ':tid'    => $targetId,
            ':desc'   => $desc,
        ]);
    } catch (PDOException) {}
}
