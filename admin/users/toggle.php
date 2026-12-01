<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/api/config/db.php';
requireRole('admin');

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
if (!$id || $id === $currentUser['id']) redirect('/admin/users/');

$stmt = $db->prepare('SELECT id, username, is_active FROM users WHERE id=:id');
$stmt->execute([':id'=>$id]);
$user = $stmt->fetch();
if (!$user) { flash('danger','Pengguna tidak ditemukan.'); redirect('/admin/users/'); }

$newStatus = $user['is_active'] ? 0 : 1;
$db->prepare('UPDATE users SET is_active=:s WHERE id=:id')->execute([':s'=>$newStatus,':id'=>$id]);
logAdminActivity($db,'toggle_user','user',$id,($newStatus ? 'Activated' : 'Deactivated') . ": {$user['username']}");
flash('success','Status pengguna berhasil diubah.');
redirect('/admin/users/');
