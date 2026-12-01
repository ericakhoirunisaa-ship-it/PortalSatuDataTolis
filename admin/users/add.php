<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';
requireRole('admin');

$db     = getDB();
$errors = [];
$old    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old      = $_POST;
    $username = trim($_POST['username']  ?? '');
    $email    = trim($_POST['email']     ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $password = $_POST['password']       ?? '';
    $role     = $_POST['role']           ?? 'editor';

    if (!$username)                                       $errors[] = 'Username wajib diisi.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))       $errors[] = 'Email tidak valid.';
    if (strlen($password) < 8)                            $errors[] = 'Password minimal 8 karakter.';
    if (!in_array($role, ['super_admin','admin','editor'])) $errors[] = 'Role tidak valid.';

    if (empty($errors)) {
        // Check duplicates
        $dup = $db->prepare('SELECT COUNT(*) FROM users WHERE username=:u OR email=:e');
        $dup->execute([':u'=>$username,':e'=>$email]);
        if ((int)$dup->fetchColumn()) {
            $errors[] = 'Username atau email sudah digunakan.';
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost'=>12]);
            $db->prepare("INSERT INTO users (username, email, password_hash, full_name, role) VALUES (:u,:e,:h,:n,:r)")
               ->execute([':u'=>$username,':e'=>$email,':h'=>$hash,':n'=>$fullName,':r'=>$role]);
            logAdminActivity($db,'create_user','user',(int)$db->lastInsertId(),"Created user: {$username}");
            flash('success',"Pengguna '{$username}' berhasil ditambahkan.");
            redirect('/admin/users/');
        }
    }
}

$pageTitle = 'Tambah Pengguna';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <a href="/admin/users/">Pengguna</a> / <span>Tambah</span>
</div>
<?php if (!empty($errors)): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e):?><li><?=h($e)?></li><?php endforeach?></ul></div><?php endif ?>
<div class="row"><div class="col-lg-6">
<div class="admin-card">
  <div class="admin-card-header"><h5>Tambah Pengguna Admin</h5></div>
  <div class="admin-card-body">
    <form method="POST" class="needs-validation" novalidate>
      <div class="mb-3">
        <label class="form-label">Username <span class="text-danger">*</span></label>
        <input type="text" name="username" class="form-control" value="<?=h($old['username']??'')?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label">Nama Lengkap</label>
        <input type="text" name="full_name" class="form-control" value="<?=h($old['full_name']??'')?>">
      </div>
      <div class="mb-3">
        <label class="form-label">Email <span class="text-danger">*</span></label>
        <input type="email" name="email" class="form-control" value="<?=h($old['email']??'')?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label">Password <span class="text-danger">*</span> <small class="text-muted">(min. 8 karakter)</small></label>
        <input type="password" name="password" class="form-control" required minlength="8">
      </div>
      <div class="mb-3">
        <label class="form-label">Role</label>
        <select name="role" class="form-select">
          <option value="editor"      <?= ($old['role']??'editor')==='editor'      ?'selected':'' ?>>Editor</option>
          <option value="admin"       <?= ($old['role']??'')==='admin'             ?'selected':'' ?>>Admin</option>
          <?php if (hasRole('super_admin')): ?>
          <option value="super_admin" <?= ($old['role']??'')==='super_admin'       ?'selected':'' ?>>Super Admin</option>
          <?php endif ?>
        </select>
      </div>
      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Simpan</button>
        <a href="/admin/users/" class="btn btn-outline-secondary">Batal</a>
      </div>
    </form>
  </div>
</div>
</div></div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
