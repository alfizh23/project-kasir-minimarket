-- NusaMart POS - Database MySQL/MariaDB untuk XAMPP
-- PERHATIAN: script ini menghapus tabel lama beserta seluruh data di dalamnya.
-- Export/backup database lama terlebih dahulu jika masih ada data yang ingin disimpan.

CREATE DATABASE IF NOT EXISTS db_minimarket
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_minimarket;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS detail_penjualan;
DROP TABLE IF EXISTS penjualan;
DROP TABLE IF EXISTS barang;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE barang (
    id_barang INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_barang VARCHAR(30) NOT NULL UNIQUE,
    nama_barang VARCHAR(150) NOT NULL,
    kategori VARCHAR(80) NOT NULL DEFAULT 'Umum',
    harga BIGINT UNSIGNED NOT NULL DEFAULT 0,
    stok INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_barang_nama (nama_barang),
    INDEX idx_barang_kategori (kategori),
    INDEX idx_barang_stok (stok)
) ENGINE=InnoDB;

CREATE TABLE penjualan (
    id_penjualan BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_invoice VARCHAR(40) NOT NULL UNIQUE,
    tanggal DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total BIGINT UNSIGNED NOT NULL DEFAULT 0,
    bayar BIGINT UNSIGNED NOT NULL DEFAULT 0,
    kembalian BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_penjualan_tanggal (tanggal)
) ENGINE=InnoDB;

CREATE TABLE detail_penjualan (
    id_detail BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_penjualan BIGINT UNSIGNED NOT NULL,
    id_barang INT UNSIGNED NOT NULL,
    jumlah INT UNSIGNED NOT NULL,
    harga BIGINT UNSIGNED NOT NULL,
    subtotal BIGINT UNSIGNED NOT NULL,
    CONSTRAINT fk_detail_penjualan FOREIGN KEY (id_penjualan)
        REFERENCES penjualan(id_penjualan) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_detail_barang FOREIGN KEY (id_barang)
        REFERENCES barang(id_barang) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_detail_penjualan (id_penjualan),
    INDEX idx_detail_barang (id_barang)
) ENGINE=InnoDB;

INSERT INTO barang (kode_barang, nama_barang, kategori, harga, stok) VALUES
('BRG-001', 'Air Mineral 600 ml', 'Minuman', 4000, 40),
('BRG-002', 'Teh Botol 450 ml', 'Minuman', 5500, 30),
('BRG-003', 'Mi Instan Goreng', 'Makanan', 3500, 60),
('BRG-004', 'Beras Premium 5 kg', 'Sembako', 72000, 12),
('BRG-005', 'Gula Pasir 1 kg', 'Sembako', 17000, 18),
('BRG-006', 'Minyak Goreng 1 L', 'Sembako', 19000, 16),
('BRG-007', 'Susu UHT Cokelat 250 ml', 'Minuman', 6500, 24),
('BRG-008', 'Biskuit Cokelat', 'Makanan', 8500, 20),
('BRG-009', 'Sabun Mandi', 'Perawatan', 5000, 3),
('BRG-010', 'Pasta Gigi 120 gr', 'Perawatan', 12500, 8);
