<?php
/**
 * v1/organizations.php — CRUD for organizations
 */

declare(strict_types=1);

function handleOrganizations(string $method, ?string $id): void
{
    switch ($method) {
        case 'GET':
            $id !== null ? getOrganization($id) : listOrganizations();
            break;
        case 'POST':
            requireAuth();
            createOrganization();
            break;
        case 'PUT':
            requireAuth();
            if ($id === null) apiError('Organization ID required', 400);
            updateOrganization($id);
            break;
        case 'DELETE':
            requireAuth();
            if ($id === null) apiError('Organization ID required', 400);
            deleteOrganization($id);
            break;
        default:
            apiError('Method not allowed', 405);
    }
}

function listOrganizations(): void
{
    $db    = getDB();
    $q     = trim($_GET['q'] ?? '');
    $where = [];
    $params = [];

    if ($q !== '') {
        $where[]      = '(name LIKE :q OR description LIKE :q)';
        $params[':q'] = "%{$q}%";
    }

    $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $stmt = $db->prepare(
        "SELECT id, name, slug, description, icon, dataset_count, created_at
           FROM organizations
           {$whereSQL}
          ORDER BY name ASC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $result = array_map(fn($r) => [
        'id'            => (int)$r['id'],
        'name'          => $r['name'],
        'slug'          => $r['slug'],
        'description'   => $r['description'],
        'icon'          => $r['icon'],
        'dataset_count' => (int)$r['dataset_count'],
        'created_at'    => $r['created_at'],
    ], $rows);

    apiSuccess($result, ['total' => count($result)]);
}

function getOrganization(string $id): void
{
    $db    = getDB();
    $field = is_numeric($id) ? 'id' : 'slug';
    $stmt  = $db->prepare(
        "SELECT id, name, slug, description, icon, dataset_count, created_at
           FROM organizations
          WHERE {$field} = :id"
    );
    $stmt->execute([':id' => $id]);
    $org = $stmt->fetch();
    if (!$org) apiError('Organization not found', 404);

    $org['id']            = (int)$org['id'];
    $org['dataset_count'] = (int)$org['dataset_count'];
    apiSuccess($org);
}

function createOrganization(): void
{
    $db   = getDB();
    $data = getRequestBody();

    $name = trim($data['name'] ?? '');
    if ($name === '') apiError('name is required', 422);

    $slug = makeSlug($name);
    $slug = ensureUniqueSlug($db, 'organizations', $slug);

    $stmt = $db->prepare(
        "INSERT INTO organizations (name, slug, description, icon)
         VALUES (:name, :slug, :desc, :icon)"
    );
    $stmt->execute([
        ':name' => $name,
        ':slug' => $slug,
        ':desc' => $data['description'] ?? '',
        ':icon' => $data['icon']        ?? 'fas fa-building',
    ]);

    getOrganization((string)$db->lastInsertId());
}

function updateOrganization(string $id): void
{
    $db   = getDB();
    $data = getRequestBody();

    $stmt = $db->prepare('SELECT * FROM organizations WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $org = $stmt->fetch();
    if (!$org) apiError('Organization not found', 404);

    $db->prepare(
        "UPDATE organizations
            SET name = :name, description = :desc, icon = :icon
          WHERE id = :id"
    )->execute([
        ':name' => $data['name']        ?? $org['name'],
        ':desc' => $data['description'] ?? $org['description'],
        ':icon' => $data['icon']        ?? $org['icon'],
        ':id'   => $id,
    ]);

    getOrganization($id);
}

function deleteOrganization(string $id): void
{
    $db   = getDB();
    $stmt = $db->prepare('SELECT id FROM organizations WHERE id = :id');
    $stmt->execute([':id' => $id]);
    if (!$stmt->fetch()) apiError('Organization not found', 404);

    // Check for datasets
    $count = $db->prepare('SELECT COUNT(*) FROM datasets WHERE organization_id = :id AND status != \'archived\'');
    $count->execute([':id' => $id]);
    if ((int)$count->fetchColumn() > 0) {
        apiError('Cannot delete: organization has active datasets', 409);
    }

    $db->prepare('DELETE FROM organizations WHERE id = :id')->execute([':id' => $id]);
    apiSuccess(['message' => 'Organization deleted']);
}
