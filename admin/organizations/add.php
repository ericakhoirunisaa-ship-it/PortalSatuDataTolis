<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db = getDB(); $errors = []; $old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old  = $_POST;
    $name = trim($_POST['name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $icon = trim($_POST['icon'] ?? 'fas fa-building');
    if (!$name) $errors[] = 'Nama organisasi wajib diisi.';
    if (empty($errors)) {
        $slug = slugify($name);
        $base = $slug; $i = 1;
        while (true) {
            $s = $db->prepare('SELECT COUNT(*) FROM organizations WHERE slug=:s');
            $s->execute([':s' => $slug]);
            if (!(int)$s->fetchColumn()) break;
            $slug = $base . '-' . $i++;
        }
        $db->prepare("INSERT INTO organizations (name, slug, description, icon) VALUES (:n,:s,:d,:i)")
           ->execute([':n'=>$name,':s'=>$slug,':d'=>$desc,':i'=>$icon]);
        logAdminActivity($db,'create_org','organization',(int)$db->lastInsertId(),"Created: {$name}");
        flash('success',"Organisasi '{$name}' berhasil ditambahkan.");
        redirect('/admin/organizations/');
    }
}
$pageTitle = 'Tambah Organisasi';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <a href="/admin/organizations/">Organisasi</a> / <span>Tambah</span>
</div>
<?php if (!empty($errors)): ?>
<div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e): ?><li><?=h($e)?></li><?php endforeach ?></ul></div>
<?php endif ?>
<div class="row"><div class="col-lg-7">
<div class="admin-card">
  <div class="admin-card-header"><h5>Tambah Organisasi</h5></div>
  <div class="admin-card-body">
    <form method="POST" class="needs-validation" novalidate>
      <div class="mb-3">
        <label class="form-label">Nama Organisasi <span class="text-danger">*</span></label>
        <input type="text" id="input-title" name="name" class="form-control" value="<?=h($old['name']??'')?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label">Slug <small class="text-muted">(auto-generate)</small></label>
        <input type="text" id="input-slug" name="slug" class="form-control" value="<?=h($old['slug']??'')?>" placeholder="auto">
      </div>
      <div class="mb-3">
        <label class="form-label">Deskripsi</label>
        <textarea name="description" class="form-control" rows="3"><?=h($old['description']??'')?></textarea>
      </div>
      <div class="mb-3">
        <label class="form-label">Icon <small class="text-muted">(Font Awesome class, e.g. fas fa-building)</small></label>
        <div class="input-group">
          <span class="input-group-text" id="icon-preview"><i class="<?=h($old['icon']??'fas fa-building')?>"></i></span>
          <input type="text" name="icon" class="form-control" id="icon-input" value="<?=h($old['icon']??'fas fa-building')?>" oninput="document.getElementById('icon-preview').innerHTML='<i class=\''+this.value+'\'></i>'">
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
