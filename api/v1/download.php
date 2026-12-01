<?php
/**
 * v1/download.php — Track & serve dataset file downloads
 */

declare(strict_types=1);

function handleDownload(int $fileId): void
{
    $db = getDB();

    // Fetch file record
    $stmt = $db->prepare(
        "SELECT df.id, df.dataset_id, df.format, df.file_path, df.file_size,
                d.title AS dataset_title, d.status
           FROM dataset_files df
           JOIN datasets d ON d.id = df.dataset_id
          WHERE df.id = :id"
    );
    $stmt->execute([':id' => $fileId]);
    $file = $stmt->fetch();

    if (!$file) apiError('File not found', 404);
    if ($file['status'] === 'archived') apiError('Dataset is not available', 410);

    // Log the download
    $ip        = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    try {
        $db->prepare(
            "INSERT INTO download_logs (dataset_file_id, ip_address, user_agent)
             VALUES (:fid, :ip, :ua)"
        )->execute([
            ':fid' => $fileId,
            ':ip'  => substr($ip, 0, 45),
            ':ua'  => substr($userAgent, 0, 500),
        ]);
    } catch (PDOException) {
        // Non-critical
    }

    // Increment counters
    $db->prepare("UPDATE dataset_files SET download_count = download_count + 1 WHERE id = :id")
       ->execute([':id' => $fileId]);
    $db->prepare("UPDATE datasets SET total_downloads = total_downloads + 1 WHERE id = :id")
       ->execute([':id' => $file['dataset_id']]);

    // Determine file path on disk
    $filePath = UPLOAD_DIR . basename($file['file_path']);

    if (!file_exists($filePath)) {
        // File doesn't exist on disk — redirect to stored URL path
        $fileUrl = UPLOAD_URL . ltrim($file['file_path'], '/');
        header('Location: ' . $fileUrl);
        exit;
    }

    // Stream file to browser
    $ext      = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $mimeMap  = [
        'csv'  => 'text/csv',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pdf'  => 'application/pdf',
        'json' => 'application/json',
        'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
    ];
    $mime     = $mimeMap[$ext] ?? 'application/octet-stream';
    $fileName = sanitizeFilename($file['dataset_title']) . '.' . $ext;

    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Content-Length: ' . filesize($filePath));
    header('Cache-Control: no-store, no-cache');
    header('X-Content-Type-Options: nosniff');

    // Remove JSON content-type already set by router
    if (function_exists('header_remove')) {
        header_remove('Content-Type');
        header('Content-Type: ' . $mime);
    }

    readfile($filePath);
    exit;
}

function sanitizeFilename(string $name): string
{
    $name = preg_replace('/[^a-zA-Z0-9\s\-_]/', '', $name);
    $name = preg_replace('/\s+/', '_', trim($name));
    return substr($name, 0, 100);
}
