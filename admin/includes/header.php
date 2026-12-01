<?php
/**
 * header.php — Shared admin panel header / navbar
 * $pageTitle must be set before including this file.
 */
if (!isset($pageTitle)) $pageTitle = 'Admin';
$currentPath = $_SERVER['SCRIPT_NAME'] ?? '';
function isActive(string $segment): string {
    global $currentPath;
    return str_contains($currentPath, $segment) ? 'active' : '';
}
?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($pageTitle) ?> — Panel Admin Satu Data Toli-Toli</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="<?= str_repeat('../', substr_count($currentPath, '/', strpos($currentPath, 'admin') + 1) - 1) ?>assets/css/admin.css">
</head>
<body>

<!-- ── SIDEBAR ──────────────────────────────────────────────────────────── -->
<nav class="admin-sidebar" id="adminSidebar">
  <div class="sidebar-brand">
    <i class="fas fa-database me-2"></i>
    <span>Satu Data</span>
  </div>

  <ul class="sidebar-nav">
    <li class="nav-item">
      <a href="/admin/" class="nav-link <?= isActive('/admin/index') || ($currentPath === '/admin/' || str_ends_with($currentPath, '/admin/index.php')) ? 'active' : '' ?>">
        <i class="fas fa-tachometer-alt"></i> Dashboard
      </a>
    </li>

    <li class="nav-section">DATA</li>

    <li class="nav-item">
      <a href="/admin/datasets/" class="nav-link <?= isActive('/datasets/') ?>">
        <i class="fas fa-database"></i> Dataset
      </a>
    </li>
    <li class="nav-item">
      <a href="/admin/organizations/" class="nav-link <?= isActive('/organizations/') ?>">
        <i class="fas fa-building"></i> Organisasi
      </a>
    </li>
    <li class="nav-item">
      <a href="/admin/categories/" class="nav-link <?= isActive('/categories/') ?>">
        <i class="fas fa-tags"></i> Kategori
      </a>
    </li>

    <li class="nav-section">SISTEM</li>

    <li class="nav-item">
      <a href="/admin/users/" class="nav-link <?= isActive('/users/') ?>">
        <i class="fas fa-users-cog"></i> Pengguna
      </a>
    </li>
    <li class="nav-item">
      <a href="/" target="_blank" class="nav-link">
        <i class="fas fa-external-link-alt"></i> Lihat Portal
      </a>
    </li>
  </ul>

  <div class="sidebar-footer">
    <div class="user-info">
      <i class="fas fa-user-circle fa-2x"></i>
      <div>
        <div class="user-name"><?= h($currentUser['full_name'] ?: $currentUser['username']) ?></div>
        <div class="user-role"><?= h($currentUser['role']) ?></div>
      </div>
    </div>
    <a href="/admin/logout.php" class="btn-logout" title="Logout">
      <i class="fas fa-sign-out-alt"></i>
    </a>
  </div>
</nav>

<!-- ── OVERLAY (mobile) ─────────────────────────────────────────────────── -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- ── MAIN CONTENT ─────────────────────────────────────────────────────── -->
<div class="admin-main" id="adminMain">
  <!-- Top bar -->
  <header class="admin-topbar">
    <button class="btn-toggle-sidebar" id="toggleSidebar" title="Toggle menu">
      <i class="fas fa-bars"></i>
    </button>
    <h1 class="page-heading"><?= h($pageTitle) ?></h1>
    <div class="topbar-actions">
      <span class="text-muted small me-3">
        <i class="fas fa-user me-1"></i><?= h($currentUser['username']) ?>
      </span>
      <a href="/admin/logout.php" class="btn btn-sm btn-outline-danger">
        <i class="fas fa-sign-out-alt"></i>
      </a>
    </div>
  </header>

  <!-- Page content wrapper -->
  <main class="admin-content">
