<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db     = getDB();
$id     = (int)($_GET['id'] ?? $currentUser['id']);
$errors = [];

// Only admins can change others' passwords; editors can only change own
if ($id !== $currentUser['id'] && !hasRole('admin')) {
    flash('danger','Akses ditolak.'); redirect('/admin/users/');
}

$stmt = $db->prepare('SELECT id, username FROM users WHERE id=:id');
$stmt->execute([':id'=>$id]);
$user = $stmt->fetch();
if (!$user) { flash('danger','Pengguna tidak ditemukan.'); redirect('/admin/users/'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPass    = $_POST['new_password']     ?? '';
    $confirmPass= $_POST['confirm_password'] ?? '';

    // If changing own password, require current password
    if ($id === $currentUser['id']) {
        $curPass = $_POST['current_password'] ?? '';
        $hashStmt = $db->prepare('SELECT password_hash FROM users WHERE id=:id');
        $hashStmt->execute([':id'=>$id]);
        $hash = $hashStmt->fetchColumn();
        if (!password_verify($curPass, $hash)) $errors[] = 'Password saat ini tidak tepat.';
    }
    if (strlen($newPass) < 8)       $errors[] = 'Password baru minimal 8 karakter.';
    if ($newPass !== $confirmPass)   $errors[] = 'Konfirmasi password tidak cocok.';

    if (empty($errors)) {
        $newHash = password_hash($newPass, PASSWORD_BCRYPT, ['cost'=>12]);
        $db->prepare('UPDATE users SET password_hash=:h WHERE id=:id')->execute([':h'=>$newHash,':id'=>$id]);
        logAdminActivity($db,'change_password','user',$id,"Changed password for: {$user['username']}");
        flash('success','Password berhasil diubah.');
        redirect($id === $currentUser['id'] ? '/admin/' : '/admin/users/');
    }
}

$pageTitle = 'Ganti Password';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <a href="/admin/users/">Pengguna</a> / <span>Ganti Password</span>
</div>
<?php if (!empty($errors)): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e):?><li><?=h($e)?></li><?php endforeach?></ul></div><?php endif ?>
<div class="row"><div class="col-lg-5">
<div class="admin-card">
  <div class="admin-card-header">
    <h5>Ganti Password — <?= h($user['username']) ?></h5>
  </div>
  <div class="admin-card-body">
    <form method="POST" class="needs-validation" novalidate>
      <?php if ($id === $currentUser['id']): ?>
      <div class="mb-3">
        <label class="form-label">Password Saat Ini <span class="text-danger">*</span></label>
        <input type="password" name="current_password" class="form-control" required>
      </div>
      <?php endif ?>
      <div class="mb-3">
        <label class="form-label">Password Baru <span class="text-danger">*</span></label>
        <input type="password" name="new_password" class="form-control" required minlength="8">
      </div>
      <div class="mb-3">
        <label class="form-label">Konfirmasi Password Baru <span class="text-danger">*</span></label>
        <input type="password" name="confirm_password" class="form-control" required>
      </div>
      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="fas fa-key me-2"></i>Ganti Password</button>
        <a href="/admin/users/" class="btn btn-outline-secondary">Batal</a>
      </div>
    </form>
  </div>
</div>
</div></div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
