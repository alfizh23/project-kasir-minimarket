# Kasir Minimarket (NusaMart)

NusaMart merupakan aplikasi kasir minimarket berbasis PHP, HTML, CSS, JavaScript, dan MySQL/MariaDB. Aplikasi ini digunakan untuk mengelola inventaris barang, memproses transaksi penjualan, memantau stok, serta melihat riwayat penjualan dan mencetak struk pembayaran.

## Fitur

- Menampilkan halaman utama (Landing Page) dengan ringkasan kondisi toko.
- Menampilkan dashboard yang berisi total barang, total stok, transaksi hari ini, dan omzet harian.
- Menampilkan daftar barang beserta kode, nama, kategori, harga, dan stok.
- Menambahkan data barang baru.
- Mengedit informasi barang yang sudah tersimpan.
- Menghapus data barang yang belum digunakan dalam transaksi.
- Mencari barang berdasarkan kode, nama, dan kategori.
- Menampilkan status stok barang (Tersedia, Menipis, dan Habis).
- Menampilkan daftar barang yang memiliki stok menipis.
- Memproses transaksi menggunakan keranjang belanja.
- Menambahkan beberapa jenis barang dalam satu transaksi.
- Menghapus barang dari keranjang dan mengosongkan keranjang.
- Menghitung subtotal dan total pembayaran secara otomatis.
- Menyediakan pilihan pembayaran cepat seperti uang pas dan pembulatan.
- Memvalidasi ketersediaan stok dan jumlah pembayaran.
- Menghitung uang kembalian secara otomatis.
- Membuat nomor invoice secara otomatis.
- Memperbarui stok barang setelah transaksi berhasil.
- Menyimpan data penjualan dan detail penjualan ke database.
- Menampilkan riwayat transaksi dan pencarian berdasarkan nomor invoice.
- Menampilkan detail transaksi dan mencetak ulang struk pembayaran.

## Teknologi

- PHP
- MySQL/MariaDB
- PDO (PHP Data Objects)
- HTML5
- CSS3
- JavaScript
- XAMPP

## Struktur Proyek

```text
kasir_minimarket/
├── assets/
│   ├── css/
│   │   └── style.css
│   └── js/
│       └── app.js
│
├── docs/
│   ├── dashboard.png
│   ├── tambah_barang.png
│   └── transaksi_kasir.png
│
├── partials/
│   ├── header.php
│   └── footer.php
│
├── index.php
├── dashboard.php
├── barang.php
├── tambah_barang.php
├── transaksi.php
├── riwayat.php
├── struk.php
├── koneksi.php
├── functions.php
├── database.sql
└── README.md
```

## Struktur Database

Database yang digunakan adalah `db_minimarket` dengan tiga tabel utama, yaitu `barang`, `penjualan`, dan `detail_penjualan`.

### Tabel `barang`

Digunakan untuk menyimpan informasi inventaris barang minimarket.

| Kolom | Keterangan |
|---|---|
| `id_barang` | ID barang |
| `kode_barang` | Kode unik barang |
| `nama_barang` | Nama barang |
| `kategori` | Kategori barang |
| `harga` | Harga jual barang |
| `stok` | Jumlah stok barang |
| `created_at` | Waktu data barang dibuat |
| `updated_at` | Waktu terakhir data barang diperbarui |

### Tabel `penjualan`

Digunakan untuk menyimpan informasi transaksi penjualan.

| Kolom | Keterangan |
|---|---|
| `id_penjualan` | ID penjualan |
| `no_invoice` | Nomor invoice transaksi |
| `tanggal` | Tanggal dan waktu transaksi |
| `total` | Total harga pembelian |
| `bayar` | Jumlah uang pembayaran |
| `kembalian` | Jumlah uang kembalian |
| `created_at` | Waktu transaksi dibuat |

### Tabel `detail_penjualan`

Digunakan untuk menyimpan rincian barang yang dibeli pada setiap transaksi.

| Kolom | Keterangan |
|---|---|
| `id_detail` | ID detail penjualan |
| `id_penjualan` | ID transaksi penjualan |
| `id_barang` | ID barang yang dibeli |
| `jumlah` | Jumlah barang yang dibeli |
| `harga` | Harga barang saat transaksi |
| `subtotal` | Total harga berdasarkan jumlah pembelian |

Hubungan antartabel menggunakan Foreign Key. Tabel `detail_penjualan` terhubung dengan tabel `penjualan` dan `barang` untuk menjaga keterkaitan data transaksi.

Database juga dilengkapi dengan 10 data barang contoh yang dapat digunakan untuk pengujian awal aplikasi.

## Persyaratan

Pastikan perangkat telah memiliki:

- XAMPP
- PHP
- Apache
- MySQL atau MariaDB
- Ekstensi PDO MySQL
- Ekstensi MBstring
- Web browser

## Instalasi

1. Pastikan XAMPP sudah terpasang pada perangkat.

2. Aktifkan **Apache** dan **MySQL** melalui XAMPP Control Panel.

3. Letakkan folder proyek pada direktori XAMPP:

   ```text
   C:\xampp\htdocs\kasir_minimarket
   ```

   Sesuaikan lokasi folder dengan direktori XAMPP yang digunakan.

4. Buka phpMyAdmin melalui browser:

   ```text
   http://localhost/phpmyadmin
   ```

5. Pilih menu **Import**.

6. Pilih file `database.sql` yang terdapat di dalam folder proyek.

7. Klik **Import** untuk menjalankan perintah SQL.

8. Database `db_minimarket` akan dibuat secara otomatis beserta tiga tabel utama dan data barang contoh.

**Catatan:** File `database.sql` menggunakan perintah `DROP TABLE IF EXISTS` untuk membuat ulang ketiga tabel. Proses import ulang akan menghapus data lama dalam tabel tersebut. Lakukan backup terlebih dahulu apabila masih terdapat data yang ingin disimpan.

## Konfigurasi Database

Pengaturan koneksi database terdapat pada file `koneksi.php`.

Konfigurasi database yang digunakan:

```php
$host = 'localhost';
$user = 'root';
$password = '';
$database = 'db_minimarket';
```

Aplikasi menggunakan PDO untuk menghubungkan PHP dengan MySQL/MariaDB.

Pengaturan koneksi menggunakan:

- Host: `localhost`
- Username: `root`
- Password: kosong secara default
- Database: `db_minimarket`
- Character Set: `utf8mb4`

Sesuaikan konfigurasi host, username, password, dan nama database apabila pengaturan MySQL/MariaDB berbeda.

## Menjalankan Aplikasi

Setelah Apache dan MySQL aktif serta database berhasil diimpor, buka alamat berikut melalui web browser:

```text
http://localhost/kasir_minimarket/
```

Halaman tersebut akan menampilkan Landing Page NusaMart.

Untuk membuka dashboard aplikasi, gunakan alamat:

```text
http://localhost/kasir_minimarket/dashboard.php
```

Pada aplikasi terdapat beberapa menu utama:

- **Dashboard** untuk melihat ringkasan aktivitas toko.
- **Data Barang** untuk mengelola inventaris minimarket.
- **Kasir** untuk memproses transaksi penjualan.
- **Riwayat** untuk melihat transaksi yang telah dilakukan.

## Cara Menggunakan

### 1. Dashboard

1. Buka halaman dashboard.
2. Sistem menampilkan total barang yang terdaftar.
3. Lihat jumlah keseluruhan stok barang.
4. Periksa jumlah transaksi dan omzet hari ini.
5. Periksa daftar barang dengan stok menipis.
6. Lihat aktivitas transaksi terbaru.
7. Gunakan menu akses cepat untuk membuka fitur lainnya.

### 2. Mengelola Data Barang

1. Pilih menu **Data Barang**.
2. Sistem menampilkan daftar inventaris barang.
3. Gunakan kolom pencarian untuk mencari barang berdasarkan kode, nama, atau kategori.
4. Klik tombol **Tambah Barang** untuk memasukkan produk baru.
5. Isi kode barang, nama barang, kategori, harga jual, dan stok awal.
6. Klik **Simpan Barang**.
7. Untuk mengubah data, klik ikon edit pada barang yang dipilih.
8. Untuk menghapus barang, klik ikon hapus dan konfirmasi penghapusan.

Barang yang telah digunakan dalam transaksi tidak dapat dihapus agar riwayat penjualan tetap terjaga.

### 3. Menambahkan Barang

1. Buka menu **Data Barang**.
2. Klik tombol **Tambah Barang**.
3. Masukkan kode barang yang unik.
4. Masukkan nama barang.
5. Isi kategori barang.
6. Masukkan harga jual dan stok awal.
7. Klik **Simpan Barang**.
8. Data barang akan disimpan ke database dan muncul pada daftar inventaris.

### 4. Melakukan Transaksi Penjualan

1. Pilih menu **Kasir**.
2. Pilih barang yang ingin dibeli.
3. Masukkan jumlah pembelian.
4. Klik **Tambah ke Keranjang**.
5. Ulangi langkah tersebut untuk menambahkan barang lainnya.
6. Periksa daftar barang dan jumlah pembelian dalam keranjang.
7. Hapus barang atau kosongkan keranjang apabila diperlukan.
8. Periksa total belanja.
9. Masukkan jumlah uang pembayaran.
10. Gunakan pilihan pembayaran cepat apabila diperlukan.
11. Klik **Proses Pembayaran**.

Sistem akan memeriksa ketersediaan stok dan kecukupan pembayaran. Apabila transaksi valid, sistem akan menyimpan data penjualan, menyimpan detail barang yang dibeli, dan mengurangi stok secara otomatis.

### 5. Melihat dan Mencetak Struk

1. Setelah pembayaran berhasil, sistem akan menampilkan halaman detail transaksi.
2. Periksa nomor invoice dan tanggal transaksi.
3. Periksa rincian barang yang dibeli.
4. Periksa total belanja, uang diterima, dan kembalian.
5. Klik tombol **Cetak Struk**.
6. Browser akan membuka fitur pencetakan untuk mencetak bukti pembayaran.

### 6. Melihat Riwayat Penjualan

1. Pilih menu **Riwayat**.
2. Sistem menampilkan daftar transaksi penjualan terbaru.
3. Gunakan kolom pencarian untuk menemukan transaksi berdasarkan nomor invoice.
4. Periksa tanggal transaksi, jumlah jenis barang, total belanja, pembayaran, dan kembalian.
5. Klik **Lihat Struk** untuk membuka detail transaksi.
6. Cetak kembali struk apabila diperlukan.

## Proses Transaksi

Dalam proses pembayaran, aplikasi menggunakan mekanisme database transaction untuk menjaga konsistensi data.

Tahapan proses transaksi meliputi:

1. Barang ditambahkan ke keranjang menggunakan session PHP.
2. Sistem menghitung total belanja berdasarkan barang dan jumlah pembelian.
3. Sistem memulai database transaction.
4. Sistem memeriksa kembali data barang dan ketersediaan stok.
5. Sistem mengunci data stok selama proses pembayaran.
6. Sistem memvalidasi jumlah pembayaran.
7. Sistem menghitung kembalian.
8. Sistem membuat nomor invoice secara otomatis.
9. Sistem menyimpan data penjualan.
10. Sistem menyimpan detail barang yang dibeli.
11. Sistem mengurangi stok barang sesuai jumlah pembelian.
12. Sistem menyelesaikan transaksi menggunakan `COMMIT`.
13. Keranjang dikosongkan dan halaman struk ditampilkan.

Apabila terjadi kesalahan selama proses transaksi, sistem menggunakan `ROLLBACK` untuk membatalkan perubahan yang belum berhasil diselesaikan.

## Bukti Pengujian

Pengujian aplikasi dapat dilakukan melalui beberapa skenario berikut.

| Pengujian | Hasil yang Diharapkan |
|---|---|
| Membuka halaman utama | Landing Page NusaMart ditampilkan |
| Membuka dashboard | Ringkasan aktivitas toko ditampilkan |
| Menampilkan data barang | Daftar inventaris ditampilkan |
| Menambah barang | Data barang tersimpan |
| Mengedit barang | Perubahan data berhasil disimpan |
| Menghapus barang | Barang yang tidak terikat transaksi berhasil dihapus |
| Mencari barang | Data sesuai kata kunci ditampilkan |
| Menambahkan barang ke keranjang | Barang masuk ke keranjang |
| Menambahkan beberapa jenis barang | Semua barang tampil dalam keranjang |
| Memasukkan jumlah melebihi stok | Sistem menolak penambahan atau pembayaran |
| Memasukkan pembayaran kurang | Sistem menolak transaksi |
| Melakukan pembayaran valid | Transaksi tersimpan |
| Menghitung total dan kembalian | Perhitungan dilakukan otomatis |
| Memperbarui stok | Stok berkurang sesuai pembelian |
| Membuat invoice | Nomor invoice dibuat otomatis |
| Melihat riwayat penjualan | Daftar transaksi ditampilkan |
| Mencari nomor invoice | Transaksi sesuai pencarian ditemukan |
| Melihat struk | Detail pembayaran ditampilkan |
| Mencetak struk | Fitur cetak browser terbuka |

## Tangkapan Layar

### Dashboard

![Dashboard NusaMart](docs/dashboard.png)

### Memilih Barang untuk Transaksi

![Memilih Barang](docs/tambah_barang.png)

### Keranjang dan Pembayaran

![Keranjang dan Pembayaran](docs/transaksi_kasir.png)

