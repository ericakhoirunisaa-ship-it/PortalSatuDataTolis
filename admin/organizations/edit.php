<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
if (!$id) redirect('/admin/organizations/');

$stmt = $db->prepare('SELECT * FROM organizations WHERE id=:id');
$stmt->execute([':id'=>$id]);
$org = $stmt->fetch();
if (!$org) { flash('danger','Organisasi tidak ditemukan.'); redirect('/admin/organizations/'); }

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $icon = trim($_POST['icon'] ?? 'fas fa-building');
    if (!$name) $errors[] = 'Nama wajib diisi.';
    if (empty($errors)) {
        $db->prepare("UPDATE organizations SET name=:n, description=:d, icon=:i WHERE id=:id")
           ->execute([':n'=>$name,':d'=>$desc,':i'=>$icon,':id'=>$id]);
        logAdminActivity($db,'update_org','organization',$id,"Updated: {$name}");
        flash('success','Organisasi berhasil diperbarui.');
        redirect('/admin/organizations/');
    }
    $org = array_merge($org, $_POST);
}
$pageTitle = 'Edit Organisasi';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <a href="/admin/organizations/">Organisasi</a> / <span>Edit</span>
</div>
<?php if (!empty($errors)): ?>
<div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e):?><li><?=h($e)?></li><?php endforeach?></ul></div>
<?php endif ?>
<div class="row"><div class="col-lg-7">
<div class="admin-card">
  <div class="admin-card-header"><h5>Edit Organisasi</h5></div>
  <div class="admin-card-body">
    <form method="POST" class="needs-validation" novalidate>
      <div class="mb-3">
        <label class="form-label">Nama <span class="text-danger">*</span></label>
        <input type="text" id="input-title" name="name" class="form-control" value="<?=h($org['name'])?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label">Slug <small class="text-muted">(read-only)</small></label>
        <input type="text" class="form-control bg-light" value="<?=h($org['slug'])?>" readonly>
      </div>
      <div class="mb-3">
        <label class="form-label">Deskripsi</label>
        <textarea name="description" class="form-control" rows="3"><?=h($org['description']??'')?></textarea>
      </div>
      <div class="mb-3">
        <label class="form-label">Icon</label>
        <div class="input-group">
          <span class="input-group-text" id="icon-preview"><i class="<?=h($org['icon'])?>"></i></span>
          <input type="text" name="icon" class="form-control" value="<?=h($org['icon'])?>"
            oninput="document.getElementById('icon-preview').innerHTML='<i class=\''+this.value+'\'></i>'">
        </div>
      </div>
      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Simpan</button>
        <a href="/admin/organizations/" class="btn btn-outline-secondary">Batal</a>
      </div>
    </form>
  </div>
</div>
</div></div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
