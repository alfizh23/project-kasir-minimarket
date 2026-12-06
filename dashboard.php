<?php
require_once 'functions.php';

$totalBarang = (int)$koneksi->query("SELECT COUNT(*) FROM barang")->fetchColumn();
$totalStok = (int)$koneksi->query("SELECT COALESCE(SUM(stok), 0) FROM barang")->fetchColumn();
$stokMenipis = (int)$koneksi->query("SELECT COUNT(*) FROM barang WHERE stok <= 5")->fetchColumn();
$transaksiHariIni = (int)$koneksi->query("SELECT COUNT(*) FROM penjualan WHERE DATE(tanggal) = CURDATE()")->fetchColumn();
$omzetHariIni = (float)$koneksi->query("SELECT COALESCE(SUM(total), 0) FROM penjualan WHERE DATE(tanggal) = CURDATE()")->fetchColumn();
$barangMenipis = $koneksi->query("SELECT * FROM barang WHERE stok <= 5 ORDER BY stok ASC, nama_barang ASC LIMIT 6")->fetchAll();
$transaksiTerbaru = $koneksi->query("SELECT * FROM penjualan ORDER BY tanggal DESC, id_penjualan DESC LIMIT 6")->fetchAll();

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
require 'partials/header.php';
?>
<div class="page-heading page-heading-row">
    <div><div class="eyebrow"><span class="eyebrow-line"></span> OVERVIEW TOKO</div><h1>Dashboard</h1><p>Selamat datang kembali. Berikut ringkasan aktivitas tokomu.</p></div>
    <div class="heading-date"><span>◷</span> <?= tanggal_indo(date('Y-m-d')) ?></div>
</div>

<section class="stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Total barang</span><span class="stat-icon stat-green">▦</span></div><strong><?= number_format($totalBarang, 0, ',', '.') ?></strong><small>Produk terdaftar</small><div class="stat-foot">Kelola inventaris <a href="barang.php">→</a></div></article>
    <article class="stat-card"><div class="stat-top"><span>Total stok</span><span class="stat-icon stat-blue">▤</span></div><strong><?= number_format($totalStok, 0, ',', '.') ?></strong><small>Unit tersedia</small><div class="stat-foot">Barang di gudang</div></article>
    <article class="stat-card"><div class="stat-top"><span>Transaksi hari ini</span><span class="stat-icon stat-orange">↗</span></div><strong><?= number_format($transaksiHariIni, 0, ',', '.') ?></strong><small>Transaksi tersimpan</small><div class="stat-foot">Lihat riwayat <a href="riwayat.php">→</a></div></article>
    <article class="stat-card stat-card-dark"><div class="stat-top"><span>Omzet hari ini</span><span class="stat-icon stat-dark-icon">Rp</span></div><strong class="stat-money"><?= rupiah($omzetHariIni) ?></strong><small>Total penjualan hari ini</small><div class="stat-foot stat-foot-light">Data diperbarui otomatis</div></article>
</section>

<div class="dashboard-grid">
    <section class="panel">
        <div class="panel-heading"><div><span class="panel-kicker">PERLU DIPERHATIKAN</span><h2>Stok menipis</h2></div><span class="pill pill-warning"><?= $stokMenipis ?> barang</span></div>
        <?php if ($barangMenipis): ?>
            <div class="table-wrap"><table class="data-table"><thead><tr><th>Nama barang</th><th>Kode</th><th>Stok</th><th>Status</th></tr></thead><tbody>
            <?php foreach ($barangMenipis as $b): ?><tr><td><strong><?= e($b['nama_barang']) ?></strong><small class="cell-subtitle"><?= e($b['kategori']) ?></small></td><td class="muted-cell"><?= e($b['kode_barang']) ?></td><td><strong><?= (int)$b['stok'] ?></strong></td><td><span class="status status-warning">Menipis</span></td></tr><?php endforeach; ?>
            </tbody></table></div>
        <?php else: ?><div class="empty-state"><span>✓</span><strong>Stok aman</strong><p>Belum ada barang dengan stok 5 atau kurang.</p></div><?php endif; ?>
        <a class="panel-link" href="barang.php">Lihat semua barang <span>→</span></a>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><span class="panel-kicker">AKSES CEPAT</span><h2>Menu utama</h2></div></div>
        <div class="quick-menu">
            <a href="transaksi.php" class="quick-item"><span class="quick-icon quick-green">＋</span><span><strong>Transaksi baru</strong><small>Mulai proses penjualan</small></span><b>→</b></a>
            <a href="tambah_barang.php" class="quick-item"><span class="quick-icon quick-blue">▦</span><span><strong>Tambah barang</strong><small>Masukkan produk baru</small></span><b>→</b></a>
            <a href="riwayat.php" class="quick-item"><span class="quick-icon quick-orange">▤</span><span><strong>Riwayat penjualan</strong><small>Cek transaksi sebelumnya</small></span><b>→</b></a>
        </div>
        <div class="stock-alert-box"><span>!</span><div><strong><?= $stokMenipis ?> produk perlu diperiksa</strong><small>Perhatikan jumlah stok agar tidak kehabisan.</small></div></div>
    </section>
</div>

<section class="panel recent-panel">
    <div class="panel-heading"><div><span class="panel-kicker">AKTIVITAS TERBARU</span><h2>Transaksi terakhir</h2></div><a class="panel-link panel-link-inline" href="riwayat.php">Lihat semua <span>→</span></a></div>
    <?php if ($transaksiTerbaru): ?><div class="table-wrap"><table class="data-table"><thead><tr><th>No. invoice</th><th>Tanggal</th><th>Total</th><th>Pembayaran</th><th></th></tr></thead><tbody>
        <?php foreach ($transaksiTerbaru as $t): ?><tr><td><strong><?= e($t['no_invoice']) ?></strong></td><td class="muted-cell"><?= tanggal_indo($t['tanggal'], true) ?></td><td><strong><?= rupiah($t['total']) ?></strong></td><td><span class="status status-success">Lunas</span></td><td><a class="table-action" href="struk.php?id=<?= (int)$t['id_penjualan'] ?>">Detail ↗</a></td></tr><?php endforeach; ?>
    </tbody></table></div><?php else: ?><div class="empty-state"><span>▤</span><strong>Belum ada transaksi</strong><p>Transaksi yang berhasil diproses akan muncul di sini.</p><a class="button button-primary button-small" href="transaksi.php">Mulai transaksi</a></div><?php endif; ?>
</section>
<?php require 'partials/footer.php'; ?>
