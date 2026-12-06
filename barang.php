<?php
require_once 'functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = filter_input(INPUT_POST, 'id_barang', FILTER_VALIDATE_INT);

    if ($action === 'delete' && $id) {
        try {
            $stmt = $koneksi->prepare("DELETE FROM barang WHERE id_barang = ?");
            $stmt->execute([$id]);
            set_flash('success', 'Barang berhasil dihapus.');
        } catch (PDOException $e) {
            set_flash('error', 'Barang tidak dapat dihapus karena sudah digunakan dalam riwayat transaksi.');
        }
        redirect('barang.php');
    }

    if ($action === 'save') {
        $kode = strtoupper(trim($_POST['kode_barang'] ?? ''));
        $nama = trim($_POST['nama_barang'] ?? '');
        $kategori = trim($_POST['kategori'] ?? 'Umum');
        $harga = filter_var($_POST['harga'] ?? null, FILTER_VALIDATE_INT);
        $stok = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);
        $editId = filter_var($_POST['id_barang'] ?? null, FILTER_VALIDATE_INT);

        if ($kode === '' || $nama === '' || $harga === false || $harga < 0 || $stok === false || $stok < 0) {
            set_flash('error', 'Lengkapi data dengan benar. Harga dan stok tidak boleh negatif.');
            redirect($editId ? 'barang.php?aksi=edit&id=' . $editId : 'tambah_barang.php');
        }

        try {
            if ($editId) {
                $stmt = $koneksi->prepare("UPDATE barang SET kode_barang=?, nama_barang=?, kategori=?, harga=?, stok=? WHERE id_barang=?");
                $stmt->execute([$kode, $nama, $kategori ?: 'Umum', $harga, $stok, $editId]);
                set_flash('success', 'Perubahan data barang berhasil disimpan.');
            } else {
                $stmt = $koneksi->prepare("INSERT INTO barang (kode_barang, nama_barang, kategori, harga, stok) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$kode, $nama, $kategori ?: 'Umum', $harga, $stok]);
                set_flash('success', 'Barang baru berhasil ditambahkan.');
            }
        } catch (PDOException $e) {
            set_flash('error', $e->getCode() === '23000' ? 'Kode barang sudah digunakan. Gunakan kode yang berbeda.' : 'Data barang gagal disimpan.');
        }
        redirect('barang.php');
    }
}

$editBarang = null;
if (($_GET['aksi'] ?? '') === 'edit' && isset($_GET['id'])) {
    $stmt = $koneksi->prepare("SELECT * FROM barang WHERE id_barang = ?");
    $stmt->execute([(int)$_GET['id']]);
    $editBarang = $stmt->fetch();
}

$keyword = trim($_GET['cari'] ?? '');
if ($keyword !== '') {
    $stmt = $koneksi->prepare("SELECT * FROM barang WHERE kode_barang LIKE ? OR nama_barang LIKE ? OR kategori LIKE ? ORDER BY nama_barang ASC");
    $like = '%' . $keyword . '%';
    $stmt->execute([$like, $like, $like]);
    $barangList = $stmt->fetchAll();
} else {
    $barangList = $koneksi->query("SELECT * FROM barang ORDER BY id_barang DESC")->fetchAll();
}
$totalJenis = (int)$koneksi->query("SELECT COUNT(*) FROM barang")->fetchColumn();
$totalUnit = (int)$koneksi->query("SELECT COALESCE(SUM(stok),0) FROM barang")->fetchColumn();

$pageTitle = 'Data Barang';
$activePage = 'barang';
require 'partials/header.php';
?>
<div class="page-heading page-heading-row"><div><div class="eyebrow"><span class="eyebrow-line"></span> INVENTARIS TOKO</div><h1>Data Barang</h1><p>Kelola produk, harga jual, kategori, dan ketersediaan stok.</p></div><a class="button button-primary" href="tambah_barang.php"><span>＋</span> Tambah Barang</a></div>
<div class="mini-summary-row"><div class="mini-summary"><span class="mini-summary-icon">▦</span><div><strong><?= number_format($totalJenis, 0, ',', '.') ?></strong><small>Jenis barang</small></div></div><div class="mini-summary"><span class="mini-summary-icon mini-icon-blue">▤</span><div><strong><?= number_format($totalUnit, 0, ',', '.') ?></strong><small>Total unit stok</small></div></div></div>
<section class="panel inventory-panel">
    <div class="panel-heading panel-heading-wrap"><div><span class="panel-kicker">DAFTAR INVENTARIS</span><h2>Semua barang <span class="count-badge"><?= count($barangList) ?></span></h2></div>
        <form class="search-form" method="GET"><span>⌕</span><input type="search" name="cari" placeholder="Cari nama, kode, kategori..." value="<?= e($keyword) ?>"><button type="submit">Cari</button><?php if ($keyword !== ''): ?><a href="barang.php" class="clear-search">Reset</a><?php endif; ?></form>
    </div>
    <?php if ($barangList): ?><div class="table-wrap"><table class="data-table inventory-table"><thead><tr><th>Produk</th><th>Kode barang</th><th>Kategori</th><th>Harga jual</th><th>Stok</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
    <?php foreach ($barangList as $b): ?><tr><td><div class="product-cell"><span class="product-avatar"><?= e(mb_strtoupper(mb_substr($b['nama_barang'], 0, 1))) ?></span><div><strong><?= e($b['nama_barang']) ?></strong><small>ID #<?= (int)$b['id_barang'] ?></small></div></div></td><td class="muted-cell"><?= e($b['kode_barang']) ?></td><td><span class="category-chip"><?= e($b['kategori']) ?></span></td><td><strong><?= rupiah($b['harga']) ?></strong></td><td><strong><?= number_format((int)$b['stok'], 0, ',', '.') ?></strong></td><td><?php if ((int)$b['stok'] <= 0): ?><span class="status status-danger">Habis</span><?php elseif ((int)$b['stok'] <= 5): ?><span class="status status-warning">Menipis</span><?php else: ?><span class="status status-success">Tersedia</span><?php endif; ?></td><td><div class="row-actions"><a class="icon-action" href="barang.php?aksi=edit&id=<?= (int)$b['id_barang'] ?>" title="Edit barang">✎</a><form method="POST" onsubmit="return confirm('Yakin ingin menghapus barang ini?')"><input type="hidden" name="action" value="delete"><input type="hidden" name="id_barang" value="<?= (int)$b['id_barang'] ?>"><button class="icon-action icon-action-danger" type="submit" title="Hapus barang">×</button></form></div></td></tr><?php endforeach; ?>
    </tbody></table></div><?php else: ?><div class="empty-state"><span>⌕</span><strong><?= $keyword ? 'Barang tidak ditemukan' : 'Belum ada data barang' ?></strong><p><?= $keyword ? 'Coba kata kunci lain.' : 'Tambahkan barang pertama untuk mulai mengelola inventaris.' ?></p><?php if (!$keyword): ?><a class="button button-primary button-small" href="tambah_barang.php">Tambah barang</a><?php endif; ?></div><?php endif; ?>
</section>
<?php if ($editBarang): ?><div class="modal-backdrop"><section class="form-card modal-card"><div class="form-card-heading"><div><span class="panel-kicker">UBAH INVENTARIS</span><h2>Edit barang</h2></div><a class="modal-close" href="barang.php">×</a></div><form method="POST" class="form-grid"><input type="hidden" name="action" value="save"><input type="hidden" name="id_barang" value="<?= (int)$editBarang['id_barang'] ?>"><label>Kode barang<input name="kode_barang" maxlength="30" required value="<?= e($editBarang['kode_barang']) ?>"></label><label>Nama barang<input name="nama_barang" maxlength="150" required value="<?= e($editBarang['nama_barang']) ?>"></label><label>Kategori<input name="kategori" maxlength="80" value="<?= e($editBarang['kategori']) ?>"></label><label>Harga jual (Rp)<input type="number" name="harga" min="0" step="1" required value="<?= (int)$editBarang['harga'] ?>"></label><label>Jumlah stok<input type="number" name="stok" min="0" step="1" required value="<?= (int)$editBarang['stok'] ?>"></label><div class="form-actions"><a class="button button-outline" href="barang.php">Batal</a><button class="button button-primary" type="submit">Simpan perubahan</button></div></form></section></div><?php endif; ?>
<?php require 'partials/footer.php'; ?>
