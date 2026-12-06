<?php
require_once 'functions.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    set_flash('error', 'Nomor transaksi tidak valid.');
    redirect('riwayat.php');
}
$stmt = $koneksi->prepare("SELECT * FROM penjualan WHERE id_penjualan = ?");
$stmt->execute([$id]);
$penjualan = $stmt->fetch();
if (!$penjualan) {
    set_flash('error', 'Data transaksi tidak ditemukan.');
    redirect('riwayat.php');
}
$stmt = $koneksi->prepare("SELECT d.*, b.kode_barang, b.nama_barang FROM detail_penjualan d LEFT JOIN barang b ON b.id_barang = d.id_barang WHERE d.id_penjualan = ? ORDER BY d.id_detail ASC");
$stmt->execute([$id]);
$detail = $stmt->fetchAll();

$pageTitle = 'Struk ' . $penjualan['no_invoice'];
$activePage = 'riwayat';
require 'partials/header.php';
?>
<div class="page-heading page-heading-row no-print"><div><div class="eyebrow"><span class="eyebrow-line"></span> BUKTI PEMBAYARAN</div><h1>Detail Transaksi</h1><p>Transaksi berhasil tersimpan di database.</p></div><div class="heading-actions"><a href="riwayat.php" class="button button-outline">← Kembali</a><button type="button" class="button button-primary" onclick="window.print()">Cetak Struk ⎙</button></div></div>
<div class="receipt-wrap"><div class="receipt-card"><div class="receipt-brand"><span class="receipt-brand-mark">N</span><h2>NusaMart</h2><p>MINIMARKET · STRUK PEMBAYARAN</p></div><div class="receipt-success"><span>✓</span> TRANSAKSI BERHASIL</div><div class="receipt-meta"><div><span>No. invoice</span><strong><?= e($penjualan['no_invoice']) ?></strong></div><div><span>Tanggal</span><strong><?= tanggal_indo($penjualan['tanggal'], true) ?></strong></div></div><div class="receipt-dashed"></div><div class="receipt-items"><div class="receipt-table-head"><span>ITEM</span><span>SUBTOTAL</span></div><?php foreach ($detail as $d): ?><div class="receipt-line"><div><strong><?= e($d['nama_barang'] ?? 'Barang dihapus') ?></strong><small><?= (int)$d['jumlah'] ?> × <?= rupiah($d['harga']) ?></small></div><strong><?= rupiah($d['subtotal']) ?></strong></div><?php endforeach; ?></div><div class="receipt-dashed"></div><div class="receipt-payment"><div><span>Total belanja</span><strong><?= rupiah($penjualan['total']) ?></strong></div><div><span>Uang diterima</span><strong><?= rupiah($penjualan['bayar']) ?></strong></div><div class="receipt-change"><span>Kembalian</span><strong><?= rupiah($penjualan['kembalian']) ?></strong></div></div><div class="receipt-thanks"><strong>Terima kasih telah berbelanja!</strong><span>Barang yang sudah dibeli tidak dapat ditukar.</span><div class="receipt-barcode">|| ||| | || |||| || | ||| ||||</div><small><?= e($penjualan['no_invoice']) ?></small></div></div></div>
<?php require 'partials/footer.php'; ?>
