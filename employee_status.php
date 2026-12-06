<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_login();
require_roles(['super_admin', 'hr']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    set_flash('danger', 'Permintaan tidak valid. Silakan coba kembali.');
    redirect('employees.php');
}

$id = (int) ($_POST['employee_id'] ?? 0);
$newStatus = (string) ($_POST['new_status'] ?? '');
if ($id < 1 || !in_array($newStatus, ['active', 'inactive'], true)) {
    set_flash('danger', 'Data perubahan status tidak valid.');
    redirect('employees.php');
}

$pdo = db();
$statement = $pdo->prepare('SELECT full_name FROM employees WHERE id = :id');
$statement->execute(['id' => $id]);
$name = $statement->fetchColumn();
if (!$name) {
    set_flash('warning', 'Karyawan tidak ditemukan.');
    redirect('employees.php');
}

$update = $pdo->prepare('UPDATE employees SET employment_status = :status WHERE id = :id');
$update->execute(['status' => $newStatus, 'id' => $id]);
log_activity($pdo, (int) current_user()['id'], 'employee_status_changed', 'Mengubah status ' . $name . ' menjadi ' . $newStatus . '.');
set_flash('success', 'Status karyawan berhasil diperbarui. Data dan riwayatnya tetap tersimpan.');
redirect('employees.php');
