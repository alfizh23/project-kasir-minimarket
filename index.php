<?php
require_once __DIR__ . '/includes/auth.php';
if (local_demo_mode_enabled()) {
    require_login();
    redirect('dashboard.php');
}
$flash = get_flash();
$isLoggedIn = !empty($_SESSION['user']);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Sistem administrasi karyawan dan penggajian perusahaan.">
    <title>Selamat Datang | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="welcome-body">
<header class="welcome-nav wrap">
    <a class="brand" href="<?= e(url()) ?>">
        <span class="brand-mark">P</span>
        <span class="brand-copy"><strong>PAYROLL</strong><small>MANAGEMENT SYSTEM</small></span>
    </a>
    <a class="button button-outline button-small" href="<?= e(url($isLoggedIn ? 'dashboard.php' : 'login.php')) ?>">
        <?= $isLoggedIn ? 'Buka Dashboard' : 'Login' ?> <span aria-hidden="true">→</span>
    </a>
</header>

<main>
    <?php if ($flash): ?>
        <div class="wrap"><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div></div>
    <?php endif; ?>

    <section class="hero wrap">
        <div class="hero-copy">
            <div class="eyebrow"><span></span> HUMAN RESOURCES & PAYROLL PLATFORM</div>
            <h1>Kelola karyawan.<br><span>Atur penggajian.</span><br>Lebih terstruktur.</h1>
            <p class="hero-description">Satu tempat untuk mengelola informasi karyawan, kehadiran, proses penggajian, dan laporan perusahaan dengan alur kerja yang lebih jelas.</p>
            <div class="hero-actions">
                <a class="button button-primary" href="<?= e(url($isLoggedIn ? 'dashboard.php' : 'login.php')) ?>">
                    <?= $isLoggedIn ? 'Masuk ke Dashboard' : 'Masuk ke Sistem' ?> <span aria-hidden="true">→</span>
                </a>
                <a class="text-link" href="#fitur">Jelajahi fitur <span aria-hidden="true">↓</span></a>
            </div>
            <div class="hero-note"><span class="note-check">✓</span> Dirancang untuk administrasi perusahaan yang rapi dan dapat ditelusuri.</div>
        </div>

        <div class="hero-visual" aria-label="Ilustrasi ringkasan dashboard penggajian">
            <div class="visual-glow"></div>
            <div class="preview-window">
                <div class="preview-top"><div class="preview-brand"><span class="preview-mark">P</span><strong>PAYROLL</strong></div><span class="preview-period">OVERVIEW · 2026</span></div>
                <div class="preview-heading"><div><small>OVERVIEW</small><strong>Ringkasan perusahaan</strong></div><span class="preview-pill">● CONTOH TAMPILAN</span></div>
                <div class="preview-cards">
                    <div class="preview-card"><small>Total karyawan</small><strong>128</strong><span>Data terkelola</span></div>
                    <div class="preview-card accent-card"><small>Payroll bulan ini</small><strong>Rp 482jt</strong><span>Ringkasan ilustrasi</span></div>
                </div>
                <div class="preview-chart">
                    <div class="chart-title"><strong>Tren pengeluaran</strong><small>Ilustrasi</small></div>
                    <div class="chart-bars"><i style="height:35%"></i><i style="height:52%"></i><i style="height:43%"></i><i style="height:68%"></i><i style="height:57%"></i><i style="height:85%"></i><i style="height:72%"></i></div>
                    <div class="chart-months"><span>Jun</span><span>Jul</span><span>Agu</span><span>Sep</span><span>Okt</span><span>Nov</span><span>Des</span></div>
                </div>
                <div class="preview-bottom"><span><i></i> Contoh tampilan · bukan data aktual</span><span>PAYROLL SYSTEM</span></div>
            </div>
            <div class="floating-note"><span class="floating-icon">✓</span><div><strong>Alur lebih teratur</strong><small>Kelola proses dalam satu tempat</small></div></div>
        </div>
    </section>

    <section class="feature-section" id="fitur">
        <div class="wrap">
            <div class="section-heading"><div class="eyebrow">SATU SISTEM, ALUR LEBIH JELAS</div><h2>Administrasi yang tertata<br>mulai dari data hingga payroll.</h2><p>Modul dirancang saling terhubung. Data karyawan menjadi dasar absensi dan penggajian, sedangkan hasilnya dapat ditinjau melalui laporan.</p></div>
            <div class="feature-grid">
                <article class="feature-card"><div class="feature-icon">♙</div><h3>Data Karyawan</h3><p>Kelola identitas, status kerja, divisi, jabatan, dan informasi penggajian.</p><span>MASTER DATA</span></article>
                <article class="feature-card"><div class="feature-icon">◷</div><h3>Kehadiran</h3><p>Catat absensi, keterlambatan, cuti, izin, dan lembur karyawan.</p><span>ATTENDANCE</span></article>
                <article class="feature-card"><div class="feature-icon">◈</div><h3>Penggajian</h3><p>Susun gaji dari komponen pendapatan, tunjangan, dan potongan.</p><span>PAYROLL</span></article>
                <article class="feature-card"><div class="feature-icon">▤</div><h3>Laporan</h3><p>Tinjau rekap penggajian dan riwayat transaksi untuk kebutuhan administrasi.</p><span>REPORTING</span></article>
            </div>
        </div>
    </section>

    <section class="welcome-cta wrap">
        <div><div class="eyebrow">PAYROLL MANAGEMENT SYSTEM</div><h2>Mulai dari data yang rapi.</h2><p>Masuk ke sistem untuk mengelola administrasi perusahaan.</p></div>
        <a class="button button-light" href="<?= e(url($isLoggedIn ? 'dashboard.php' : 'login.php')) ?>"><?= $isLoggedIn ? 'Buka Dashboard' : 'Login ke Sistem' ?> <span>→</span></a>
    </section>
</main>
<footer class="welcome-footer wrap"><span>© <?= date('Y') ?> Payroll Management System</span><span>Employee & Payroll Administration</span></footer>
</body>
</html>
