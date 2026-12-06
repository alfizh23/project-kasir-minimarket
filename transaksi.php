<?php
require_once 'functions.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $id = filter_var($_POST['id_barang'] ?? null, FILTER_VALIDATE_INT);
        $jumlah = filter_var($_POST['jumlah'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || !$jumlah || $jumlah < 1) {
            set_flash('error', 'Pilih barang dan jumlah yang valid.');
            redirect('transaksi.php');
        }

        $stmt = $koneksi->prepare("SELECT id_barang, nama_barang, stok FROM barang WHERE id_barang = ?");
        $stmt->execute([$id]);
        $barang = $stmt->fetch();
        if (!$barang) {
            set_flash('error', 'Barang tidak ditemukan.');
        } else {
            $jumlahDiKeranjang = (int)($_SESSION['cart'][$id] ?? 0);
            if ($jumlahDiKeranjang + $jumlah > (int)$barang['stok']) {
                set_flash('error', 'Jumlah melebihi stok yang tersedia untuk ' . $barang['nama_barang'] . '.');
            } else {
                $_SESSION['cart'][$id] = $jumlahDiKeranjang + $jumlah;
                set_flash('success', $barang['nama_barang'] . ' ditambahkan ke keranjang.');
            }
        }
        redirect('transaksi.php');
    }

    if ($action === 'remove') {
        $id = (int)($_POST['id_barang'] ?? 0);
        unset($_SESSION['cart'][$id]);
        set_flash('success', 'Barang dihapus dari keranjang.');
        redirect('transaksi.php');
    }

    if ($action === 'clear') {
        $_SESSION['cart'] = [];
        set_flash('success', 'Keranjang dikosongkan.');
        redirect('transaksi.php');
    }

    if ($action === 'checkout') {
        $bayar = filter_var($_POST['bayar'] ?? null, FILTER_VALIDATE_INT);
        if (empty($_SESSION['cart'])) {
            set_flash('error', 'Keranjang masih kosong.');
            redirect('transaksi.php');
        }
        if ($bayar === false || $bayar === null || $bayar < 0) {
            set_flash('error', 'Masukkan jumlah pembayaran yang valid.');
            redirect('transaksi.php');
        }

        try {
            $koneksi->beginTransaction();
            $items = [];
            $total = 0;

            foreach ($_SESSION['cart'] as $idBarang => $qty) {
                $stmt = $koneksi->prepare("SELECT * FROM barang WHERE id_barang = ? FOR UPDATE");
                $stmt->execute([(int)$idBarang]);
                $barang = $stmt->fetch();

                if (!$barang) {
                    throw new Exception('Salah satu barang di keranjang sudah tidak tersedia.');
                }
                if ((int)$qty < 1 || (int)$qty > (int)$barang['stok']) {
                    throw new Exception('Stok ' . $barang['nama_barang'] . ' tidak mencukupi. Periksa kembali keranjang.');
                }

                $subtotal = (int)$barang['harga'] * (int)$qty;
                $total += $subtotal;
                $items[] = ['barang' => $barang, 'jumlah' => (int)$qty, 'subtotal' => $subtotal];
            }

            if ($bayar < $total) {
                throw new Exception('Uang pembayaran kurang dari total belanja.');
            }

            $kembalian = $bayar - $total;
            $invoice = 'NSM-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

            $stmt = $koneksi->prepare("INSERT INTO penjualan (no_invoice, tanggal, total, bayar, kembalian) VALUES (?, NOW(), ?, ?, ?)");
            $stmt->execute([$invoice, $total, $bayar, $kembalian]);
            $idPenjualan = (int)$koneksi->lastInsertId();

            $detailStmt = $koneksi->prepare("INSERT INTO detail_penjualan (id_penjualan, id_barang, jumlah, harga, subtotal) VALUES (?, ?, ?, ?, ?)");
            $updateStmt = $koneksi->prepare("UPDATE barang SET stok = stok - ? WHERE id_barang = ?");

            foreach ($items as $item) {
                $barang = $item['barang'];
                $detailStmt->execute([$idPenjualan, $barang['id_barang'], $item['jumlah'], $barang['harga'], $item['subtotal']]);
                $updateStmt->execute([$item['jumlah'], $barang['id_barang']]);
            }

            $koneksi->commit();
            $_SESSION['cart'] = [];
            redirect('struk.php?id=' . $idPenjualan);
        } catch (Throwable $e) {
            if ($koneksi->inTransaction()) {
                $koneksi->rollBack();
            }
            set_flash('error', $e instanceof PDOException ? 'Transaksi gagal disimpan. Silakan periksa database.' : $e->getMessage());
            redirect('transaksi.php');
        }
    }
}

$barangTersedia = $koneksi->query("SELECT id_barang, kode_barang, nama_barang, kategori, harga, stok FROM barang WHERE stok > 0 ORDER BY nama_barang ASC")->fetchAll();
$cartItems = [];
$cartTotal = 0;
$cartCount = 0;
if (!empty($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $idBarang => $qty) {
        $stmt = $koneksi->prepare("SELECT * FROM barang WHERE id_barang = ?");
        $stmt->execute([(int)$idBarang]);
        $barang = $stmt->fetch();
        if (!$barang) {
            unset($_SESSION['cart'][$idBarang]);
            continue;
        }
        $subtotal = (int)$barang['harga'] * (int)$qty;
        $cartItems[] = ['barang' => $barang, 'jumlah' => (int)$qty, 'subtotal' => $subtotal];
        $cartTotal += $subtotal;
        $cartCount += (int)$qty;
    }
}

$pageTitle = 'Kasir';
$activePage = 'transaksi';
require 'partials/header.php';
?>
<div class="page-heading page-heading-row"><div><div class="eyebrow"><span class="eyebrow-line"></span> POINT OF SALE</div><h1>Transaksi Kasir</h1><p>Tambahkan barang ke keranjang, lalu proses pembayaran pelanggan.</p></div><div class="cashier-badge"><span class="cashier-dot"></span> Kasir siap digunakan</div></div>
<div class="cashier-layout">
    <section class="panel cashier-products">
        <div class="panel-heading"><div><span class="panel-kicker">KATALOG PRODUK</span><h2>Pilih barang</h2></div><span class="count-badge"><?= count($barangTersedia) ?> tersedia</span></div>
        <?php if ($barangTersedia): ?>
        <form method="POST" class="add-cart-form">
            <input type="hidden" name="action" value="add">
            <label class="field-label">Produk<select name="id_barang" required><option value="">Pilih produk yang akan dibeli</option><?php foreach ($barangTersedia as $b): ?><option value="<?= (int)$b['id_barang'] ?>" data-price="<?= (int)$b['harga'] ?>" data-stock="<?= (int)$b['stok'] ?>"><?= e($b['nama_barang']) ?> — <?= rupiah($b['harga']) ?> (stok <?= (int)$b['stok'] ?>)</option><?php endforeach; ?></select></label>
            <div class="add-cart-bottom"><label class="field-label">Jumlah<input type="number" name="jumlah" min="1" value="1" required></label><button type="submit" class="button button-primary">＋ Tambah ke keranjang</button></div>
        </form>
        <div class="product-picker-list"><div class="picker-list-heading">Barang tersedia <span>Harga jual</span></div><?php foreach (array_slice($barangTersedia, 0, 6) as $b): ?><div class="picker-product"><span class="product-avatar"><?= e(mb_strtoupper(mb_substr($b['nama_barang'], 0, 1))) ?></span><div><strong><?= e($b['nama_barang']) ?></strong><small><?= e($b['kode_barang']) ?> · Stok <?= (int)$b['stok'] ?></small></div><b><?= rupiah($b['harga']) ?></b></div><?php endforeach; ?><?php if (count($barangTersedia) > 6): ?><a class="panel-link" href="barang.php">Lihat semua <?= count($barangTersedia) ?> barang <span>→</span></a><?php endif; ?></div>
        <?php else: ?><div class="empty-state"><span>▦</span><strong>Belum ada barang tersedia</strong><p>Tambahkan barang atau periksa stok yang tersedia.</p><a class="button button-primary button-small" href="tambah_barang.php">Tambah barang</a></div><?php endif; ?>
    </section>

    <section class="panel cart-panel">
        <div class="panel-heading"><div><span class="panel-kicker">RINGKASAN BELANJA</span><h2>Keranjang <span class="count-badge"><?= $cartCount ?></span></h2></div><?php if ($cartItems): ?><form method="POST"><input type="hidden" name="action" value="clear"><button type="submit" class="text-button" onclick="return confirm('Kosongkan seluruh keranjang?')">Kosongkan</button></form><?php endif; ?></div>
        <?php if ($cartItems): ?>
        <div class="cart-items"><?php foreach ($cartItems as $item): $b = $item['barang']; ?><div class="cart-item"><span class="product-avatar product-avatar-small"><?= e(mb_strtoupper(mb_substr($b['nama_barang'], 0, 1))) ?></span><div class="cart-item-info"><strong><?= e($b['nama_barang']) ?></strong><small><?= $item['jumlah'] ?> × <?= rupiah($b['harga']) ?></small></div><div class="cart-item-price"><strong><?= rupiah($item['subtotal']) ?></strong><form method="POST"><input type="hidden" name="action" value="remove"><input type="hidden" name="id_barang" value="<?= (int)$b['id_barang'] ?>"><button type="submit" aria-label="Hapus <?= e($b['nama_barang']) ?>">×</button></form></div></div><?php endforeach; ?></div>
        <div class="cart-total-row"><span>Total belanja</span><strong><?= rupiah($cartTotal) ?></strong></div>
        <form method="POST" class="checkout-form" id="checkoutForm"><input type="hidden" name="action" value="checkout"><label class="field-label">Uang pembayaran (Rp)<input type="number" name="bayar" id="bayarInput" min="<?= $cartTotal ?>" step="1" placeholder="Masukkan nominal pembayaran" required></label><div class="payment-hint">Minimal pembayaran <?= rupiah($cartTotal) ?></div><div class="quick-payments"><button type="button" class="quick-pay" data-amount="<?= $cartTotal ?>">Uang pas</button><button type="button" class="quick-pay" data-amount="<?= (int)(ceil($cartTotal / 10000) * 10000) ?>">Pembulatan</button><button type="button" class="quick-pay" data-amount="<?= (int)(ceil($cartTotal / 50000) * 50000) ?>">+50 ribu</button></div><button type="submit" class="button button-primary button-block checkout-button">Proses Pembayaran <span>→</span></button></form>
        <?php else: ?><div class="empty-cart"><div class="empty-cart-icon">▱</div><strong>Keranjang masih kosong</strong><p>Pilih produk dari katalog untuk memulai transaksi.</p></div><?php endif; ?>
    </section>
</div>
<?php require 'partials/footer.php'; ?>
