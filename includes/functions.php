<?php
require_once __DIR__ . '/../config/app.php';

// Pengaturan session dasar. Gunakan HTTPS saat aplikasi dipasang di server produksi.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE_URL ?: '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}


function local_demo_mode_enabled(): bool
{
    if (!defined('LOCAL_DEMO_MODE') || LOCAL_DEMO_MODE !== true) {
        return false;
    }

    $host = strtolower((string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

function local_demo_user(): array
{
    // ID 1 dipakai sebagai referensi internal untuk kolom audit/FK.
    // Baris users dengan ID 1 harus tetap ada di database lokal.
    return [
        'id' => 1,
        'full_name' => 'Mode Demo Lokal',
        'email' => 'demo@localhost',
        'role' => 'super_admin',
    ];
}

function text_length(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    $count = preg_match_all('/./us', $value, $matches);
    return $count === false ? strlen($value) : $count;
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim(BASE_URL, '/') . ($path !== '' ? '/' . ltrim($path, '/') : '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

function verify_csrf_token(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['_csrf_token'])
        && hash_equals($_SESSION['_csrf_token'], $token);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['_flash'])) {
        return null;
    }

    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

function format_rupiah($amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function indonesian_month_name(int $month): string
{
    $months = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    return $months[$month] ?? '';
}

function format_indonesian_date(string $format = 'd F Y', ?int $timestamp = null): string
{
    $timestamp = $timestamp ?? time();
    $date = date($format, $timestamp);
    return str_replace(date('F', $timestamp), indonesian_month_name((int) date('n', $timestamp)), $date);
}

function role_label(string $role): string
{
    return match ($role) {
        'super_admin' => 'Super Administrator',
        'hr' => 'Human Resources',
        'finance' => 'Finance',
        default => 'Pengguna',
    };
}

function require_roles(array $allowedRoles): void
{
    if (local_demo_mode_enabled()) {
        return;
    }

    $user = $_SESSION['user'] ?? null;
    if (!$user || !in_array($user['role'] ?? '', $allowedRoles, true)) {
        http_response_code(403);
        exit('Akses ditolak. Akun Anda tidak memiliki izin untuk membuka halaman ini.');
    }
}

function log_activity(PDO $pdo, ?int $userId, string $action, string $description): void
{
    try {
        $statement = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (:user_id, :action, :description, :ip)'
        );
        $statement->execute([
            'user_id' => $userId,
            'action' => $action,
            'description' => $description,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $exception) {
        // Kegagalan pencatatan aktivitas tidak boleh menghentikan proses utama.
        error_log('Activity log error: ' . $exception->getMessage());
    }
}

function valid_date_or_null(?string $date): bool
{
    if ($date === null || $date === '') {
        return true;
    }
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed instanceof DateTime && $parsed->format('Y-m-d') === $date;
}
