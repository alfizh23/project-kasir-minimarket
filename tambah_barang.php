<?php
require_once 'functions.php';
$pageTitle = 'Tambah Barang';
$activePage = 'barang';
require 'partials/header.php';
?>
<div class="page-heading"><div><div class="eyebrow"><span class="eyebrow-line"></span> INVENTARIS TOKO</div><h1>Tambah Barang</h1><p>Masukkan informasi produk baru ke dalam inventaris minimarket.</p></div></div>
<div class="form-layout">
    <section class="form-card"><div class="form-card-heading"><div><span class="panel-kicker">FORMULIR PRODUK</span><h2>Informasi barang</h2><p>Pastikan kode barang berbeda dari produk lainnya.</p></div><span class="form-card-icon">▦</span></div>
        <form method="POST" action="barang.php" class="form-grid">
            <input type="hidden" name="action" value="save">
            <label>Kode barang <span class="required-mark">*</span><input type="text" name="kode_barang" maxlength="30" placeholder="Contoh: BRG-001" required></label>
            <label>Nama barang <span class="required-mark">*</span><input type="text" name="nama_barang" maxlength="150" placeholder="Masukkan nama produk" required></label>
            <label>Kategori<input type="text" name="kategori" maxlength="80" placeholder="Contoh: Minuman, Makanan, Perawatan" value="Umum"></label>
            <label>Harga jual (Rp) <span class="required-mark">*</span><input type="number" name="harga" min="0" step="1" placeholder="Contoh: 12000" required></label>
            <label>Stok awal <span class="required-mark">*</span><input type="number" name="stok" min="0" step="1" placeholder="Contoh: 25" required></label>
            <div class="form-actions"><a class="button button-outline" href="barang.php">Batal</a><button class="button button-primary" type="submit">Simpan Barang <span>→</span></button></div>
        </form>
    </section>
    <aside class="form-aside"><div class="aside-icon">✦</div><h3>Tips pengisian</h3><ul><li>Gunakan kode barang yang unik agar mudah dicari.</li><li>Isi kategori agar inventaris lebih terorganisir.</li><li>Pastikan harga jual menggunakan angka tanpa titik atau simbol rupiah.</li><li>Stok akan berkurang otomatis saat transaksi berhasil.</li></ul><div class="aside-note"><strong>Catatan</strong><p>Data barang yang sudah disimpan dapat diubah kembali melalui halaman Data Barang.</p></div></aside>
</div>
<?php require 'partials/footer.php'; ?>
