<?php
// Konfigurasi umum aplikasi.
// Jika nama folder proyek di htdocs diubah, sesuaikan BASE_URL.

define('APP_NAME', 'Payroll Management System');
define('BASE_URL', '/payroll-system-tahap-5');

// Mode demo tanpa login hanya aktif untuk akses lokal (localhost/127.0.0.1).
// Ubah menjadi false sebelum aplikasi dipasang pada server/jaringan publik.
define('LOCAL_DEMO_MODE', true);

date_default_timezone_set('Asia/Jakarta');

