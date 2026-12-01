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

$cnt = $db->prepare("SELECT COUNT(*) FROM datasets WHERE category_id=:id AND status!='archived'");
$cnt->execute([':id'=>$id]);
if ((int)$cnt->fetchColumn() > 0) {
    flash('danger','Tidak dapat menghapus: kategori ini masih digunakan oleh dataset aktif.');
    redirect('/admin/categories/');
}

$db->prepare('DELETE FROM categories WHERE id=:id')->execute([':id'=>$id]);
logAdminActivity($db,'delete_cat','category',$id,"Deleted: {$cat['name']}");
flash('success',"Kategori '{$cat['name']}' berhasil dihapus.");
redirect('/admin/categories/');
