<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

if (local_demo_mode_enabled()) {
    require_login();
    redirect('dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(405);
    exit('Permintaan tidak valid. Silakan kembali ke aplikasi.');
}

$user = $_SESSION['user'] ?? null;
if ($user) {
    log_activity(db(), (int) $user['id'], 'logout', 'Pengguna keluar dari sistem.');
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

header('Location: ' . url('login.php'));
exit;
