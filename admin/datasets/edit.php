<?php
/**
 * admin/datasets/edit.php — Edit existing dataset
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/config.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
if (!$id) redirect('/admin/datasets/');

$dsStmt = $db->prepare(
    "SELECT d.*, o.name AS org_name, c.name AS cat_name
       FROM datasets d
       JOIN organizations o ON o.id = d.organization_id
       JOIN categories    c ON c.id = d.category_id
      WHERE d.id = :id"
);
$dsStmt->execute([':id' => $id]);
$dataset = $dsStmt->fetch();
if (!$dataset) { flash('danger', 'Dataset tidak ditemukan.'); redirect('/admin/datasets/'); }

$filesStmt = $db->prepare("SELECT * FROM dataset_files WHERE dataset_id = :id ORDER BY format");
$filesStmt->execute([':id' => $id]);
$existingFiles = [];
foreach ($filesStmt->fetchAll() as $f) $existingFiles[$f['format']] = $f;

$orgs   = $db->query("SELECT id, name FROM organizations ORDER BY name")->fetchAll();
$cats   = $db->query("SELECT id, name FROM categories ORDER BY name")->fetchAll();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title   = trim($_POST['title']            ?? '');
    $slug    = trim($_POST['slug']             ?? '');
    $desc    = trim($_POST['description']      ?? '');
    $orgId   = (int)($_POST['organization_id'] ?? 0);
    $catId   = (int)($_POST['category_id']     ?? 0);
    $license = $_POST['license']               ?? 'CC-BY 4.0';
    $freq    = $_POST['update_frequency']      ?? 'Tahunan';
    $tags    = trim($_POST['tags']             ?? '');
    $pubAt   = $_POST['published_at']          ?? $dataset['published_at'];
    $status  = $_POST['status']               ?? 'published';
    $featured= isset($_POST['featured']) ? 1 : 0;

    if (!$title) $errors[] = 'Judul wajib diisi.';
    if (!$desc)  $errors[] = 'Deskripsi wajib diisi.';
    if (!$orgId) $errors[] = 'Organisasi wajib dipilih.';
    if (!$catId) $errors[] = 'Kategori wajib dipilih.';

    if (empty($errors)) {
        if (!$slug) $slug = slugify($title);
        // Unique slug excluding current
        $base = $slug; $i = 1;
        while (true) {
            $s = $db->prepare('SELECT COUNT(*) FROM datasets WHERE slug = :s AND id != :id');
            $s->execute([':s' => $slug, ':id' => $id]);
            if ((int)$s->fetchColumn() === 0) break;
            $slug = $base . '-' . $i++;
        }

        $db->prepare(
            "UPDATE datasets SET title=:title, slug=:slug, description=:desc,
                organization_id=:org, category_id=:cat, license=:lic,
                update_frequency=:freq, tags=:tags, featured=:feat,
                status=:status, published_at=:pub
              WHERE id=:id"
        )->execute([
            ':title'  => $title, ':slug'  => $slug, ':desc'   => $desc,
            ':org'    => $orgId, ':cat'   => $catId,':lic'    => $license,
            ':freq'   => $freq,  ':tags'  => $tags, ':feat'   => $featured,
            ':status' => $status,':pub'   => $pubAt,':id'     => $id,
        ]);

        // Update counts
        foreach ([
            [$dataset['organization_id'], 'organization_id'],
            [$orgId,                      'organization_id'],
        ] as [$oid]) {
            $db->prepare("UPDATE organizations SET dataset_count=(SELECT COUNT(*) FROM datasets WHERE organization_id=:id AND status='published') WHERE id=:id")->execute([':id'=>$oid]);
        }
        foreach ([
            [$dataset['category_id'], 'category_id'],
            [$catId,                  'category_id'],
        ] as [$cid]) {
            $db->prepare("UPDATE categories SET dataset_count=(SELECT COUNT(*) FROM datasets WHERE category_id=:id AND status='published') WHERE id=:id")->execute([':id'=>$cid]);
        }

        // Handle new file uploads
        $formats   = ['CSV','XLS','XLSX','PDF','JSON','ODS'];
        $uploadDir = defined('UPLOAD_DIR') ? UPLOAD_DIR : dirname(__DIR__, 2) . '/uploads/datasets/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        foreach ($formats as $fmt) {
            $key = 'file_' . strtolower($fmt);
            if (isset($_FILES[$key]) && $_FILES[$key]['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES[$key];
                $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $name = $id . '_' . strtolower($fmt) . '_' . time() . '.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $uploadDir . $name)) {
                    // Delete old file if exists
                    if (isset($existingFiles[$fmt])) {
                        $oldPath = $uploadDir . basename($existingFiles[$fmt]['file_path']);
                        if (file_exists($oldPath)) @unlink($oldPath);
                        $db->prepare('DELETE FROM dataset_files WHERE id=:id')->execute([':id' => $existingFiles[$fmt]['id']]);
                    }
                    $db->prepare("INSERT INTO dataset_files (dataset_id, format, file_path, file_size) VALUES (:did,:fmt,:path,:size)")
                       ->execute([':did'=>$id,':fmt'=>$fmt,':path'=>$name,':size'=>$file['size']]);
                }
            }
            // Delete file if checkbox unchecked
            if (isset($_POST['delete_file_' . strtolower($fmt)]) && isset($existingFiles[$fmt])) {
                $oldPath = $uploadDir . basename($existingFiles[$fmt]['file_path']);
                if (file_exists($oldPath)) @unlink($oldPath);
                $db->prepare('DELETE FROM dataset_files WHERE id=:id')->execute([':id' => $existingFiles[$fmt]['id']]);
                unset($existingFiles[$fmt]);
            }
        }

        logAdminActivity($db, 'update_dataset', 'dataset', $id, "Updated: {$title}");
        flash('success', 'Dataset berhasil diperbarui.');
        redirect('/admin/datasets/');
    }
    // Re-populate on error
    $dataset = array_merge($dataset, $_POST);
}

$pageTitle = 'Edit Dataset';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <a href="/admin/datasets/">Dataset</a> / <span>Edit</span>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach ?></ul>
  </div>
<?php endif ?>

<form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="admin-card">
        <div class="admin-card-header"><h5>Informasi Dataset</h5></div>
        <div class="admin-card-body">
          <div class="mb-3">
            <label class="form-label">Judul <span class="text-danger">*</span></label>
            <input type="text" id="input-title" name="title" class="form-control"
              value="<?= h($dataset['title']) ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Slug URL</label>
            <div class="input-group">
              <span class="input-group-text text-muted small">/dataset/</span>
              <input type="text" id="input-slug" name="slug" class="form-control"
                value="<?= h($dataset['slug']) ?>">
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label">Deskripsi <span class="text-danger">*</span></label>
            <textarea name="description" class="form-control" rows="4" required><?= h($dataset['description']) ?></textarea>
          </div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Organisasi <span class="text-danger">*</span></label>
              <select name="organization_id" class="form-select" required>
                <?php foreach ($orgs as $o): ?>
                  <option value="<?= $o['id'] ?>" <?= $dataset['organization_id'] == $o['id'] ? 'selected' : '' ?>>
                    <?= h($o['name']) ?>
                  </option>
                <?php endforeach ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Kategori <span class="text-danger">*</span></label>
              <select name="category_id" class="form-select" required>
                <?php foreach ($cats as $c): ?>
                  <option value="<?= $c['id'] ?>" <?= $dataset['category_id'] == $c['id'] ? 'selected' : '' ?>>
                    <?= h($c['name']) ?>
                  </option>
                <?php endforeach ?>
              </select>
            </div>
          </div>
          <div class="row g-3 mt-0">
            <div class="col-md-6">
              <label class="form-label">Lisensi</label>
              <select name="license" class="form-select">
                <?php foreach (['CC-BY 4.0','CC0','Open Government Licence','CC-BY-SA 4.0'] as $l): ?>
                  <option value="<?= $l ?>" <?= $dataset['license'] === $l ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Frekuensi Pembaruan</label>
              <select name="update_frequency" class="form-select">
                <?php foreach (['Harian','Mingguan','Bulanan','Triwulan','Semesteran','Tahunan','Tidak Tentu'] as $f): ?>
                  <option value="<?= $f ?>" <?= $dataset['update_frequency'] === $f ? 'selected' : '' ?>><?= $f ?></option>
                <?php endforeach ?>
              </select>
            </div>
          </div>
          <div class="row g-3 mt-0">
            <div class="col-md-8">
              <label class="form-label">Tags</label>
              <input type="text" name="tags" class="form-control" value="<?= h($dataset['tags']) ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Tanggal Publikasi</label>
              <input type="date" name="published_at" class="form-control" value="<?= h($dataset['published_at']) ?>">
            </div>
          </div>
        </div>
      </div>

      <!-- Files -->
      <div class="admin-card mt-4">
        <div class="admin-card-header"><h5><i class="fas fa-file me-2 text-primary"></i>Berkas Dataset</h5></div>
        <div class="admin-card-body">
          <?php foreach (['CSV','XLS','XLSX','PDF','JSON','ODS'] as $fmt): ?>
          <div class="file-upload-row">
            <span class="fmt-label fmt-chip fmt-<?= $fmt ?>"><?= $fmt ?></span>
            <?php if (isset($existingFiles[$fmt])): ?>
              <div class="d-flex flex-column gap-1 flex-grow-1">
                <span class="file-current">
                  <i class="fas fa-check-circle text-success me-1"></i>
                  <?= h(basename($existingFiles[$fmt]['file_path'])) ?>
                  <span class="text-muted">(<?= fileSizeFmt((int)$existingFiles[$fmt]['file_size']) ?>)</span>
                  &mdash; <span class="text-muted"><?= numFmt((int)$existingFiles[$fmt]['download_count']) ?> unduhan</span>
                </span>
                <div class="d-flex gap-2 align-items-center">
                  <input type="file" name="file_<?= strtolower($fmt) ?>" accept=".<?= strtolower($fmt) ?>">
                  <label class="form-check-label small text-danger">
                    <input type="checkbox" name="delete_file_<?= strtolower($fmt) ?>" class="form-check-input me-1">
                    Hapus
                  </label>
                </div>
              </div>
            <?php else: ?>
              <input type="file" name="file_<?= strtolower($fmt) ?>" accept=".<?= strtolower($fmt) ?>" class="flex-grow-1">
            <?php endif ?>
          </div>
          <?php endforeach ?>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="admin-card">
        <div class="admin-card-header"><h5>Pengaturan Publikasi</h5></div>
        <div class="admin-card-body">
          <div class="mb-3">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <option value="published" <?= $dataset['status']==='published'?'selected':'' ?>>Published</option>
              <option value="draft"     <?= $dataset['status']==='draft'    ?'selected':'' ?>>Draft</option>
              <option value="archived"  <?= $dataset['status']==='archived' ?'selected':'' ?>>Archived</option>
            </select>
          </div>
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="featured" id="featured"
              <?= $dataset['featured'] ? 'checked' : '' ?>>
            <label class="form-check-label" for="featured">
              <i class="fas fa-star text-warning me-1"></i>Tampilkan di Beranda
            </label>
          </div>
          <div class="text-muted small mb-3">
            <div>Views: <strong><?= numFmt((int)$dataset['views']) ?></strong></div>
            <div>Unduhan: <strong><?= numFmt((int)$dataset['total_downloads']) ?></strong></div>
          </div>
          <button type="submit" class="btn btn-primary w-100">
            <i class="fas fa-save me-2"></i>Simpan Perubahan
          </button>
          <a href="/admin/datasets/" class="btn btn-outline-secondary w-100 mt-2">Batal</a>
        </div>
      </div>
    </div>
  </div>
</form>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
