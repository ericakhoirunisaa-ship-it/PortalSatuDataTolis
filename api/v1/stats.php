<?php
/**
 * v1/stats.php — Portal statistics
 */

declare(strict_types=1);

function handleStats(string $method): void
{
    if ($method !== 'GET') apiError('Method not allowed', 405);

    $db = getDB();

    // Aggregate counts
    $totals = $db->query(
        "SELECT
            (SELECT COUNT(*) FROM datasets      WHERE status = 'published')   AS total_datasets,
            (SELECT COUNT(*) FROM organizations)                               AS total_organizations,
            (SELECT COUNT(*) FROM categories)                                  AS total_categories,
            (SELECT COALESCE(SUM(total_downloads), 0) FROM datasets WHERE status = 'published') AS total_downloads,
            (SELECT COALESCE(SUM(views), 0) FROM datasets WHERE status = 'published')           AS total_views"
    )->fetch();

    // Latest 5 published datasets
    $latestStmt = $db->query(
        "SELECT d.id, d.title, d.slug, d.published_at, d.total_downloads,
                o.name AS org_name, o.slug AS org_slug
           FROM datasets d
           JOIN organizations o ON o.id = d.organization_id
          WHERE d.status = 'published'
          ORDER BY d.published_at DESC
          LIMIT 5"
    );
    $latest = $latestStmt->fetchAll();

    // Top 5 by downloads
    $topDlStmt = $db->query(
        "SELECT d.id, d.title, d.slug, d.total_downloads,
                o.name AS org_name
           FROM datasets d
           JOIN organizations o ON o.id = d.organization_id
          WHERE d.status = 'published'
          ORDER BY d.total_downloads DESC
          LIMIT 5"
    );
    $topDownloads = $topDlStmt->fetchAll();

    // Top categories with counts
    $topCatStmt = $db->query(
        "SELECT c.id, c.name, c.slug, c.icon, c.color, c.dataset_count
           FROM categories c
          ORDER BY c.dataset_count DESC
          LIMIT 5"
    );
    $topCategories = $topCatStmt->fetchAll();

    // Downloads per day — last 7 days
    $dlChartStmt = $db->query(
        "SELECT DATE(dl.downloaded_at) AS day, COUNT(*) AS total
           FROM download_logs dl
          WHERE dl.downloaded_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
          GROUP BY DATE(dl.downloaded_at)
          ORDER BY day ASC"
    );
    $dlChart = $dlChartStmt->fetchAll();

    apiSuccess([
        'total_datasets'       => (int)$totals['total_datasets'],
        'total_organizations'  => (int)$totals['total_organizations'],
        'total_categories'     => (int)$totals['total_categories'],
        'total_downloads'      => (int)$totals['total_downloads'],
        'total_views'          => (int)$totals['total_views'],
        'latest_datasets'      => $latest,
        'top_downloads'        => $topDownloads,
        'top_categories'       => $topCategories,
        'downloads_chart'      => $dlChart,
    ]);
}
