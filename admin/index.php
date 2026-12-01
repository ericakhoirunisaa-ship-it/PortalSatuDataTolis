<?php
/**
 * admin/index.php — Dashboard
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/functions.php';
require_once dirname(__DIR__) . '/api/config/db.php';

$db = getDB();

// ── STATS ─────────────────────────────────────────────────────────────────
$totals = $db->query(
    "SELECT
        (SELECT COUNT(*) FROM datasets      WHERE status='published') AS ds_count,
        (SELECT COUNT(*) FROM organizations)                           AS org_count,
        (SELECT COUNT(*) FROM users  WHERE is_active=1)               AS user_count,
        (SELECT COALESCE(SUM(total_downloads),0) FROM datasets WHERE status='published') AS total_dl"
)->fetch();

// ── RECENT DATASETS ───────────────────────────────────────────────────────
$recentStmt = $db->query(
    "SELECT d.id, d.title, d.status, d.total_downloads, d.published_at,
            o.name AS org_name, c.name AS cat_name
       FROM datasets d
       JOIN organizations o ON o.id = d.organization_id
       JOIN categories    c ON c.id = d.category_id
      ORDER BY d.created_at DESC
      LIMIT 10"
);
$recentDatasets = $recentStmt->fetchAll();

// ── DOWNLOAD CHART (last 7 days) ─────────────────────────────────────────
$chartStmt = $db->query(
    "SELECT DATE(downloaded_at) AS day, COUNT(*) AS total
       FROM download_logs
      WHERE downloaded_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
      GROUP BY DATE(downloaded_at)
      ORDER BY day ASC"
);
$chartRows = $chartStmt->fetchAll();

// Fill in missing days
$chartLabels = [];
$chartValues = [];
$dlMap = [];
foreach ($chartRows as $r) $dlMap[$r['day']] = (int)$r['total'];
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime("-{$i} days"));
    $chartLabels[] = date('d/m', strtotime($day));
    $chartValues[] = $dlMap[$day] ?? 0;
}

// ── ACTIVITY ──────────────────────────────────────────────────────────────
$activityStmt = $db->query(
    "SELECT al.action, al.description, al.created_at, u.username
       FROM activity_logs al
       LEFT JOIN users u ON u.id = al.user_id
      ORDER BY al.created_at DESC
      LIMIT 8"
);
$activities = $activityStmt->fetchAll();

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<?php renderFlash() ?>

<!-- ── STAT CARDS ──────────────────────────────────────────────────────────── -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="fas fa-database"></i></div>
      <div>
        <div class="stat-label">Total Dataset</div>
        <div class="stat-value"><?= numFmt((int)$totals['ds_count']) ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="stat-icon green"><i class="fas fa-download"></i></div>
      <div>
        <div class="stat-label">Total Unduhan</div>
        <div class="stat-value"><?= numFmt((int)$totals['total_dl']) ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="stat-icon orange"><i class="fas fa-building"></i></div>
      <div>
        <div class="stat-label">Organisasi</div>
        <div class="stat-value"><?= numFmt((int)$totals['org_count']) ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card">
      <div class="stat-icon purple"><i class="fas fa-users-cog"></i></div>
      <div>
        <div class="stat-label">Pengguna Admin</div>
        <div class="stat-value"><?= numFmt((int)$totals['user_count']) ?></div>
      </div>
    </div>
  </div>
</div>

<!-- ── QUICK ACTIONS ───────────────────────────────────────────────────────── -->
<div class="mb-4">
  <a href="/admin/datasets/add.php" class="btn btn-primary me-2">
    <i class="fas fa-plus me-1"></i>Tambah Dataset
  </a>
  <a href="/admin/organizations/add.php" class="btn btn-outline-primary me-2">
    <i class="fas fa-building me-1"></i>Tambah Organisasi
  </a>
  <a href="/admin/categories/add.php" class="btn btn-outline-secondary">
    <i class="fas fa-tags me-1"></i>Tambah Kategori
  </a>
</div>

<div class="row g-4">
  <!-- ── RECENT DATASETS ──────────────────────────────────────────────────── -->
  <div class="col-xl-8">
    <div class="admin-card">
      <div class="admin-card-header">
        <h5><i class="fas fa-clock me-2 text-primary"></i>Dataset Terbaru</h5>
        <a href="/admin/datasets/" class="btn btn-sm btn-outline-primary">Lihat Semua</a>
      </div>
      <div class="table-responsive">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Judul</th>
              <th>Organisasi</th>
              <th>Unduhan</th>
              <th>Status</th>
              <th>Tanggal</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentDatasets as $ds): ?>
            <tr>
              <td>
                <div style="max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= h($ds['title']) ?>">
                  <?= h($ds['title']) ?>
                </div>
                <small class="text-muted"><?= h($ds['cat_name']) ?></small>
              </td>
              <td class="text-muted small"><?= h($ds['org_name']) ?></td>
              <td><?= numFmt((int)$ds['total_downloads']) ?></td>
              <td>
                <span class="status-badge badge-<?= h($ds['status']) ?>">
                  <?= h($ds['status']) ?>
                </span>
              </td>
              <td class="text-muted small"><?= dateFmt($ds['published_at']) ?></td>
              <td>
                <a href="/admin/datasets/edit.php?id=<?= (int)$ds['id'] ?>" class="btn-action btn-edit">
                  <i class="fas fa-edit"></i>
                </a>
              </td>
            </tr>
            <?php endforeach ?>
            <?php if (empty($recentDatasets)): ?>
            <tr><td colspan="6" class="text-center text-muted py-3">Belum ada dataset.</td></tr>
            <?php endif ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ── DOWNLOADS CHART + ACTIVITY ──────────────────────────────────────── -->
  <div class="col-xl-4">
    <div class="admin-card mb-4">
      <div class="admin-card-header">
        <h5><i class="fas fa-chart-bar me-2 text-primary"></i>Unduhan 7 Hari</h5>
      </div>
      <div class="admin-card-body">
        <div class="chart-container">
          <canvas id="downloads-chart"
            data-labels="<?= h(json_encode($chartLabels)) ?>"
            data-values="<?= h(json_encode($chartValues)) ?>">
          </canvas>
        </div>
      </div>
    </div>

    <div class="admin-card">
      <div class="admin-card-header">
        <h5><i class="fas fa-history me-2 text-primary"></i>Aktivitas Terbaru</h5>
      </div>
      <div class="admin-card-body p-0 px-3">
        <?php foreach ($activities as $act): ?>
        <div class="activity-item">
          <div class="activity-icon"><i class="fas fa-bolt"></i></div>
          <div>
            <div class="activity-text"><?= h($act['description'] ?: $act['action']) ?></div>
            <div class="activity-time">
              <?= h($act['username'] ?? 'System') ?> &middot;
              <?= dateFmt($act['created_at']) ?>
            </div>
          </div>
        </div>
        <?php endforeach ?>
        <?php if (empty($activities)): ?>
          <p class="text-muted small py-3 text-center">Belum ada aktivitas.</p>
        <?php endif ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
