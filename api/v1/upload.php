<?php
/**
 * v1/upload.php — Handle dataset file uploads (admin only)
 */

declare(strict_types=1);

function handleUpload(string $method): void
{
    if ($method !== 'POST') apiError('Method not allowed', 405);
    requireAuth();

    $datasetId = (int)($_POST['dataset_id'] ?? 0);
    $format    = strtoupper(trim($_POST['format'] ?? ''));

    if ($datasetId === 0) apiError('dataset_id is required', 422);
    if ($format === '')   apiError('format is required', 422);

    $db = getDB();

    // Verify dataset exists
    $dsStmt = $db->prepare('SELECT id, title FROM datasets WHERE id = :id');
    $dsStmt->execute([':id' => $datasetId]);
    $dataset = $dsStmt->fetch();
    if (!$dataset) apiError('Dataset not found', 404);

    if (!isset($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE) {
        apiError('No file uploaded', 422);
    }

    $file = $_FILES['file'];

    // Check upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload limit',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds form upload limit',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION  => 'Upload stopped by extension',
        ];
        apiError($errors[$file['error']] ?? 'Upload error', 422);
    }

    // Size check
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        apiError('File exceeds maximum allowed size (50 MB)', 422);
    }

    // Extension check
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_FORMATS, true)) {
        apiError('File type not allowed. Allowed: ' . implode(', ', ALLOWED_FORMATS), 422);
    }

    // MIME validation
    $finfo    = new finfo(FILEINFO_MIME_TYPE);
    $realMime = $finfo->file($file['tmp_name']);
    $allowedMimes = [
        'csv'  => ['text/csv', 'text/plain', 'application/csv'],
        'xls'  => ['application/vnd.ms-excel', 'application/xls'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'pdf'  => ['application/pdf'],
        'json' => ['application/json', 'text/plain'],
        'ods'  => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
    ];
    $validMimes = $allowedMimes[$ext] ?? [];
    if (!empty($validMimes) && !in_array($realMime, $validMimes, true)) {
        apiError("File MIME type ({$realMime}) does not match extension ({$ext})", 422);
    }

    // Ensure upload directory exists
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) {
        apiError('Could not create upload directory', 500);
    }

    // Generate unique filename
    $safeName = $datasetId . '_' . strtolower($format) . '_' . time() . '.' . $ext;
    $destPath = UPLOAD_DIR . $safeName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        apiError('Failed to save uploaded file', 500);
    }

    // Remove old file record for same format (optional — replace rather than duplicate)
    $old = $db->prepare(
        'SELECT id, file_path FROM dataset_files WHERE dataset_id = :did AND format = :fmt'
    );
    $old->execute([':did' => $datasetId, ':fmt' => strtoupper($format)]);
    $oldRow = $old->fetch();
    if ($oldRow) {
        $oldPath = UPLOAD_DIR . basename($oldRow['file_path']);
        if (file_exists($oldPath)) @unlink($oldPath);
        $db->prepare('DELETE FROM dataset_files WHERE id = :id')->execute([':id' => $oldRow['id']]);
    }

    // Insert new record
    $ins = $db->prepare(
        "INSERT INTO dataset_files (dataset_id, format, file_path, file_size)
         VALUES (:did, :fmt, :path, :size)"
    );
    $ins->execute([
        ':did'  => $datasetId,
        ':fmt'  => strtoupper($format),
        ':path' => $safeName,
        ':size' => $file['size'],
    ]);

    $newId = (int)$db->lastInsertId();

    logActivity(
        $db,
        $_SESSION['user_id'] ?? null,
        'upload_file',
        'dataset_file',
        $newId,
        "Uploaded {$format} for dataset #{$datasetId}"
    );

    apiSuccess([
        'id'           => $newId,
        'dataset_id'   => $datasetId,
        'format'       => strtoupper($format),
        'file_path'    => $safeName,
        'download_url' => APP_URL . '/api/v1/download/' . $newId,
        'file_size'    => $file['size'],
    ], [], 201);
}
