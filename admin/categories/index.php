<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db   = getDB();
$cats = $db->query("SELECT * FROM categories ORDER BY name")->fetchAll();
$pageTitle = 'Kelola Kategori';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<?php renderFlash() ?>
<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <span>Kategori</span>
</div>
<div class="admin-card">
  <div class="admin-card-header">
    <h5><i class="fas fa-tags me-2 text-primary"></i>Daftar Kategori</h5>
    <a href="/admin/categories/add.php" class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i>Tambah</a>
  </div>
  <div class="table-responsive">
    <table class="admin-table">
      <thead><tr><th>#</th><th>Nama</th><th>Slug</th><th>Icon</th><th>Warna</th><th>Dataset</th><th>Aksi</th></tr></thead>
      <tbody>
        <?php foreach ($cats as $c): ?>
        <tr>
          <td class="text-muted small"><?= $c['id'] ?></td>
          <td class="fw-semibold"><?= h($c['name']) ?></td>
          <td class="text-muted small"><code><?= h($c['slug']) ?></code></td>
          <td><i class="<?= h($c['icon']) ?>"></i></td>
          <td>
            <span style="display:inline-block;width:20px;height:20px;border-radius:4px;background:<?= h($c['color']) ?>"></span>
            <code class="ms-1 small"><?= h($c['color']) ?></code>
          </td>
          <td><?= numFmt((int)$c['dataset_count']) ?></td>
          <td>
            <div class="d-flex gap-1">
              <a href="/admin/categories/edit.php?id=<?= $c['id'] ?>" class="btn-action btn-edit"><i class="fas fa-edit"></i></a>
              <a href="/admin/categories/delete.php?id=<?= $c['id'] ?>" class="btn-action btn-delete"
                 data-confirm="Hapus kategori '<?= h($c['name']) ?>'?"><i class="fas fa-trash"></i></a>
            </div>
          </td>
        </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
