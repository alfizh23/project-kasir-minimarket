<?php
require_once __DIR__ . '/functions.php';

function require_login(): void
{
    if (local_demo_mode_enabled()) {
        // Mode demo: isi sesi otomatis, tanpa meminta email/password.
        // Hanya aktif ketika aplikasi dibuka melalui localhost/127.0.0.1.
        $_SESSION['user'] = local_demo_user();
        return;
    }

    if (empty($_SESSION['user'])) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk membuka halaman tersebut.');
        redirect('login.php');
    }
}

function current_user(): ?array
{
    if (local_demo_mode_enabled()) {
        return $_SESSION['user'] ?? local_demo_user();
    }

    return $_SESSION['user'] ?? null;
}
