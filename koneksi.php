<?php
// Koneksi database untuk XAMPP (MySQL/MariaDB)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = 'localhost';
$user = 'root';
$password = '';
$database = 'db_minimarket';

try {
    $koneksi = new PDO(
        "mysql:host={$host};dbname={$database};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die('Koneksi database gagal. Pastikan MySQL XAMPP aktif dan database db_minimarket sudah diimpor. Detail: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
