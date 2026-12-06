<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

if (local_demo_mode_enabled()) {
    require_login();
    redirect('dashboard.php');
}

if (!empty($_SESSION['user'])) {
    redirect('dashboard.php');
}

$error = '';
$oldEmail = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $oldEmail = trim(strtolower($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif (!filter_var($oldEmail, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Masukkan email dan password yang benar.';
    } else {
        $pdo = db();
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
        $rateLimit = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE email = :email AND ip_address = :ip
             AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)'
        );
        $rateLimit->execute(['email' => $oldEmail, 'ip' => $clientIp]);
        $recentAttempts = (int) $rateLimit->fetchColumn();

        if ($recentAttempts >= 5) {
            $error = 'Terlalu banyak percobaan login. Silakan coba kembali setelah 15 menit.';
        } else {
            $statement = $pdo->prepare('SELECT id, full_name, email, password_hash, role, is_active FROM users WHERE email = :email LIMIT 1');
            $statement->execute(['email' => $oldEmail]);
            $account = $statement->fetch();
        }

        if (isset($account) && $account && (int) $account['is_active'] === 1 && password_verify($password, $account['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int) $account['id'],
                'full_name' => $account['full_name'],
                'email' => $account['email'],
                'role' => $account['role'],
            ];

            $update = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
            $update->execute(['id' => $account['id']]);
            $clearAttempts = $pdo->prepare('DELETE FROM login_attempts WHERE email = :email AND ip_address = :ip');
            $clearAttempts->execute(['email' => $oldEmail, 'ip' => $clientIp]);
            log_activity($pdo, (int) $account['id'], 'login', 'Pengguna berhasil login.');
            set_flash('success', 'Selamat datang, ' . $account['full_name'] . '.');
            redirect('dashboard.php');
        }

        if ($recentAttempts < 5 && (!isset($account) || !$account || (int) $account['is_active'] !== 1 || !password_verify($password, $account['password_hash']))) {
            $recordAttempt = $pdo->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (:email, :ip)');
            $recordAttempt->execute(['email' => $oldEmail, 'ip' => $clientIp]);
            // Pesan dibuat umum agar sistem tidak membocorkan apakah email terdaftar.
            $error = 'Email atau password salah, atau akun sedang tidak aktif.';
        }
    }
}

$flash = get_flash();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-layout">
    <section class="auth-brand-panel">
        <a class="brand brand-light" href="<?= e(url()) ?>"><span class="brand-mark">P</span><span class="brand-copy"><strong>PAYROLL</strong><small>MANAGEMENT SYSTEM</small></span></a>
        <div class="auth-brand-content"><div class="eyebrow eyebrow-light">EMPLOYEE & PAYROLL ADMINISTRATION</div><h1>Administrasi lebih rapi.<br><span>Keputusan lebih pasti.</span></h1><p>Kelola informasi karyawan dan proses penggajian perusahaan melalui alur kerja yang tertata.</p></div>
        <div class="auth-brand-footer"><span>SECURE WORKSPACE</span><span>© <?= date('Y') ?> PAYROLL SYSTEM</span></div>
    </section>

    <section class="auth-form-panel">
        <div class="auth-form-wrap">
            <a class="back-link" href="<?= e(url()) ?>">← Kembali ke halaman awal</a>
            <div class="auth-heading"><div class="eyebrow">SELAMAT DATANG KEMBALI</div><h2>Login ke akun Anda</h2><p>Masukkan email dan password untuk melanjutkan.</p></div>

            <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
            <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

            <form method="post" action="" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" value="<?= e($oldEmail) ?>" placeholder="nama@perusahaan.com" autocomplete="username" required autofocus>
                <div class="password-label"><label for="password">Password</label><span>Gunakan password akun Anda</span></div>
                <div class="password-wrap"><input class="form-control" type="password" id="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required><button type="button" class="password-toggle" data-toggle-password="password">Lihat</button></div>
                <button class="button button-primary button-full" type="submit">Login <span>→</span></button>
            </form>
            <div class="auth-security"><span>▣</span> Akses hanya untuk pengguna yang memiliki akun terdaftar.</div>
            <div class="auth-first-time">Belum ada akun administrator? <a href="<?= e(url('setup_admin.php')) ?>">Buat akun pertama</a></div>
        </div>
    </section>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
