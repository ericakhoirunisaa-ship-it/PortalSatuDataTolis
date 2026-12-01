<?php
/**
 * admin/datasets/index.php — Dataset list with search and filters
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db = getDB();

$page    = max(1, (int)($_GET['page']   ?? 1));
$perPage = 15;
$q       = trim($_GET['q']             ?? '');
$status  = $_GET['status']             ?? '';
$orgId   = (int)($_GET['org']          ?? 0);

$where  = ['1=1'];
$params = [];

if ($q !== '') {
    $where[]      = '(d.title LIKE :q OR d.tags LIKE :q)';
    $params[':q'] = "%{$q}%";
}
if ($status !== '') {
    $where[]          = 'd.status = :status';
    $params[':status'] = $status;
}
if ($orgId > 0) {
    $where[]        = 'd.organization_id = :org';
    $params[':org'] = $orgId;
}
$whereSQL = implode(' AND ', $where);

// Count
$cntStmt = $db->prepare("SELECT COUNT(*) FROM datasets d WHERE {$whereSQL}");
$cntStmt->execute($params);
$total = (int)$cntStmt->fetchColumn();

$offset  = ($page - 1) * $perPage;
$dataStmt = $db->prepare(
    "SELECT d.id, d.title, d.status, d.featured, d.total_downloads, d.views, d.published_at, d.tags,
            o.name AS org_name,
            c.name AS cat_name,
            GROUP_CONCAT(df.format ORDER BY df.format SEPARATOR ',') AS formats
       FROM datasets d
       JOIN organizations o ON o.id = d.organization_id
       JOIN categories    c ON c.id = d.category_id
       LEFT JOIN dataset_files df ON df.dataset_id = d.id
      WHERE {$whereSQL}
      GROUP BY d.id
      ORDER BY d.created_at DESC
      LIMIT :limit OFFSET :offset"
);
foreach ($params as $k => $v) $dataStmt->bindValue($k, $v);
$dataStmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
$dataStmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
$dataStmt->execute();
$datasets = $dataStmt->fetchAll();

// Organizations for filter dropdown
$orgs = $db->query("SELECT id, name FROM organizations ORDER BY name")->fetchAll();

$pageTitle = 'Kelola Dataset';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<?php renderFlash() ?>

<div class="admin-breadcrumb mb-3">
  <a href="/admin/">Dashboard</a> / <span>Dataset</span>
</div>

<div class="admin-card">
  <div class="admin-card-header">
    <h5><i class="fas fa-database me-2 text-primary"></i>Daftar Dataset</h5>
    <a href="/admin/datasets/add.php" class="btn btn-sm btn-primary">
      <i class="fas fa-plus me-1"></i>Tambah Dataset
    </a>
  </div>

  <!-- Filter bar -->
  <div class="admin-card-body pb-0">
    <form method="GET" class="filter-bar">
      <input type="text" name="q" class="form-control" placeholder="Cari judul / tag..." value="<?= h($q) ?>">
      <select name="status" class="form-select">
        <option value="">Semua Status</option>
        <option value="published"  <?= $status==='published'  ? 'selected' : '' ?>>Published</option>
        <option value="draft"      <?= $status==='draft'      ? 'selected' : '' ?>>Draft</option>
        <option value="archived"   <?= $status==='archived'   ? 'selected' : '' ?>>Archived</option>
      </select>
      <select name="org" class="form-select">
        <option value="">Semua Organisasi</option>
        <?php foreach ($orgs as $o): ?>
          <option value="<?= $o['id'] ?>" <?= $orgId === (int)$o['id'] ? 'selected' : '' ?>><?= h($o['name']) ?></option>
        <?php endforeach ?>
      </select>
      <button type="submit" class="btn btn-primary btn-sm">
        <i class="fas fa-search me-1"></i>Filter
      </button>
      <a href="/admin/datasets/" class="btn btn-outline-secondary btn-sm">Reset</a>
    </form>
  </div>

  <!-- Bulk action bar (hidden by default) -->
  <div id="bulk-action-bar" style="display:none" class="admin-card-body py-2 border-top d-flex align-items-center gap-2">
    <span class="text-muted small"><span id="bulk-count">0</span> item dipilih</span>
    <form method="POST" action="/admin/datasets/delete.php" onsubmit="return confirm('Arsipkan dataset yang dipilih?')">
      <input type="hidden" name="bulk" value="1">
      <div id="bulk-ids"></div>
      <button type="submit" class="btn btn-sm btn-danger">
        <i class="fas fa-archive me-1"></i>Arsipkan Dipilih
      </button>
    </form>
  </div>

  <div class="table-responsive">
    <table class="admin-table">
      <thead>
        <tr>
          <th><input type="checkbox" id="select-all" class="form-check-input"></th>
          <th>#</th>
          <th>Judul</th>
          <th>Organisasi</th>
          <th>Format</th>
          <th>Unduhan</th>
          <th>Status</th>
          <th>Tanggal</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($datasets as $ds): ?>
        <tr>
          <td><input type="checkbox" class="form-check-input row-checkbox" value="<?= $ds['id'] ?>"></td>
          <td class="text-muted small"><?= $ds['id'] ?></td>
          <td>
            <div style="max-width:280px">
              <div class="fw-semibold text-truncate" title="<?= h($ds['title']) ?>"><?= h($ds['title']) ?></div>
              <small class="text-muted"><?= h($ds['cat_name']) ?></small>
            </div>
          </td>
          <td class="text-muted small"><?= h($ds['org_name']) ?></td>
          <td>
            <?php if ($ds['formats']): ?>
              <?php foreach (explode(',', $ds['formats']) as $fmt): ?>
                <span class="fmt-chip fmt-<?= h($fmt) ?>"><?= h($fmt) ?></span>
              <?php endforeach ?>
            <?php else: ?>
              <span class="text-muted">-</span>
            <?php endif ?>
          </td>
          <td><?= numFmt((int)$ds['total_downloads']) ?></td>
          <td>
            <span class="status-badge badge-<?= h($ds['status']) ?>">
              <?= h($ds['status']) ?>
            </span>
            <?php if ($ds['featured']): ?>
              <span class="ms-1" title="Featured"><i class="fas fa-star text-warning" style="font-size:.75rem"></i></span>
            <?php endif ?>
          </td>
          <td class="text-muted small"><?= dateFmt($ds['published_at']) ?></td>
          <td>
            <div class="d-flex gap-1">
              <a href="/admin/datasets/edit.php?id=<?= $ds['id'] ?>" class="btn-action btn-edit" title="Edit">
                <i class="fas fa-edit"></i>
              </a>
              <a href="/admin/datasets/delete.php?id=<?= $ds['id'] ?>"
                 class="btn-action btn-delete"
                 title="Arsipkan"
                 data-confirm="Arsipkan dataset ini?">
                <i class="fas fa-archive"></i>
              </a>
            </div>
          </td>
        </tr>
        <?php endforeach ?>
        <?php if (empty($datasets)): ?>
        <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada dataset ditemukan.</td></tr>
        <?php endif ?>
      </tbody>
    </table>
  </div>

  <?php if ($total > $perPage): ?>
  <div class="admin-card-body pt-2">
    <?= paginationHtml(
      $total, $perPage, $page,
      '/admin/datasets/?page={page}' . ($q ? '&q=' . urlencode($q) : '') . ($status ? '&status=' . $status : '') . ($orgId ? '&org=' . $orgId : '')
    ) ?>
    <p class="text-center text-muted small mt-2">
      Menampilkan <?= count($datasets) ?> dari <?= numFmt($total) ?> dataset
    </p>
  </div>
  <?php endif ?>
</div>

<script>
// Sync bulk checkboxes to hidden inputs
document.querySelectorAll('.row-checkbox').forEach(cb => {
  cb.addEventListener('change', function() {
    const bulkIds = document.getElementById('bulk-ids');
    bulkIds.innerHTML = '';
    document.querySelectorAll('.row-checkbox:checked').forEach(c => {
      const inp = document.createElement('input');
      inp.type = 'hidden'; inp.name = 'ids[]'; inp.value = c.value;
      bulkIds.appendChild(inp);
    });
  });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
