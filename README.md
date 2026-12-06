# Payroll Management System — Tahap 5

Payroll Management System merupakan aplikasi pengelolaan administrasi karyawan dan penggajian berbasis PHP, HTML, CSS, JavaScript, dan MySQL/MariaDB. Aplikasi ini digunakan untuk mengelola data karyawan, absensi, cuti, lembur, komponen gaji, proses penggajian, slip gaji, riwayat pembayaran, serta laporan penggajian perusahaan.

**Versi:** 1.4  
**Tahap:** 5  
**Database:** `web_payroll`

## Fitur

- Menampilkan dashboard ringkasan administrasi karyawan dan penggajian.
- Mengelola data karyawan.
- Menambah, mengubah, dan mengelola status karyawan.
- Mengelola data divisi dan jabatan.
- Menyimpan riwayat perubahan gaji pokok karyawan.
- Mengelola data absensi dan rekap kehadiran karyawan.
- Mencatat jam masuk, jam keluar, keterlambatan, dan ketidakhadiran.
- Mengelola pengajuan cuti dan izin karyawan.
- Mencatat dan mengelola pengajuan lembur.
- Mengatur komponen pendapatan dan potongan gaji.
- Mengatur komponen gaji untuk setiap karyawan.
- Mengelola kasbon dan potongan pinjaman karyawan.
- Membuat periode penggajian.
- Menghitung gaji karyawan berdasarkan komponen penggajian.
- Menambahkan penyesuaian pendapatan dan potongan.
- Memeriksa dan menyetujui hasil penggajian.
- Mencatat pembayaran gaji karyawan.
- Menampilkan slip gaji berdasarkan periode penggajian.
- Mencetak atau menyimpan slip gaji dalam format PDF melalui browser.
- Menampilkan riwayat pembayaran gaji.
- Mencatat tanggal, metode, dan referensi pembayaran.
- Menampilkan laporan penggajian berdasarkan periode, divisi, karyawan, dan status pembayaran.
- Mengekspor laporan ke format CSV.
- Mengelola identitas perusahaan untuk ditampilkan pada slip gaji dan laporan.
- Menyimpan aktivitas administrasi melalui activity log.

## Teknologi

- PHP 8.1+
- MySQL/MariaDB
- PDO (PHP Data Objects)
- HTML5
- CSS3
- JavaScript
- XAMPP

## Struktur Proyek

```text
payroll-system-tahap-5/
├── assets/
│   ├── css/
│   │   └── style.css
│   └── js/
│       └── app.js
│
├── config/
│   ├── .htaccess
│   ├── app.php
│   └── database.php
│
├── database/
│   ├── .htaccess
│   ├── web_payroll.sql
│   ├── upgrade_stage_3.sql
│   ├── upgrade_stage_4.sql
│   └── upgrade_stage_5.sql
│
├── docs/
│   ├── dashboard.png
│   └── penggajian.png
│
├── includes/
│   ├── .htaccess
│   ├── auth.php
│   ├── functions.php
│   ├── layout_start.php
│   ├── layout_end.php
│   ├── payroll_helpers.php
│   └── report_helpers.php
│
├── attendance.php
├── company_settings.php
├── dashboard.php
├── departments.php
├── employee_compensation.php
├── employee_form.php
├── employee_status.php
├── employees.php
├── index.php
├── leave.php
├── loans.php
├── login.php
├── logout.php
├── overtime.php
├── payment_history.php
├── payroll.php
├── payroll_process.php
├── payslip.php
├── payslips.php
├── reports.php
├── salary_components.php
├── setup_admin.php
├── test.php
├── VERSION
├── .htaccess
└── README.md
```

## Struktur Database

Database yang digunakan adalah `web_payroll` dengan beberapa tabel utama untuk mendukung pengelolaan karyawan dan penggajian.

### Tabel Pengguna dan Organisasi

| Tabel | Keterangan |
|---|---|
| `users` | Menyimpan akun pengguna dan hak akses sistem |
| `login_attempts` | Mencatat percobaan login |
| `departments` | Menyimpan data divisi perusahaan |
| `positions` | Menyimpan data jabatan karyawan |

### Tabel Data Karyawan

| Tabel | Keterangan |
|---|---|
| `employees` | Menyimpan identitas dan informasi karyawan |
| `employee_salary_histories` | Menyimpan riwayat perubahan gaji pokok |
| `employee_salary_components` | Mengatur komponen gaji setiap karyawan |

### Tabel Absensi dan Pengajuan

| Tabel | Keterangan |
|---|---|
| `attendances` | Menyimpan data kehadiran karyawan |
| `leave_requests` | Menyimpan pengajuan cuti dan izin |
| `overtime_requests` | Menyimpan pengajuan dan persetujuan lembur |

### Tabel Penggajian

| Tabel | Keterangan |
|---|---|
| `salary_components` | Menyimpan komponen pendapatan dan potongan |
| `payroll_periods` | Menyimpan periode penggajian |
| `payrolls` | Menyimpan hasil penggajian setiap karyawan |
| `payroll_details` | Menyimpan rincian pendapatan dan potongan |
| `payroll_adjustments` | Menyimpan penyesuaian penggajian |
| `payroll_loan_deductions` | Menyimpan rincian potongan pinjaman |
| `loans` | Menyimpan data pinjaman karyawan |

### Tabel Tahap 5

| Tabel | Keterangan |
|---|---|
| `payroll_payment_logs` | Menyimpan riwayat pembayaran gaji karyawan |
| `company_settings` | Menyimpan identitas perusahaan |
| `activity_logs` | Menyimpan riwayat aktivitas pengguna |

## Persyaratan

Pastikan perangkat telah memiliki:

- XAMPP
- Apache
- MySQL atau MariaDB
- PHP versi 8.1 atau lebih baru
- Ekstensi PDO MySQL
- Web browser

## Instalasi

1. Pastikan XAMPP sudah terpasang pada perangkat.

2. Letakkan folder proyek pada direktori `htdocs` XAMPP:

   ```text
   C:\xampp82\htdocs\payroll-system-tahap-5
   ```

3. Aktifkan **Apache** dan **MySQL** melalui XAMPP Control Panel.

4. Buka phpMyAdmin melalui browser:

   ```text
   http://localhost/phpmyadmin
   ```

5. Pilih tab **Import**, kemudian pilih file `database/web_payroll.sql` untuk membuat database dan struktur tabel dasar.

6. Setelah database `web_payroll` terbentuk, import file upgrade secara berurutan:

   - `database/upgrade_stage_3.sql`
   - `database/upgrade_stage_4.sql`
   - `database/upgrade_stage_5.sql`

7. Pastikan seluruh proses import berhasil tanpa pesan kesalahan.

8. Pastikan konfigurasi database pada `config/database.php` sudah sesuai dengan pengaturan MySQL/MariaDB.

**Catatan:** Untuk database yang sudah mencapai Tahap 4, jangan import ulang database utama dan upgrade sebelumnya. Lakukan backup database terlebih dahulu, kemudian jalankan `upgrade_stage_5.sql` saja.

## Konfigurasi Database

Pengaturan koneksi database terdapat pada file `config/database.php`.

Konfigurasi yang digunakan:

```php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'web_payroll');
define('DB_USER', 'root');
define('DB_PASS', '');
```

Aplikasi menggunakan PDO untuk menghubungkan PHP dengan MySQL/MariaDB.

Sesuaikan host, port, username, dan password apabila konfigurasi database berbeda.

## Konfigurasi Mode Demo Lokal

Aplikasi dilengkapi fitur **Local Demo Mode** yang memungkinkan pengguna membuka dashboard tanpa memasukkan email dan password.

Pengaturan terdapat pada `config/app.php`:

```php
define('APP_NAME', 'Payroll Management System');
define('BASE_URL', '/payroll-system-tahap-5');
define('LOCAL_DEMO_MODE', true);
```

Apabila `LOCAL_DEMO_MODE` bernilai `true`, aplikasi memberikan akses otomatis melalui identitas demo:

- Nama: Mode Demo Lokal
- Email: demo@localhost
- Role: super_admin

Mode demo hanya aktif ketika aplikasi diakses melalui `localhost`, `127.0.0.1`, atau `::1`.

**Penting:** Mode demo digunakan untuk pengujian lokal. Baris akun pada tabel `users` dengan ID `1` harus tetap tersedia sebagai referensi internal dan pencatatan aktivitas.

Sebelum aplikasi digunakan pada server atau jaringan publik, ubah `LOCAL_DEMO_MODE` menjadi `false` dan gunakan sistem autentikasi normal.

## Menjalankan Aplikasi

Setelah Apache dan MySQL aktif serta database sudah berhasil disiapkan, buka alamat berikut melalui web browser:

```text
http://localhost/payroll-system-tahap-5/
```

Pada konfigurasi Demo Lokal, aplikasi akan langsung mengarahkan pengguna ke halaman Dashboard tanpa login.

Alamat Dashboard:

```text
http://localhost/payroll-system-tahap-5/dashboard.php
```

## Cara Menggunakan

### 1. Dashboard

1. Buka halaman utama aplikasi.
2. Sistem menampilkan ringkasan administrasi karyawan dan penggajian.
3. Periksa informasi jumlah karyawan aktif, divisi, pembayaran gaji, dan status periode.
4. Periksa ringkasan kehadiran dan aktivitas terbaru.
5. Gunakan menu navigasi untuk membuka fitur lainnya.

### 2. Mengelola Data Karyawan

1. Pilih menu **Data Karyawan**.
2. Tambahkan data karyawan baru.
3. Masukkan kode karyawan, nama, informasi pribadi, divisi, jabatan, dan informasi gaji.
4. Simpan data karyawan.
5. Data yang sudah disimpan akan muncul pada daftar karyawan.

### 3. Mengelola Divisi dan Jabatan

1. Pilih menu **Divisi & Jabatan**.
2. Tambahkan data divisi perusahaan.
3. Tambahkan jabatan sesuai struktur organisasi.
4. Tentukan gaji pokok standar apabila diperlukan.
5. Gunakan data tersebut saat mengelola informasi karyawan.

### 4. Mengelola Absensi

1. Pilih menu **Absensi & Rekap**.
2. Pilih karyawan dan tanggal kehadiran.
3. Masukkan jam masuk dan jam keluar.
4. Tentukan status kehadiran.
5. Simpan data absensi.
6. Periksa rekap kehadiran karyawan.

### 5. Mengelola Cuti dan Lembur

1. Pilih menu **Cuti & Izin** untuk mencatat pengajuan ketidakhadiran.
2. Periksa pengajuan cuti dan izin yang masuk.
3. Pilih menu **Lembur** untuk mencatat waktu kerja tambahan.
4. Periksa durasi lembur dan proses persetujuannya.

### 6. Mengatur Komponen Gaji

1. Pilih menu **Komponen Gaji**.
2. Tambahkan jenis pendapatan atau potongan.
3. Tentukan jenis dan nominal komponen.
4. Pilih menu **Atur Gaji Karyawan**.
5. Tentukan komponen yang berlaku untuk setiap karyawan.
6. Simpan pengaturan kompensasi.

### 7. Mengelola Kasbon

1. Pilih menu **Kasbon**.
2. Pilih karyawan yang mengajukan pinjaman.
3. Masukkan jumlah pinjaman dan cicilan.
4. Simpan data pinjaman.
5. Informasi pinjaman digunakan sebagai dasar potongan pada proses penggajian.

### 8. Melakukan Proses Penggajian

1. Pilih menu **Proses Penggajian**.
2. Buat periode penggajian.
3. Tentukan tanggal awal dan akhir periode.
4. Jalankan proses perhitungan gaji.
5. Periksa rincian pendapatan dan potongan karyawan.
6. Tambahkan penyesuaian apabila diperlukan.
7. Lakukan pemeriksaan dan persetujuan hasil penggajian.
8. Setelah periode disetujui, Finance dapat mencatat pembayaran gaji setiap karyawan.

Alur status periode penggajian:

`Draft → Calculated → Reviewed → Approved → Paid → Closed`

### 9. Melihat dan Mencetak Slip Gaji

1. Pilih menu **Slip Gaji**.
2. Pilih tahun dan bulan periode penggajian.
3. Gunakan filter divisi atau pencarian karyawan apabila diperlukan.
4. Pilih slip gaji yang ingin dilihat.
5. Periksa rincian pendapatan, potongan, dan gaji bersih.
6. Klik tombol cetak.
7. Pilih **Save as PDF** pada dialog cetak browser untuk menyimpan slip gaji.

### 10. Melihat Riwayat Pembayaran

1. Pilih menu **Riwayat Pembayaran**.
2. Sistem menampilkan daftar pembayaran gaji yang sudah dicatat oleh Finance.
3. Gunakan filter tanggal, karyawan, divisi, atau metode pembayaran.
4. Periksa nominal pembayaran dan referensi transaksi.

### 11. Membuat Laporan Penggajian

1. Pilih menu **Laporan**.
2. Tentukan periode penggajian.
3. Pilih divisi, karyawan, dan status pembayaran apabila diperlukan.
4. Periksa ringkasan pendapatan kotor, potongan, dan gaji bersih.
5. Gunakan fitur ekspor CSV untuk mengunduh laporan.
6. Buka file CSV menggunakan Microsoft Excel apabila diperlukan.

### 12. Mengatur Identitas Perusahaan

1. Pilih menu **Identitas Perusahaan**.
2. Masukkan nama perusahaan.
3. Lengkapi alamat, nomor telepon, dan email perusahaan.
4. Simpan perubahan.
5. Informasi perusahaan akan digunakan pada tampilan slip gaji dan dokumen laporan.

## Bukti Pengujian

Pengujian aplikasi dilakukan menggunakan Apache dan MySQL/MariaDB pada XAMPP82.

| Pengujian | Hasil yang Diharapkan |
|---|---|
| Membuka halaman utama | Dashboard berhasil ditampilkan |
| Koneksi database | Aplikasi terhubung ke `web_payroll` |
| Menampilkan data karyawan | Daftar karyawan ditampilkan |
| Mengelola divisi dan jabatan | Data organisasi dapat dikelola |
| Mengelola absensi | Data kehadiran tersimpan |
| Mengelola cuti dan lembur | Data pengajuan dapat dikelola |
| Mengatur komponen gaji | Komponen pendapatan dan potongan tersimpan |
| Mengelola kasbon | Data pinjaman karyawan tersimpan |
| Menghitung penggajian | Rincian pendapatan dan potongan ditampilkan |
| Menyetujui payroll | Status periode berubah sesuai alur |
| Melihat slip gaji | Rincian slip gaji ditampilkan |
| Mencetak slip gaji | Fitur cetak browser dapat digunakan |
| Melihat riwayat pembayaran | Data pembayaran ditampilkan |
| Membuat laporan | Ringkasan penggajian ditampilkan |
| Ekspor laporan | File CSV berhasil diunduh |

Hasil aktual pengujian dicatat setelah setiap fitur dijalankan menggunakan data pengujian.

## Tangkapan Layar

### Dashboard

![Dashboard Payroll Management System](docs/dashboard.png)

### Rincian Penggajian

![Rincian Penggajian Karyawan](docs/penggajian.png)

## Batasan dan Catatan Sistem

- Slip gaji menggunakan snapshot rincian `payroll_details` yang tersimpan pada saat perhitungan payroll dilakukan.
- Slip gaji tersedia untuk hasil penggajian yang sudah disetujui.
- Riwayat pembayaran mencatat transaksi pembayaran gaji setiap karyawan.
- Sistem belum mendukung pembayaran parsial, pembatalan transaksi pembayaran, atau pengembalian dana.
- Ekspor laporan menggunakan format CSV, bukan workbook Excel `.xlsx`.
- Penyimpanan slip gaji dalam PDF menggunakan fitur cetak browser.
- Perhitungan PPh 21, BPJS, nominal lembur, prorata, dan jenis upah harian atau shift masih memerlukan peninjauan kebijakan serta perhitungan manual dari pihak yang berwenang.
- Mode Demo Lokal memberikan akses administrator tanpa autentikasi dan hanya diperuntukkan bagi pengujian pada komputer lokal.

Sebelum digunakan untuk operasional perusahaan, lakukan pengujian perhitungan gaji, pemeriksaan hak akses, backup database, dan peninjauan keamanan aplikasi.