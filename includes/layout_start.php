<?php
require_once __DIR__ . '/auth.php';
require_login();

$pageTitle = $pageTitle ?? 'Dashboard';
$activeMenu = $activeMenu ?? 'dashboard';
$user = current_user();
$flash = get_flash();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="app-body">
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand brand-sidebar" href="<?= e(url('dashboard.php')) ?>">
            <span class="brand-mark">P</span>
            <span class="brand-copy">
                <strong>PAYROLL</strong>
                <small>MANAGEMENT SYSTEM</small>
            </span>
        </a>

        <div class="sidebar-caption">MENU UTAMA</div>
        <nav class="side-nav" aria-label="Navigasi utama">
            <a class="side-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>" href="<?= e(url('dashboard.php')) ?>">
                <span class="nav-icon">▦</span><span>Dashboard</span>
            </a>
        </nav>

        <div class="sidebar-caption">MANAJEMEN KARYAWAN</div>
        <nav class="side-nav" aria-label="Manajemen karyawan">
            <a class="side-link <?= $activeMenu === 'employees' ? 'active' : '' ?>" href="<?= e(url('employees.php')) ?>">
                <span class="nav-icon">♙</span><span>Data Karyawan</span>
            </a>
            <a class="side-link <?= $activeMenu === 'departments' ? 'active' : '' ?>" href="<?= e(url('departments.php')) ?>">
                <span class="nav-icon">▤</span><span>Divisi &amp; Jabatan</span>
            </a>
            <a class="side-link <?= $activeMenu === 'attendance' ? 'active' : '' ?>" href="<?= e(url('attendance.php')) ?>">
                <span class="nav-icon">◷</span><span>Absensi &amp; Rekap</span>
            </a>
            <a class="side-link <?= $activeMenu === 'leave' ? 'active' : '' ?>" href="<?= e(url('leave.php')) ?>">
                <span class="nav-icon">▣</span><span>Cuti &amp; Izin</span>
            </a>
            <a class="side-link <?= $activeMenu === 'overtime' ? 'active' : '' ?>" href="<?= e(url('overtime.php')) ?>">
                <span class="nav-icon">↗</span><span>Lembur</span>
            </a>
        </nav>

        <div class="sidebar-caption">PENGGAJIAN</div>
        <nav class="side-nav" aria-label="Penggajian">
            <a class="side-link <?= $activeMenu === 'salary_components' ? 'active' : '' ?>" href="<?= e(url('salary_components.php')) ?>"><span class="nav-icon">◈</span><span>Komponen Gaji</span></a>
            <a class="side-link <?= $activeMenu === 'employee_compensation' ? 'active' : '' ?>" href="<?= e(url('employee_compensation.php')) ?>"><span class="nav-icon">♙</span><span>Atur Gaji Karyawan</span></a>
            <a class="side-link <?= $activeMenu === 'loans' ? 'active' : '' ?>" href="<?= e(url('loans.php')) ?>"><span class="nav-icon">▤</span><span>Kasbon</span></a>
            <a class="side-link <?= $activeMenu === 'payroll' ? 'active' : '' ?>" href="<?= e(url('payroll.php')) ?>"><span class="nav-icon">▧</span><span>Proses Penggajian</span></a>
            <a class="side-link <?= $activeMenu === 'payslips' ? 'active' : '' ?>" href="<?= e(url('payslips.php')) ?>"><span class="nav-icon">▱</span><span>Slip Gaji</span></a>
            <a class="side-link <?= $activeMenu === 'payment_history' ? 'active' : '' ?>" href="<?= e(url('payment_history.php')) ?>"><span class="nav-icon">◷</span><span>Riwayat Pembayaran</span></a>
            <a class="side-link <?= $activeMenu === 'reports' ? 'active' : '' ?>" href="<?= e(url('reports.php')) ?>"><span class="nav-icon">▥</span><span>Laporan</span></a>
        </nav>

        <?php if (in_array($user['role'] ?? '', ['super_admin', 'hr'], true)): ?>
        <div class="sidebar-caption">PENGATURAN</div>
        <nav class="side-nav" aria-label="Pengaturan sistem">
            <a class="side-link <?= $activeMenu === 'company_settings' ? 'active' : '' ?>" href="<?= e(url('company_settings.php')) ?>"><span class="nav-icon">⚙</span><span>Identitas Perusahaan</span></a>
        </nav>
        <?php endif; ?>

        <div class="sidebar-bottom">
            <div class="sidebar-help">
                <span class="help-icon">?</span>
                <strong>Butuh bantuan?</strong>
                <small>Kelola data dasar karyawan dan struktur organisasi di menu sebelah atas.</small>
            </div>
            <div class="sidebar-version">PAYROLL SYSTEM <span>v1.4</span></div>
        </div>
    </aside>

    <main class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <button class="mobile-menu" type="button" id="menuToggle" aria-label="Buka menu">☰</button>
                <div>
                    <div class="breadcrumb">Workspace <span>/</span> <?= e($pageTitle) ?></div>
                    <h1><?= e($pageTitle) ?></h1>
                </div>
            </div>
            <div class="topbar-right">
                <div class="top-date"><span class="status-dot"></span> Sistem lokal aktif</div>
                <div class="user-menu">
                    <div class="avatar"><?= e(strtoupper(substr($user['full_name'] ?? 'A', 0, 1))) ?></div>
                    <div class="user-copy">
                        <strong><?= e($user['full_name'] ?? 'Administrator') ?></strong>
                        <small><?= e(role_label($user['role'] ?? '')) ?></small>
                    </div>
                    <?php if (local_demo_mode_enabled()): ?>
                        <span class="panel-label">DEMO LOKAL</span>
                    <?php else: ?>
                        <form action="<?= e(url('logout.php')) ?>" method="post" class="logout-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button class="logout-button" type="submit" title="Keluar" aria-label="Keluar">↪</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <section class="page-content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div>
            <?php endif; ?>
