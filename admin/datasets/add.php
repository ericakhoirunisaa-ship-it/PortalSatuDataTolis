<?php
/**
 * admin/datasets/add.php — Add new dataset form
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/config.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db   = getDB();
$orgs = $db->query("SELECT id, name FROM organizations ORDER BY name")->fetchAll();
$cats = $db->query("SELECT id, name FROM categories ORDER BY name")->fetchAll();

$errors = [];
$old    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = $_POST;

    $title   = trim($_POST['title']            ?? '');
    $slug    = trim($_POST['slug']             ?? '');
    $desc    = trim($_POST['description']      ?? '');
    $orgId   = (int)($_POST['organization_id'] ?? 0);
    $catId   = (int)($_POST['category_id']     ?? 0);
    $license = $_POST['license']               ?? 'CC-BY 4.0';
    $freq    = $_POST['update_frequency']      ?? 'Tahunan';
    $tags    = trim($_POST['tags']             ?? '');
    $pubAt   = $_POST['published_at']          ?? date('Y-m-d');
    $status  = $_POST['status']               ?? 'published';
    $featured= isset($_POST['featured']) ? 1 : 0;

    if (!$title)   $errors[] = 'Judul wajib diisi.';
    if (!$desc)    $errors[] = 'Deskripsi wajib diisi.';
    if (!$orgId)   $errors[] = 'Organisasi wajib dipilih.';
    if (!$catId)   $errors[] = 'Kategori wajib dipilih.';

    if (empty($errors)) {
        if (!$slug) {
            $slug = slugify($title);
        }
        // Ensure unique slug
        $base = $slug; $i = 1;
        while (true) {
            $s = $db->prepare('SELECT COUNT(*) FROM datasets WHERE slug = :s');
            $s->execute([':s' => $slug]);
            if ((int)$s->fetchColumn() === 0) break;
            $slug = $base . '-' . $i++;
        }

        $ins = $db->prepare(
            "INSERT INTO datasets (title, slug, description, organization_id, category_id,
                license, update_frequency, tags, featured, status, published_at)
             VALUES (:title, :slug, :desc, :org, :cat, :lic, :freq, :tags, :feat, :status, :pub)"
        );
        $ins->execute([
            ':title'  => $title,
            ':slug'   => $slug,
            ':desc'   => $desc,
            ':org'    => $orgId,
            ':cat'    => $catId,
            ':lic'    => $license,
            ':freq'   => $freq,
            ':tags'   => $tags,
            ':feat'   => $featured,
            ':status' => $status,
            ':pub'    => $pubAt,
        ]);
        $newId = (int)$db->lastInsertId();

        // Update counts
        foreach ([
            "UPDATE organizations SET dataset_count=(SELECT COUNT(*) FROM datasets WHERE organization_id=:id AND status='published') WHERE id=:id",
            "UPDATE categories    SET dataset_count=(SELECT COUNT(*) FROM datasets WHERE category_id=:id    AND status='published') WHERE id=:id",
        ] as $sql) {
            $db->prepare(str_replace(':id', ':org', $sql))->execute([':org' => $orgId]);
        }
        $db->prepare("UPDATE categories SET dataset_count=(SELECT COUNT(*) FROM datasets WHERE category_id=:id AND status='published') WHERE id=:id")
           ->execute([':id' => $catId]);

        // Handle file uploads
        $formats = ['CSV', 'XLS', 'XLSX', 'PDF', 'JSON', 'ODS'];
        $uploadDir = defined('UPLOAD_DIR') ? UPLOAD_DIR : dirname(__DIR__, 2) . '/uploads/datasets/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        foreach ($formats as $fmt) {
            $key = 'file_' . strtolower($fmt);
            if (isset($_FILES[$key]) && $_FILES[$key]['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES[$key];
                $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $name = $newId . '_' . strtolower($fmt) . '_' . time() . '.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $uploadDir . $name)) {
                    $db->prepare(
                        "INSERT INTO dataset_files (dataset_id, format, file_path, file_size)
                         VALUES (:did, :fmt, :path, :size)"
                    )->execute([':did' => $newId, ':fmt' => $fmt, ':path' => $name, ':size' => $file['size']]);
                }
            }
        }

        logAdminActivity($db, 'create_dataset', 'dataset', $newId, "Created: {$title}");
        flash('success', "Dataset berhasil ditambahkan.");
        redirect('/admin/datasets/');
    }
}

$pageTitle = 'Tambah Dataset';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <a href="/admin/datasets/">Dataset</a> / <span>Tambah</span>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <i class="fas fa-exclamation-triangle me-2"></i>
    <ul class="mb-0 mt-1"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach ?></ul>
  </div>
<?php endif ?>

<form method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="admin-card">
        <div class="admin-card-header"><h5>Informasi Dataset</h5></div>
        <div class="admin-card-body">

          <div class="mb-3">
            <label class="form-label">Judul Dataset <span class="text-danger">*</span></label>
            <input type="text" id="input-title" name="title" class="form-control"
              value="<?= h($old['title'] ?? '') ?>" required>
          </div>

          <div class="mb-3">
            <label class="form-label">Slug URL</label>
            <div class="input-group">
              <span class="input-group-text text-muted small">/dataset/</span>
              <input type="text" id="input-slug" name="slug" class="form-control"
                value="<?= h($old['slug'] ?? '') ?>" placeholder="auto-generated">
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label">Deskripsi <span class="text-danger">*</span></label>
            <textarea name="description" class="form-control" rows="4" required><?= h($old['description'] ?? '') ?></textarea>
          </div>

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Organisasi <span class="text-danger">*</span></label>
              <select name="organization_id" class="form-select" required>
                <option value="">— Pilih Organisasi —</option>
                <?php foreach ($orgs as $o): ?>
                  <option value="<?= $o['id'] ?>" <?= ($old['organization_id'] ?? '') == $o['id'] ? 'selected' : '' ?>>
                    <?= h($o['name']) ?>
                  </option>
                <?php endforeach ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Kategori <span class="text-danger">*</span></label>
              <select name="category_id" class="form-select" required>
                <option value="">— Pilih Kategori —</option>
                <?php foreach ($cats as $c): ?>
                  <option value="<?= $c['id'] ?>" <?= ($old['category_id'] ?? '') == $c['id'] ? 'selected' : '' ?>>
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
                  <option value="<?= $l ?>" <?= ($old['license'] ?? 'CC-BY 4.0') === $l ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Frekuensi Pembaruan</label>
              <select name="update_frequency" class="form-select">
                <?php foreach (['Harian','Mingguan','Bulanan','Triwulan','Semesteran','Tahunan','Tidak Tentu'] as $f): ?>
                  <option value="<?= $f ?>" <?= ($old['update_frequency'] ?? 'Tahunan') === $f ? 'selected' : '' ?>><?= $f ?></option>
                <?php endforeach ?>
              </select>
            </div>
          </div>

          <div class="row g-3 mt-0">
            <div class="col-md-8">
              <label class="form-label">Tags <small class="text-muted">(pisahkan dengan koma)</small></label>
              <input type="text" name="tags" class="form-control" value="<?= h($old['tags'] ?? '') ?>" placeholder="misal: penduduk, kecamatan, 2023">
            </div>
            <div class="col-md-4">
              <label class="form-label">Tanggal Publikasi</label>
              <input type="date" name="published_at" class="form-control" value="<?= h($old['published_at'] ?? date('Y-m-d')) ?>">
            </div>
          </div>
        </div>
      </div>

      <!-- File uploads -->
      <div class="admin-card mt-4">
        <div class="admin-card-header"><h5><i class="fas fa-upload me-2 text-primary"></i>Upload Berkas</h5></div>
        <div class="admin-card-body">
          <p class="text-muted small mb-3">Upload satu atau lebih format berkas. Maks. 50MB per file.</p>
          <?php foreach (['CSV','XLS','XLSX','PDF','JSON','ODS'] as $fmt): ?>
          <div class="file-upload-row">
            <span class="fmt-label fmt-chip fmt-<?= $fmt ?>"><?= $fmt ?></span>
            <input type="file" id="file_<?= strtolower($fmt) ?>" name="file_<?= strtolower($fmt) ?>"
              accept=".<?= strtolower($fmt) ?>">
            <span id="preview-file_<?= strtolower($fmt) ?>" class="file-current"></span>
          </div>
          <?php endforeach ?>
        </div>
      </div>
    </div>

    <!-- Sidebar options -->
    <div class="col-lg-4">
      <div class="admin-card">
        <div class="admin-card-header"><h5>Pengaturan Publikasi</h5></div>
        <div class="admin-card-body">
          <div class="mb-3">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <option value="published" <?= ($old['status'] ?? '') === 'published' ? 'selected' : '' ?>>Published</option>
              <option value="draft"     <?= ($old['status'] ?? '') === 'draft'     ? 'selected' : '' ?>>Draft</option>
            </select>
          </div>
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="featured" id="featured"
              <?= isset($old['featured']) ? 'checked' : '' ?>>
            <label class="form-check-label" for="featured">
              <i class="fas fa-star text-warning me-1"></i>Tampilkan di Beranda
            </label>
          </div>
          <button type="submit" class="btn btn-primary w-100">
            <i class="fas fa-save me-2"></i>Simpan Dataset
          </button>
          <a href="/admin/datasets/" class="btn btn-outline-secondary w-100 mt-2">Batal</a>
        </div>
      </div>
    </div>
  </div>
</form>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
