<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';
requireRole('admin');

$db    = getDB();
$users = $db->query("SELECT id, username, email, full_name, role, is_active, last_login, created_at FROM users ORDER BY created_at DESC")->fetchAll();
$pageTitle = 'Kelola Pengguna';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<?php renderFlash() ?>
<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <span>Pengguna</span>
</div>
<div class="admin-card">
  <div class="admin-card-header">
    <h5><i class="fas fa-users-cog me-2 text-primary"></i>Daftar Pengguna Admin</h5>
    <a href="/admin/users/add.php" class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i>Tambah</a>
  </div>
  <div class="table-responsive">
    <table class="admin-table">
      <thead><tr><th>#</th><th>Username</th><th>Nama</th><th>Email</th><th>Role</th><th>Status</th><th>Login Terakhir</th><th>Aksi</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u): ?>
        <tr>
          <td class="text-muted small"><?= $u['id'] ?></td>
          <td class="fw-semibold"><?= h($u['username']) ?></td>
          <td><?= h($u['full_name'] ?? '-') ?></td>
          <td class="text-muted small"><?= h($u['email']) ?></td>
          <td>
            <span class="status-badge" style="background:<?= $u['role']==='super_admin'?'#e3f0ff':'#f3e5f5' ?>;color:<?= $u['role']==='super_admin'?'#1565c0':'#6a1b9a' ?>">
              <?= h($u['role']) ?>
            </span>
          </td>
          <td>
            <?php if ($u['is_active']): ?>
              <span class="status-badge badge-published">Aktif</span>
            <?php else: ?>
              <span class="status-badge badge-archived">Nonaktif</span>
            <?php endif ?>
          </td>
          <td class="text-muted small"><?= $u['last_login'] ? dateFmt($u['last_login']) : 'Belum pernah' ?></td>
          <td>
            <div class="d-flex gap-1">
              <a href="/admin/users/add.php?edit=<?= $u['id'] ?>" class="btn-action btn-edit" title="Edit"><i class="fas fa-edit"></i></a>
              <?php if ($u['id'] !== $currentUser['id']): ?>
              <a href="/admin/users/toggle.php?id=<?= $u['id'] ?>" class="btn-action <?= $u['is_active'] ? 'btn-delete' : 'btn-view' ?>"
                 data-confirm="<?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?> pengguna ini?"
                 title="<?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>">
                <i class="fas fa-<?= $u['is_active'] ? 'ban' : 'check' ?>"></i>
              </a>
              <?php endif ?>
              <a href="/admin/users/change_password.php?id=<?= $u['id'] ?>" class="btn-action btn-view" title="Ganti password"><i class="fas fa-key"></i></a>
            </div>
          </td>
        </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
