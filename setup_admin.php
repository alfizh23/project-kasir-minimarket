<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

if (local_demo_mode_enabled()) {
    require_login();
    redirect('dashboard.php');
}

$pdo = db();
$userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$error = '';
$created = false;

if ($userCount === 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['full_name'] ?? '');
    $email = trim(strtolower($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirmation'] ?? '';

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Masukkan nama lengkap dan alamat email yang valid.';
    } elseif (strlen($password) < 10) {
        $error = 'Password minimal harus terdiri dari 10 karakter.';
    } elseif ($password !== $confirm) {
        $error = 'Konfirmasi password tidak sama.';
    } else {
        try {
            $insert = $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role, is_active) VALUES (:name, :email, :password_hash, :role, 1)');
            $insert->execute([
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'super_admin',
            ]);
            $userId = (int) $pdo->lastInsertId();
            log_activity($pdo, $userId, 'account_created', 'Akun administrator pertama dibuat.');
            $created = true;
            $userCount = 1;
        } catch (PDOException $exception) {
            error_log('Admin setup error: ' . $exception->getMessage());
            $error = 'Akun tidak dapat dibuat. Pastikan email belum pernah digunakan.';
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Buat Administrator | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="auth-body setup-body">
<div class="setup-card">
    <a class="brand" href="<?= e(url()) ?>"><span class="brand-mark">P</span><span class="brand-copy"><strong>PAYROLL</strong><small>MANAGEMENT SYSTEM</small></span></a>
    <?php if ($created): ?>
        <div class="setup-icon success-icon">✓</div><div class="eyebrow">AKUN BERHASIL DIBUAT</div><h1>Administrator siap digunakan.</h1><p>Akun administrator pertama sudah tersimpan. Demi keamanan, hapus file <code>setup_admin.php</code> dari folder proyek setelah ini.</p><a class="button button-primary button-full" href="<?= e(url('login.php')) ?>">Lanjut ke Login →</a>
    <?php elseif ($userCount > 0): ?>
        <div class="setup-icon">✓</div><div class="eyebrow">PENYIAPAN SELESAI</div><h1>Akun administrator sudah tersedia.</h1><p>Halaman ini hanya bisa digunakan untuk membuat akun pertama. Akun baru selanjutnya perlu dibuat melalui modul manajemen pengguna.</p><a class="button button-primary button-full" href="<?= e(url('login.php')) ?>">Ke halaman Login →</a>
    <?php else: ?>
        <div class="eyebrow">PENYIAPAN AWAL</div><h1>Buat akun administrator</h1><p>Akun ini akan memiliki akses tertinggi pada sistem. Gunakan email aktif dan password yang kuat.</p>
        <?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="auth-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label for="full_name">Nama lengkap</label><input class="form-control" id="full_name" name="full_name" value="<?= e($_POST['full_name'] ?? '') ?>" required>
            <label for="email">Email</label><input class="form-control" type="email" id="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required>
            <label for="password">Password (minimal 10 karakter)</label><input class="form-control" type="password" id="password" name="password" minlength="10" required>
            <label for="password_confirmation">Ulangi password</label><input class="form-control" type="password" id="password_confirmation" name="password_confirmation" minlength="10" required>
            <button class="button button-primary button-full" type="submit">Buat akun administrator →</button>
        </form>
        <p class="setup-warning">Catatan: jalankan halaman ini hanya satu kali setelah database diimpor.</p>
    <?php endif; ?>
</div>
</body>
</html>
