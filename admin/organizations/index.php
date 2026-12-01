<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db   = getDB();
$q    = trim($_GET['q'] ?? '');
$where  = $q ? 'WHERE name LIKE :q OR description LIKE :q' : '';
$params = $q ? [':q' => "%{$q}%"] : [];

$stmt = $db->prepare("SELECT * FROM organizations {$where} ORDER BY name");
$stmt->execute($params);
$orgs = $stmt->fetchAll();

$pageTitle = 'Kelola Organisasi';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<?php renderFlash() ?>
<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <span>Organisasi</span>
</div>
<div class="admin-card">
  <div class="admin-card-header">
    <h5><i class="fas fa-building me-2 text-primary"></i>Daftar Organisasi</h5>
    <a href="/admin/organizations/add.php" class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i>Tambah</a>
  </div>
  <div class="admin-card-body pb-0">
    <form method="GET" class="filter-bar">
      <input type="text" name="q" class="form-control" placeholder="Cari organisasi..." value="<?= h($q) ?>">
      <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search me-1"></i>Cari</button>
      <a href="/admin/organizations/" class="btn btn-outline-secondary btn-sm">Reset</a>
    </form>
  </div>
  <div class="table-responsive">
    <table class="admin-table">
      <thead><tr><th>#</th><th>Nama</th><th>Slug</th><th>Icon</th><th>Dataset</th><th>Aksi</th></tr></thead>
      <tbody>
        <?php foreach ($orgs as $o): ?>
        <tr>
          <td class="text-muted small"><?= $o['id'] ?></td>
          <td>
            <div class="fw-semibold"><?= h($o['name']) ?></div>
            <small class="text-muted"><?= h(mb_strimwidth($o['description'] ?? '', 0, 60, '…')) ?></small>
          </td>
          <td class="text-muted small"><code><?= h($o['slug']) ?></code></td>
          <td><i class="<?= h($o['icon']) ?>"></i></td>
          <td><?= numFmt((int)$o['dataset_count']) ?></td>
          <td>
            <div class="d-flex gap-1">
              <a href="/admin/organizations/edit.php?id=<?= $o['id'] ?>" class="btn-action btn-edit"><i class="fas fa-edit"></i></a>
              <a href="/admin/organizations/delete.php?id=<?= $o['id'] ?>" class="btn-action btn-delete"
                 data-confirm="Hapus organisasi '<?= h($o['name']) ?>'? Pastikan tidak ada dataset aktif.">
                <i class="fas fa-trash"></i></a>
            </div>
          </td>
        </tr>
        <?php endforeach ?>
        <?php if (empty($orgs)): ?>
        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada organisasi.</td></tr>
        <?php endif ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
