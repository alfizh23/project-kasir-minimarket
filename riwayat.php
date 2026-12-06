<?php
require_once 'functions.php';

$keyword = trim($_GET['cari'] ?? '');
if ($keyword !== '') {
    $stmt = $koneksi->prepare("SELECT p.*, (SELECT COUNT(*) FROM detail_penjualan d WHERE d.id_penjualan = p.id_penjualan) AS jumlah_item FROM penjualan p WHERE p.no_invoice LIKE ? ORDER BY p.tanggal DESC");
    $stmt->execute(['%' . $keyword . '%']);
    $riwayat = $stmt->fetchAll();
} else {
    $riwayat = $koneksi->query("SELECT p.*, (SELECT COUNT(*) FROM detail_penjualan d WHERE d.id_penjualan = p.id_penjualan) AS jumlah_item FROM penjualan p ORDER BY p.tanggal DESC, p.id_penjualan DESC LIMIT 100")->fetchAll();
}
$totalTransaksi = (int)$koneksi->query("SELECT COUNT(*) FROM penjualan")->fetchColumn();
$totalOmzet = (float)$koneksi->query("SELECT COALESCE(SUM(total),0) FROM penjualan")->fetchColumn();

$pageTitle = 'Riwayat Penjualan';
$activePage = 'riwayat';
require 'partials/header.php';
?>
<div class="page-heading page-heading-row"><div><div class="eyebrow"><span class="eyebrow-line"></span> LAPORAN PENJUALAN</div><h1>Riwayat Transaksi</h1><p>Periksa transaksi yang pernah dilakukan dan cetak ulang struk.</p></div><a class="button button-primary" href="transaksi.php">＋ Transaksi Baru</a></div>
<div class="mini-summary-row"><div class="mini-summary"><span class="mini-summary-icon">▤</span><div><strong><?= number_format($totalTransaksi, 0, ',', '.') ?></strong><small>Total transaksi</small></div></div><div class="mini-summary"><span class="mini-summary-icon mini-icon-blue">Rp</span><div><strong><?= rupiah($totalOmzet) ?></strong><small>Total omzet keseluruhan</small></div></div></div>
<section class="panel inventory-panel"><div class="panel-heading panel-heading-wrap"><div><span class="panel-kicker">ARSIP PENJUALAN</span><h2>Semua transaksi <span class="count-badge"><?= count($riwayat) ?></span></h2></div><form class="search-form" method="GET"><span>⌕</span><input type="search" name="cari" placeholder="Cari nomor invoice..." value="<?= e($keyword) ?>"><button type="submit">Cari</button><?php if ($keyword !== ''): ?><a href="riwayat.php" class="clear-search">Reset</a><?php endif; ?></form></div>
<?php if ($riwayat): ?><div class="table-wrap"><table class="data-table"><thead><tr><th>No. invoice</th><th>Tanggal transaksi</th><th>Jumlah jenis barang</th><th>Total belanja</th><th>Uang diterima</th><th>Kembalian</th><th>Aksi</th></tr></thead><tbody><?php foreach ($riwayat as $t): ?><tr><td><strong><?= e($t['no_invoice']) ?></strong></td><td class="muted-cell"><?= tanggal_indo($t['tanggal'], true) ?></td><td><?= (int)$t['jumlah_item'] ?> jenis</td><td><strong><?= rupiah($t['total']) ?></strong></td><td><?= rupiah($t['bayar']) ?></td><td class="text-green"><?= rupiah($t['kembalian']) ?></td><td><a class="table-action" href="struk.php?id=<?= (int)$t['id_penjualan'] ?>">Lihat struk ↗</a></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-state"><span>▤</span><strong><?= $keyword ? 'Invoice tidak ditemukan' : 'Belum ada riwayat transaksi' ?></strong><p><?= $keyword ? 'Periksa kembali nomor invoice yang dimasukkan.' : 'Transaksi yang berhasil akan tersimpan dan tampil di halaman ini.' ?></p></div><?php endif; ?></section>
<?php require 'partials/footer.php'; ?>
