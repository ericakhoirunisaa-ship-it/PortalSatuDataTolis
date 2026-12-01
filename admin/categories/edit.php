<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
if (!$id) redirect('/admin/categories/');

$stmt = $db->prepare('SELECT * FROM categories WHERE id=:id');
$stmt->execute([':id'=>$id]);
$cat = $stmt->fetch();
if (!$cat) { flash('danger','Kategori tidak ditemukan.'); redirect('/admin/categories/'); }

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim($_POST['name']  ?? '');
    $desc  = trim($_POST['description'] ?? '');
    $icon  = trim($_POST['icon']  ?? 'fas fa-folder');
    $color = trim($_POST['color'] ?? '#1565C0');
    if (!$name) $errors[] = 'Nama wajib diisi.';
    if (empty($errors)) {
        $db->prepare("UPDATE categories SET name=:n, description=:d, icon=:i, color=:c WHERE id=:id")
           ->execute([':n'=>$name,':d'=>$desc,':i'=>$icon,':c'=>$color,':id'=>$id]);
        logAdminActivity($db,'update_cat','category',$id,"Updated: {$name}");
        flash('success','Kategori berhasil diperbarui.');
        redirect('/admin/categories/');
    }
    $cat = array_merge($cat, $_POST);
}
$pageTitle = 'Edit Kategori';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <a href="/admin/categories/">Kategori</a> / <span>Edit</span>
</div>
<?php if (!empty($errors)): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e):?><li><?=h($e)?></li><?php endforeach?></ul></div><?php endif ?>
<div class="row"><div class="col-lg-7">
<div class="admin-card">
  <div class="admin-card-header"><h5>Edit Kategori</h5></div>
  <div class="admin-card-body">
    <form method="POST" class="needs-validation" novalidate>
      <div class="mb-3">
        <label class="form-label">Nama <span class="text-danger">*</span></label>
        <input type="text" name="name" class="form-control" value="<?=h($cat['name'])?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label">Deskripsi</label>
        <textarea name="description" class="form-control" rows="2"><?=h($cat['description']??'')?></textarea>
      </div>
      <div class="row g-3">
        <div class="col-md-7">
          <label class="form-label">Icon</label>
          <div class="input-group">
            <span class="input-group-text" id="icon-prev"><i class="<?=h($cat['icon'])?>"></i></span>
            <input type="text" name="icon" class="form-control" value="<?=h($cat['icon'])?>"
              oninput="document.getElementById('icon-prev').innerHTML='<i class=\''+this.value+'\'></i>'">
          </div>
        </div>
        <div class="col-md-5">
          <label class="form-label">Warna</label>
          <div class="input-group">
            <input type="color" name="color" class="form-control form-control-color" value="<?=h($cat['color'])?>" id="color-picker" style="max-width:50px">
            <input type="text" id="color-hex" class="form-control" value="<?=h($cat['color'])?>">
          </div>
        </div>
      </div>
      <div class="d-flex gap-2 mt-3">
        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>Simpan</button>
        <a href="/admin/categories/" class="btn btn-outline-secondary">Batal</a>
      </div>
    </form>
  </div>
</div>
</div></div>
<script>
document.getElementById('color-picker').addEventListener('input', function() { document.getElementById('color-hex').value = this.value; });
document.getElementById('color-hex').addEventListener('input', function() { document.getElementById('color-picker').value = this.value; });
</script>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
