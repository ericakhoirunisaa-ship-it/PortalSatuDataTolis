<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
if (!$id) redirect('/admin/organizations/');

$stmt = $db->prepare('SELECT * FROM organizations WHERE id=:id');
$stmt->execute([':id'=>$id]);
$org = $stmt->fetch();
if (!$org) { flash('danger','Organisasi tidak ditemukan.'); redirect('/admin/organizations/'); }

// Check active datasets
$cnt = $db->prepare("SELECT COUNT(*) FROM datasets WHERE organization_id=:id AND status!='archived'");
$cnt->execute([':id'=>$id]);
if ((int)$cnt->fetchColumn() > 0) {
    flash('danger',"Tidak dapat menghapus: organisasi ini masih memiliki dataset aktif.");
    redirect('/admin/organizations/');
}

$db->prepare('DELETE FROM organizations WHERE id=:id')->execute([':id'=>$id]);
logAdminActivity($db,'delete_org','organization',$id,"Deleted: {$org['name']}");
flash('success',"Organisasi '{$org['name']}' berhasil dihapus.");
redirect('/admin/organizations/');
