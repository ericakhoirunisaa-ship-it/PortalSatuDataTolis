<?php
/**
 * v1/datasets.php — CRUD for datasets
 */

declare(strict_types=1);

function handleDatasets(string $method, ?string $id): void
{
    switch ($method) {
        case 'GET':
            $id !== null ? getDataset($id) : listDatasets();
            break;
        case 'POST':
            requireAuth();
            createDataset();
            break;
        case 'PUT':
            requireAuth();
            if ($id === null) apiError('Dataset ID required', 400);
            updateDataset($id);
            break;
        case 'DELETE':
            requireAuth();
            if ($id === null) apiError('Dataset ID required', 400);
            deleteDataset($id);
            break;
        default:
            apiError('Method not allowed', 405);
    }
}

// ── LIST ─────────────────────────────────────────────────────────────────────

function listDatasets(): void
{
    $db = getDB();

    $page     = max(1, (int)($_GET['page']     ?? 1));
    $perPage  = min(100, max(1, (int)($_GET['per_page'] ?? 12)));
    $q        = trim($_GET['q']            ?? '');
    $category = trim($_GET['category']     ?? '');
    $org      = trim($_GET['organization'] ?? '');
    $format   = strtoupper(trim($_GET['format'] ?? ''));
    $year     = trim($_GET['year']         ?? '');
    $sort     = $_GET['sort']              ?? 'newest';
    $featured = $_GET['featured']          ?? null;
    $status   = $_GET['status']            ?? 'published';

    $where  = ['d.status = :status'];
    $params = [':status' => $status];

    if ($q !== '') {
        $where[]          = '(d.title LIKE :q OR d.description LIKE :q OR d.tags LIKE :q)';
        $params[':q']     = "%{$q}%";
    }
    if ($category !== '') {
        $where[]             = 'c.slug = :cat';
        $params[':cat']      = $category;
    }
    if ($org !== '') {
        $where[]             = 'o.slug = :org';
        $params[':org']      = $org;
    }
    if ($year !== '') {
        $where[]             = 'YEAR(d.published_at) = :year';
        $params[':year']     = $year;
    }
    if ($featured !== null) {
        $where[]              = 'd.featured = :featured';
        $params[':featured']  = $featured ? 1 : 0;
    }

    $whereSQL = implode(' AND ', $where);

    $orderSQL = match ($sort) {
        'oldest'    => 'd.published_at ASC',
        'popular'   => 'd.views DESC',
        'downloads' => 'd.total_downloads DESC',
        'az'        => 'd.title ASC',
        default     => 'd.published_at DESC',
    };

    // Filter by format via subquery
    $formatJoin = '';
    if ($format !== '') {
        $formatJoin          = 'INNER JOIN dataset_files df_filter
                                 ON df_filter.dataset_id = d.id
                                AND df_filter.format = :fmt';
        $params[':fmt']      = $format;
    }

    // Count total
    $countSQL = "SELECT COUNT(DISTINCT d.id)
                   FROM datasets d
                   JOIN organizations o ON o.id = d.organization_id
                   JOIN categories    c ON c.id = d.category_id
                   {$formatJoin}
                  WHERE {$whereSQL}";
    $countStmt = $db->prepare($countSQL);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $offset = ($page - 1) * $perPage;

    $sql = "SELECT d.id, d.title, d.slug, d.description,
                   d.license, d.update_frequency, d.tags,
                   d.views, d.total_downloads, d.featured,
                   d.status, d.published_at, d.created_at,
                   o.id   AS org_id,   o.name AS org_name,   o.slug AS org_slug,   o.icon AS org_icon,
                   c.id   AS cat_id,   c.name AS cat_name,   c.slug AS cat_slug,   c.color AS cat_color,   c.icon AS cat_icon
              FROM datasets d
              JOIN organizations o ON o.id = d.organization_id
              JOIN categories    c ON c.id = d.category_id
              {$formatJoin}
             WHERE {$whereSQL}
          GROUP BY d.id
          ORDER BY {$orderSQL}
             LIMIT :limit OFFSET :offset";

    $stmt = $db->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    // Attach files to each dataset
    $datasets = [];
    foreach ($rows as $row) {
        $datasets[] = formatDatasetRow($row);
    }

    if (!empty($datasets)) {
        $ids      = array_column($datasets, 'id');
        $files    = fetchFilesForDatasets($db, $ids);
        foreach ($datasets as &$ds) {
            $ds['files'] = $files[$ds['id']] ?? [];
        }
        unset($ds);
    }

    apiSuccess($datasets, [
        'total'    => $total,
        'page'     => $page,
        'per_page' => $perPage,
        'pages'    => (int)ceil($total / $perPage),
    ]);
}

// ── SINGLE ───────────────────────────────────────────────────────────────────

function getDataset(string $id): void
{
    $db = getDB();

    $field = is_numeric($id) ? 'd.id' : 'd.slug';
    $sql   = "SELECT d.id, d.title, d.slug, d.description,
                     d.license, d.update_frequency, d.tags,
                     d.views, d.total_downloads, d.featured,
                     d.status, d.published_at, d.created_at,
                     o.id   AS org_id,   o.name AS org_name,   o.slug AS org_slug,
                     o.icon AS org_icon, o.description AS org_description,
                     c.id   AS cat_id,   c.name AS cat_name,   c.slug AS cat_slug,
                     c.color AS cat_color, c.icon AS cat_icon
                FROM datasets d
                JOIN organizations o ON o.id = d.organization_id
                JOIN categories    c ON c.id = d.category_id
               WHERE {$field} = :id
                 AND d.status != 'archived'
               LIMIT 1";

    $stmt = $db->prepare($sql);
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();

    if (!$row) apiError('Dataset not found', 404);

    // Increment view count (best-effort)
    $db->prepare('UPDATE datasets SET views = views + 1 WHERE id = :id')
       ->execute([':id' => $row['id']]);

    $dataset = formatDatasetRow($row);
    $files   = fetchFilesForDatasets($db, [$row['id']]);
    $dataset['files'] = $files[$row['id']] ?? [];

    // Related datasets
    $relStmt = $db->prepare(
        "SELECT d.id, d.title, d.slug, d.total_downloads, d.published_at,
                o.name AS org_name
           FROM datasets d
           JOIN organizations o ON o.id = d.organization_id
          WHERE d.category_id = :cat
            AND d.id != :id
            AND d.status = 'published'
          ORDER BY d.total_downloads DESC
          LIMIT 4"
    );
    $relStmt->execute([':cat' => $row['cat_id'], ':id' => $row['id']]);
    $dataset['related'] = $relStmt->fetchAll();

    apiSuccess($dataset);
}

// ── CREATE ───────────────────────────────────────────────────────────────────

function createDataset(): void
{
    $db   = getDB();
    $data = getRequestBody();

    $title   = trim($data['title']            ?? '');
    $desc    = trim($data['description']       ?? '');
    $orgId   = (int)($data['organization_id']  ?? 0);
    $catId   = (int)($data['category_id']      ?? 0);

    if ($title === '' || $desc === '' || $orgId === 0 || $catId === 0) {
        apiError('title, description, organization_id and category_id are required', 422);
    }

    $slug = makeSlug($title);
    $slug = ensureUniqueSlug($db, 'datasets', $slug);

    $stmt = $db->prepare(
        "INSERT INTO datasets
            (title, slug, description, organization_id, category_id, license,
             update_frequency, tags, featured, status, published_at)
         VALUES
            (:title, :slug, :description, :org_id, :cat_id, :license,
             :freq, :tags, :featured, :status, :pub_at)"
    );
    $stmt->execute([
        ':title'       => $title,
        ':slug'        => $slug,
        ':description' => $desc,
        ':org_id'      => $orgId,
        ':cat_id'      => $catId,
        ':license'     => $data['license']          ?? 'CC-BY 4.0',
        ':freq'        => $data['update_frequency'] ?? 'Tahunan',
        ':tags'        => $data['tags']             ?? '',
        ':featured'    => isset($data['featured']) && $data['featured'] ? 1 : 0,
        ':status'      => $data['status']           ?? 'published',
        ':pub_at'      => $data['published_at']     ?? date('Y-m-d'),
    ]);

    $newId = (int)$db->lastInsertId();
    updateEntityCount($db, $orgId, $catId);

    logActivity($db, $_SESSION['user_id'] ?? null, 'create_dataset', 'dataset', $newId, "Created dataset: {$title}");

    getDataset((string)$newId);
}

// ── UPDATE ───────────────────────────────────────────────────────────────────

function updateDataset(string $id): void
{
    $db   = getDB();
    $data = getRequestBody();

    // Fetch existing
    $existing = $db->prepare('SELECT * FROM datasets WHERE id = :id');
    $existing->execute([':id' => $id]);
    $ds = $existing->fetch();
    if (!$ds) apiError('Dataset not found', 404);

    $title   = trim($data['title']            ?? $ds['title']);
    $desc    = trim($data['description']       ?? $ds['description']);
    $orgId   = (int)($data['organization_id']  ?? $ds['organization_id']);
    $catId   = (int)($data['category_id']      ?? $ds['category_id']);

    // Re-slug only if title changed
    $slug = $ds['slug'];
    if (trim($data['title'] ?? '') !== '' && $data['title'] !== $ds['title']) {
        $slug = makeSlug($title);
        $slug = ensureUniqueSlug($db, 'datasets', $slug, (int)$id);
    }

    $stmt = $db->prepare(
        "UPDATE datasets
            SET title = :title, slug = :slug, description = :desc,
                organization_id = :org, category_id = :cat,
                license = :license, update_frequency = :freq,
                tags = :tags, featured = :featured, status = :status,
                published_at = :pub_at
          WHERE id = :id"
    );
    $stmt->execute([
        ':title'   => $title,
        ':slug'    => $slug,
        ':desc'    => $desc,
        ':org'     => $orgId,
        ':cat'     => $catId,
        ':license' => $data['license']          ?? $ds['license'],
        ':freq'    => $data['update_frequency'] ?? $ds['update_frequency'],
        ':tags'    => $data['tags']             ?? $ds['tags'],
        ':featured'=> isset($data['featured']) ? ($data['featured'] ? 1 : 0) : $ds['featured'],
        ':status'  => $data['status']           ?? $ds['status'],
        ':pub_at'  => $data['published_at']     ?? $ds['published_at'],
        ':id'      => $id,
    ]);

    updateEntityCount($db, $orgId, $catId);
    logActivity($db, $_SESSION['user_id'] ?? null, 'update_dataset', 'dataset', (int)$id, "Updated dataset: {$title}");

    getDataset($id);
}

// ── SOFT DELETE ───────────────────────────────────────────────────────────────

function deleteDataset(string $id): void
{
    $db = getDB();

    $stmt = $db->prepare("SELECT id, title, organization_id, category_id FROM datasets WHERE id = :id");
    $stmt->execute([':id' => $id]);
    $ds = $stmt->fetch();
    if (!$ds) apiError('Dataset not found', 404);

    $db->prepare("UPDATE datasets SET status = 'archived' WHERE id = :id")
       ->execute([':id' => $id]);

    updateEntityCount($db, $ds['organization_id'], $ds['category_id']);
    logActivity($db, $_SESSION['user_id'] ?? null, 'delete_dataset', 'dataset', (int)$id, "Archived dataset: {$ds['title']}");

    apiSuccess(['message' => 'Dataset archived successfully']);
}

// ── HELPERS ──────────────────────────────────────────────────────────────────

function formatDatasetRow(array $row): array
{
    return [
        'id'               => (int)$row['id'],
        'title'            => $row['title'],
        'slug'             => $row['slug'],
        'description'      => $row['description'],
        'license'          => $row['license'],
        'update_frequency' => $row['update_frequency'],
        'tags'             => $row['tags'] ? array_map('trim', explode(',', $row['tags'])) : [],
        'views'            => (int)$row['views'],
        'total_downloads'  => (int)$row['total_downloads'],
        'featured'         => (bool)$row['featured'],
        'status'           => $row['status'],
        'published_at'     => $row['published_at'],
        'created_at'       => $row['created_at'],
        'organization'     => [
            'id'          => (int)$row['org_id'],
            'name'        => $row['org_name'],
            'slug'        => $row['org_slug'],
            'icon'        => $row['org_icon'],
            'description' => $row['org_description'] ?? null,
        ],
        'category'         => [
            'id'    => (int)$row['cat_id'],
            'name'  => $row['cat_name'],
            'slug'  => $row['cat_slug'],
            'color' => $row['cat_color'],
            'icon'  => $row['cat_icon'],
        ],
    ];
}

function fetchFilesForDatasets(PDO $db, array $ids): array
{
    if (empty($ids)) return [];
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt         = $db->prepare(
        "SELECT id, dataset_id, format, file_path, file_size, download_count, created_at
           FROM dataset_files
          WHERE dataset_id IN ({$placeholders})
          ORDER BY dataset_id, format"
    );
    $stmt->execute($ids);
    $result = [];
    foreach ($stmt->fetchAll() as $file) {
        $dsId              = (int)$file['dataset_id'];
        $result[$dsId][]   = [
            'id'             => (int)$file['id'],
            'format'         => $file['format'],
            'file_path'      => $file['file_path'],
            'download_url'   => APP_URL . '/api/v1/download/' . $file['id'],
            'file_size'      => (int)$file['file_size'],
            'download_count' => (int)$file['download_count'],
        ];
    }
    return $result;
}

function ensureUniqueSlug(PDO $db, string $table, string $slug, int $excludeId = 0): string
{
    $base    = $slug;
    $counter = 1;
    while (true) {
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE slug = :slug AND id != :id"
        );
        $stmt->execute([':slug' => $slug, ':id' => $excludeId]);
        if ((int)$stmt->fetchColumn() === 0) break;
        $slug = $base . '-' . $counter++;
    }
    return $slug;
}

function updateEntityCount(PDO $db, int $orgId, int $catId): void
{
    $db->prepare(
        "UPDATE organizations
            SET dataset_count = (
                SELECT COUNT(*) FROM datasets
                 WHERE organization_id = :id AND status = 'published'
            )
          WHERE id = :id"
    )->execute([':id' => $orgId]);

    $db->prepare(
        "UPDATE categories
            SET dataset_count = (
                SELECT COUNT(*) FROM datasets
                 WHERE category_id = :id AND status = 'published'
            )
          WHERE id = :id"
    )->execute([':id' => $catId]);
}

function logActivity(PDO $db, ?int $userId, string $action, string $targetType, int $targetId, string $desc): void
{
    try {
        $db->prepare(
            "INSERT INTO activity_logs (user_id, action, target_type, target_id, description)
             VALUES (:uid, :action, :ttype, :tid, :desc)"
        )->execute([
            ':uid'    => $userId,
            ':action' => $action,
            ':ttype'  => $targetType,
            ':tid'    => $targetId,
            ':desc'   => $desc,
        ]);
    } catch (PDOException) {
        // Non-critical — don't break the response
    }
}
