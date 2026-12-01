<?php
/**
 * admin/datasets/delete.php — Soft-delete (archive) a dataset or bulk-archive
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk'])) {
    // Bulk archive
    $ids = array_map('intval', $_POST['ids'] ?? []);
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $db->prepare("UPDATE datasets SET status='archived' WHERE id IN ({$placeholders})")->execute($ids);
        flash('success', count($ids) . ' dataset berhasil diarsipkan.');
    }
    redirect('/admin/datasets/');
}

$id = (int)($_GET['id'] ?? 0);
if (!$id) redirect('/admin/datasets/');

$stmt = $db->prepare("SELECT id, title, organization_id, category_id FROM datasets WHERE id = :id");
$stmt->execute([':id' => $id]);
$ds = $stmt->fetch();

if (!$ds) { flash('danger', 'Dataset tidak ditemukan.'); redirect('/admin/datasets/'); }

$db->prepare("UPDATE datasets SET status = 'archived' WHERE id = :id")->execute([':id' => $id]);

// Update counts
$db->prepare("UPDATE organizations SET dataset_count=(SELECT COUNT(*) FROM datasets WHERE organization_id=:id AND status='published') WHERE id=:id")
   ->execute([':id' => $ds['organization_id']]);
$db->prepare("UPDATE categories SET dataset_count=(SELECT COUNT(*) FROM datasets WHERE category_id=:id AND status='published') WHERE id=:id")
   ->execute([':id' => $ds['category_id']]);

logAdminActivity($db, 'delete_dataset', 'dataset', $id, "Archived: {$ds['title']}");
flash('success', 'Dataset "' . $ds['title'] . '" berhasil diarsipkan.');
redirect('/admin/datasets/');
