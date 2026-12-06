<?php
require_once 'functions.php';

$totalBarang = (int)$koneksi->query("SELECT COUNT(*) FROM barang")->fetchColumn();
$stokMenipis = (int)$koneksi->query("SELECT COUNT(*) FROM barang WHERE stok <= 5")->fetchColumn();
$transaksiHariIni = (int)$koneksi->query("SELECT COUNT(*) FROM penjualan WHERE DATE(tanggal) = CURDATE()")->fetchColumn();
$omzetHariIni = (float)$koneksi->query("SELECT COALESCE(SUM(total), 0) FROM penjualan WHERE DATE(tanggal) = CURDATE()")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#10231d">
    <title>NusaMart — Sistem Kasir Minimarket</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="landing-page">
<header class="landing-nav">
    <a class="brand brand-light" href="index.php">
        <span class="brand-mark">N</span>
        <span class="brand-copy"><strong>NusaMart</strong><small>MINIMARKET MANAGEMENT</small></span>
    </a>
    <div class="landing-nav-links">
        <a href="#fitur">Fitur</a>
        <a href="#ringkasan">Ringkasan</a>
        <a class="button button-light button-small" href="dashboard.php">Buka Aplikasi <span>↗</span></a>
    </div>
</header>

<section class="hero-section">
    <div class="hero-glow hero-glow-one"></div>
    <div class="hero-glow hero-glow-two"></div>
    <div class="hero-inner">
        <div class="hero-copy">
            <div class="eyebrow eyebrow-light"><span class="live-dot"></span> SISTEM KASIR MINIMARKET</div>
            <h1>Kelola toko lebih mudah.<br><em>Layani lebih cepat.</em></h1>
            <p class="hero-description">Satu tempat untuk mengatur stok barang, memproses transaksi, dan memantau penjualan harian. Praktis untuk operasional minimarket sehari-hari.</p>
            <div class="hero-buttons">
                <a class="button button-primary button-large" href="dashboard.php">Masuk ke Dashboard <span>→</span></a>
                <a class="button button-ghost button-large" href="transaksi.php">Mulai Transaksi</a>
            </div>
            <div class="hero-trust"><span class="trust-check">✓</span> Sederhana, cepat, dan berjalan lokal melalui XAMPP</div>
        </div>
        <div class="hero-visual" aria-label="Ilustrasi ringkasan penjualan">
            <div class="visual-orbit orbit-one"></div><div class="visual-orbit orbit-two"></div>
            <div class="visual-card visual-main-card">
                <div class="visual-card-top"><span class="visual-label">RINGKASAN TOKO</span><span class="visual-live"><i></i> LIVE</span></div>
                <div class="visual-sales-label">Omzet hari ini</div>
                <div class="visual-sales-value"><?= rupiah($omzetHariIni) ?></div>
                <div class="visual-chart"><div style="height:34%"></div><div style="height:49%"></div><div style="height:40%"></div><div style="height:65%"></div><div style="height:54%"></div><div style="height:78%"></div><div style="height:92%"></div><div style="height:72%"></div><div style="height:100%"></div><div style="height:83%"></div><div style="height:94%"></div><div style="height:76%"></div></div>
                <div class="visual-chart-foot"><span>Aktivitas penjualan</span><span>Hari ini</span></div>
                <div class="visual-divider"></div>
                <div class="visual-stats"><div><span class="visual-stat-icon green">▦</span><div><strong><?= number_format($totalBarang, 0, ',', '.') ?></strong><small>Total barang</small></div></div><div><span class="visual-stat-icon yellow">↗</span><div><strong><?= number_format($transaksiHariIni, 0, ',', '.') ?></strong><small>Transaksi hari ini</small></div></div></div>
            </div>
            <div class="floating-note note-stock"><span class="note-icon">▤</span><div><strong><?= $stokMenipis ?> barang</strong><small>Stok perlu dicek</small></div><span class="note-arrow">↗</span></div>
            <div class="floating-note note-receipt"><span class="receipt-icon">✓</span><div><strong>Transaksi tercatat</strong><small>Stok diperbarui otomatis</small></div></div>
            <div class="hero-sparkle sparkle-a">✳</div><div class="hero-sparkle sparkle-b">✦</div>
        </div>
    </div>
    <div class="hero-bottom-line"></div>
</section>

<section class="feature-section" id="fitur">
    <div class="section-heading">
        <div class="eyebrow"><span class="eyebrow-line"></span> FITUR UTAMA</div>
        <h2>Semua kebutuhan toko,<br><span>dalam satu aplikasi.</span></h2>
        <p>Alur kerja dibuat ringkas supaya pengelolaan barang dan transaksi lebih tertata.</p>
    </div>
    <div class="feature-grid">
        <article class="feature-card"><div class="feature-icon icon-green">▦</div><div class="feature-number">01 / INVENTARIS</div><h3>Kelola Data Barang</h3><p>Tambah, ubah, cari, dan pantau stok serta harga barang dari satu halaman.</p><a href="barang.php">Kelola barang <span>→</span></a></article>
        <article class="feature-card"><div class="feature-icon icon-orange">⌑</div><div class="feature-number">02 / POINT OF SALE</div><h3>Transaksi Praktis</h3><p>Masukkan beberapa barang ke keranjang, hitung total, pembayaran, dan kembalian otomatis.</p><a href="transaksi.php">Buka kasir <span>→</span></a></article>
        <article class="feature-card"><div class="feature-icon icon-blue">▤</div><div class="feature-number">03 / LAPORAN</div><h3>Riwayat Penjualan</h3><p>Lihat transaksi yang sudah tersimpan dan buka kembali struk untuk dicetak.</p><a href="riwayat.php">Lihat riwayat <span>→</span></a></article>
    </div>
</section>

<section class="overview-section" id="ringkasan">
    <div class="overview-copy"><div class="eyebrow eyebrow-light"><span class="eyebrow-line"></span> TOKO DALAM ANGKA</div><h2>Pantau kondisi toko<br><em>tanpa ribet.</em></h2><p>Ringkasan berikut diambil langsung dari database tokomu. Setiap transaksi baru akan memperbarui angka penjualan dan stok secara otomatis.</p><a href="dashboard.php" class="text-link text-link-light">Lihat dashboard lengkap <span>→</span></a></div>
    <div class="overview-metrics">
        <div class="overview-metric"><span class="metric-icon">▦</span><strong><?= number_format($totalBarang, 0, ',', '.') ?></strong><span>Barang terdaftar</span></div>
        <div class="overview-metric"><span class="metric-icon">↗</span><strong><?= number_format($transaksiHariIni, 0, ',', '.') ?></strong><span>Transaksi hari ini</span></div>
        <div class="overview-metric"><span class="metric-icon">◷</span><strong><?= $stokMenipis ?></strong><span>Stok menipis (≤ 5)</span></div>
        <div class="overview-metric"><span class="metric-icon">Rp</span><strong class="metric-revenue"><?= rupiah($omzetHariIni) ?></strong><span>Omzet hari ini</span></div>
    </div>
</section>

<section class="cta-section"><div><div class="eyebrow"><span class="eyebrow-line"></span> SIAP DIGUNAKAN</div><h2>Mulai kelola tokomu hari ini.</h2><p>Buka dashboard untuk melihat ringkasan dan mengakses seluruh fitur NusaMart.</p></div><a class="button button-primary button-large" href="dashboard.php">Buka Dashboard <span>→</span></a></section>
<footer class="landing-footer"><a class="brand" href="index.php"><span class="brand-mark">N</span><span class="brand-copy"><strong>NusaMart</strong><small>MINIMARKET MANAGEMENT</small></span></a><span>© <?= date('Y') ?> NusaMart POS · Dibuat untuk operasional toko yang lebih rapi.</span></footer>
</body>
</html>
