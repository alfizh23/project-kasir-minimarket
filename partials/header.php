<?php
$pageTitle = $pageTitle ?? 'Minimarket POS';
$activePage = $activePage ?? '';
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#10231d">
    <title><?= e($pageTitle) ?> | NusaMart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="index.php" aria-label="NusaMart beranda">
            <span class="brand-mark">N</span>
            <span class="brand-copy"><strong>NusaMart</strong><small>MINIMARKET MANAGEMENT</small></span>
        </a>
        <button class="nav-toggle" type="button" aria-label="Buka menu" aria-expanded="false">☰</button>
        <nav class="main-nav">
            <a class="<?= $activePage === 'dashboard' ? 'active' : '' ?>" href="dashboard.php">Dashboard</a>
            <a class="<?= $activePage === 'barang' ? 'active' : '' ?>" href="barang.php">Data Barang</a>
            <a class="<?= $activePage === 'transaksi' ? 'active' : '' ?>" href="transaksi.php">Kasir</a>
            <a class="<?= $activePage === 'riwayat' ? 'active' : '' ?>" href="riwayat.php">Riwayat</a>
        </nav>
        <a class="topbar-action" href="transaksi.php"><span>＋</span> Transaksi Baru</a>
    </div>
</header>
<main class="main-content">
<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
        <span><?= e($flash['message']) ?></span>
        <button type="button" class="alert-close" aria-label="Tutup">×</button>
    </div>
<?php endif; ?>
