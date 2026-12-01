<?php
/**
 * v1/categories.php — CRUD for categories
 */

declare(strict_types=1);

function handleCategories(string $method, ?string $id): void
{
    switch ($method) {
        case 'GET':
            $id !== null ? getCategory($id) : listCategories();
            break;
        case 'POST':
            requireAuth();
            createCategory();
            break;
        case 'PUT':
            requireAuth();
            if ($id === null) apiError('Category ID required', 400);
            updateCategory($id);
            break;
        case 'DELETE':
            requireAuth();
            if ($id === null) apiError('Category ID required', 400);
            deleteCategory($id);
            break;
        default:
            apiError('Method not allowed', 405);
    }
}

function listCategories(): void
{
    $db   = getDB();
    $stmt = $db->query(
        "SELECT id, name, slug, description, icon, color, dataset_count, created_at
           FROM categories
          ORDER BY name ASC"
    );
    $rows = $stmt->fetchAll();

    $result = array_map(fn($r) => [
        'id'            => (int)$r['id'],
        'name'          => $r['name'],
        'slug'          => $r['slug'],
        'description'   => $r['description'],
        'icon'          => $r['icon'],
        'color'         => $r['color'],
        'dataset_count' => (int)$r['dataset_count'],
        'created_at'    => $r['created_at'],
    ], $rows);

    apiSuccess($result, ['total' => count($result)]);
}

function getCategory(string $id): void
{
    $db    = getDB();
    $field = is_numeric($id) ? 'id' : 'slug';
    $stmt  = $db->prepare(
        "SELECT id, name, slug, description, icon, color, dataset_count, created_at
           FROM categories
          WHERE {$field} = :id"
    );
    $stmt->execute([':id' => $id]);
    $cat = $stmt->fetch();
    if (!$cat) apiError('Category not found', 404);

    $cat['id']            = (int)$cat['id'];
    $cat['dataset_count'] = (int)$cat['dataset_count'];
    apiSuccess($cat);
}

function createCategory(): void
{
    $db   = getDB();
    $data = getRequestBody();

    $name = trim($data['name'] ?? '');
    if ($name === '') apiError('name is required', 422);

    $slug = makeSlug($name);
    $slug = ensureUniqueSlug($db, 'categories', $slug);

    $stmt = $db->prepare(
        "INSERT INTO categories (name, slug, description, icon, color)
         VALUES (:name, :slug, :desc, :icon, :color)"
    );
    $stmt->execute([
        ':name'  => $name,
        ':slug'  => $slug,
        ':desc'  => $data['description'] ?? '',
        ':icon'  => $data['icon']        ?? 'fas fa-folder',
        ':color' => $data['color']       ?? '#1565C0',
    ]);

    getCategory((string)$db->lastInsertId());
}

function updateCategory(string $id): void
{
    $db   = getDB();
    $data = getRequestBody();

    $stmt = $db->prepare('SELECT * FROM categories WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $cat = $stmt->fetch();
    if (!$cat) apiError('Category not found', 404);

    $db->prepare(
        "UPDATE categories
            SET name = :name, description = :desc, icon = :icon, color = :color
          WHERE id = :id"
    )->execute([
        ':name'  => $data['name']        ?? $cat['name'],
        ':desc'  => $data['description'] ?? $cat['description'],
        ':icon'  => $data['icon']        ?? $cat['icon'],
        ':color' => $data['color']       ?? $cat['color'],
        ':id'    => $id,
    ]);

    getCategory($id);
}

function deleteCategory(string $id): void
{
    $db   = getDB();
    $stmt = $db->prepare('SELECT id FROM categories WHERE id = :id');
    $stmt->execute([':id' => $id]);
    if (!$stmt->fetch()) apiError('Category not found', 404);

    $count = $db->prepare('SELECT COUNT(*) FROM datasets WHERE category_id = :id AND status != \'archived\'');
    $count->execute([':id' => $id]);
    if ((int)$count->fetchColumn() > 0) {
        apiError('Cannot delete: category has active datasets', 409);
    }

    $db->prepare('DELETE FROM categories WHERE id = :id')->execute([':id' => $id]);
    apiSuccess(['message' => 'Category deleted']);
}
