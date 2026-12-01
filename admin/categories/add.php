<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db = getDB(); $errors = []; $old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old   = $_POST;
    $name  = trim($_POST['name']  ?? '');
    $desc  = trim($_POST['description'] ?? '');
    $icon  = trim($_POST['icon']  ?? 'fas fa-folder');
    $color = trim($_POST['color'] ?? '#1565C0');
    if (!$name) $errors[] = 'Nama kategori wajib diisi.';
    if (empty($errors)) {
        $slug = slugify($name);
        $base = $slug; $i = 1;
        while(true) { $s=$db->prepare('SELECT COUNT(*) FROM categories WHERE slug=:s'); $s->execute([':s'=>$slug]); if(!(int)$s->fetchColumn()) break; $slug=$base.'-'.$i++; }
        $db->prepare("INSERT INTO categories (name, slug, description, icon, color) VALUES (:n,:s,:d,:i,:c)")
           ->execute([':n'=>$name,':s'=>$slug,':d'=>$desc,':i'=>$icon,':c'=>$color]);
        logAdminActivity($db,'create_cat','category',(int)$db->lastInsertId(),"Created: {$name}");
        flash('success',"Kategori '{$name}' berhasil ditambahkan.");
        redirect('/admin/categories/');
    }
}
$pageTitle = 'Tambah Kategori';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <a href="/admin/categories/">Kategori</a> / <span>Tambah</span>
</div>
<?php if (!empty($errors)): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e):?><li><?=h($e)?></li><?php endforeach?></ul></div><?php endif ?>
<div class="row"><div class="col-lg-7">
<div class="admin-card">
  <div class="admin-card-header"><h5>Tambah Kategori</h5></div>
  <div class="admin-card-body">
    <form method="POST" class="needs-validation" novalidate>
      <div class="mb-3">
        <label class="form-label">Nama <span class="text-danger">*</span></label>
        <input type="text" id="input-title" name="name" class="form-control" value="<?=h($old['name']??'')?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label">Slug</label>
        <input type="text" id="input-slug" name="slug" class="form-control" value="<?=h($old['slug']??'')?>" placeholder="auto">
      </div>
      <div class="mb-3">
        <label class="form-label">Deskripsi</label>
        <textarea name="description" class="form-control" rows="2"><?=h($old['description']??'')?></textarea>
      </div>
      <div class="row g-3">
        <div class="col-md-7">
          <label class="form-label">Icon <small class="text-muted">(Font Awesome)</small></label>
          <div class="input-group">
            <span class="input-group-text" id="icon-prev"><i class="<?=h($old['icon']??'fas fa-folder')?>"></i></span>
            <input type="text" name="icon" class="form-control" value="<?=h($old['icon']??'fas fa-folder')?>"
              oninput="document.getElementById('icon-prev').innerHTML='<i class=\''+this.value+'\'></i>'">
          </div>
        </div>
        <div class="col-md-5">
          <label class="form-label">Warna</label>
          <div class="input-group">
            <input type="color" name="color" class="form-control form-control-color" value="<?=h($old['color']??'#1565C0')?>" style="max-width:50px">
            <input type="text" id="color-hex" class="form-control" value="<?=h($old['color']??'#1565C0')?>">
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
document.querySelector('input[type=color]').addEventListener('input', function() {
  document.getElementById('color-hex').value = this.value;
});
document.getElementById('color-hex').addEventListener('input', function() {
  document.querySelector('input[type=color]').value = this.value;
});
</script>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
