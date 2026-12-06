<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_login();

$pdo = db();
$activeEmployees = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE employment_status = 'active'")->fetchColumn();
$today = date('Y-m-d');
$todayAttendance = $pdo->prepare("SELECT COUNT(*) AS recorded, SUM(attendance_status = 'present') AS present_count, SUM(attendance_status = 'late') AS late_count, SUM(attendance_status = 'absent') AS absent_count FROM attendances WHERE attendance_date = :today");
$todayAttendance->execute(['today' => $today]);
$todayAttendanceSummary = $todayAttendance->fetch() ?: ['recorded' => 0, 'present_count' => 0, 'late_count' => 0, 'absent_count' => 0];
$pendingLeaveCount = (int) $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE request_status = 'pending'")->fetchColumn();
$pendingOvertimeCount = (int) $pdo->query("SELECT COUNT(*) FROM overtime_requests WHERE request_status = 'pending'")->fetchColumn();
$totalDepartments = (int) $pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn();
$currentMonth = date('Y-m');
$monthStatement = $pdo->prepare("SELECT COALESCE(SUM(net_salary), 0) FROM payrolls WHERE status = 'paid' AND DATE_FORMAT(payment_date, '%Y-%m') = :month");
$monthStatement->execute(['month' => $currentMonth]);
$paidThisMonth = (float) $monthStatement->fetchColumn();

$periodStatement = $pdo->prepare('SELECT status FROM payroll_periods WHERE period_month = :month AND period_year = :year LIMIT 1');
$periodStatement->execute(['month' => (int) date('n'), 'year' => (int) date('Y')]);
$currentPeriodStatusRaw = $periodStatement->fetchColumn() ?: null;
$currentPeriodStatus = $currentPeriodStatusRaw ? match ($currentPeriodStatusRaw) { 'draft' => 'Draft', 'calculated' => 'Sudah dihitung', 'reviewed' => 'Sudah diperiksa', 'approved' => 'Disetujui', 'paid' => 'Sudah dibayar', 'closed' => 'Ditutup', default => ucfirst($currentPeriodStatusRaw) } : 'Belum Dibuat';

$activities = $pdo->query(
    'SELECT al.action, al.description, al.created_at, u.full_name
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     ORDER BY al.created_at DESC
     LIMIT 6'
)->fetchAll();

$chartStatement = $pdo->query(
    "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS month_key, SUM(net_salary) AS total
     FROM payrolls
     WHERE status = 'paid' AND payment_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
     GROUP BY DATE_FORMAT(payment_date, '%Y-%m')
     ORDER BY month_key ASC"
);
$chartRows = $chartStatement->fetchAll();
$chartMap = [];
foreach ($chartRows as $row) {
    $chartMap[$row['month_key']] = (float) $row['total'];
}
$chartData = [];
for ($i = 5; $i >= 0; $i--) {
    $monthTime = strtotime('-' . $i . ' months');
    $key = date('Y-m', $monthTime);
    $chartData[] = ['label' => date('M', $monthTime), 'amount' => $chartMap[$key] ?? 0];
}
$maxChart = max(array_column($chartData, 'amount'));
$maxChart = $maxChart > 0 ? $maxChart : 1;

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">RINGKASAN OPERASIONAL</div><h2>Selamat datang, <?= e($user['full_name'] ?? 'Administrator') ?> 👋</h2><p>Berikut gambaran awal administrasi karyawan dan penggajian perusahaan.</p></div>
    <div class="intro-date"><span>HARI INI</span><strong><?= e(format_indonesian_date('d F Y')) ?></strong></div>
</div>

<div class="notice-panel"><span class="notice-icon">i</span><div><strong>Workspace berhasil dibuka.</strong><p>Modul karyawan, kehadiran, komponen gaji, kasbon, dan proses penggajian sudah tersedia. Pastikan data diperiksa sebelum periode disetujui dan dibayar.</p></div></div>

<div class="stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Total karyawan aktif</span><span class="stat-icon maroon-icon">♙</span></div><strong class="stat-value"><?= number_format($activeEmployees, 0, ',', '.') ?></strong><div class="stat-foot"><span class="stat-neutral">Data dari database</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Total divisi</span><span class="stat-icon navy-icon">▤</span></div><strong class="stat-value"><?= number_format($totalDepartments, 0, ',', '.') ?></strong><div class="stat-foot"><span class="stat-neutral">Struktur perusahaan</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Gaji dibayarkan bulan ini</span><span class="stat-icon gold-icon">◈</span></div><strong class="stat-value stat-currency"><?= e(format_rupiah($paidThisMonth)) ?></strong><div class="stat-foot"><span class="stat-neutral">Berdasarkan transaksi berstatus paid</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Status periode saat ini</span><span class="stat-icon blue-icon">◷</span></div><strong class="stat-value status-value"><?= e(ucfirst(str_replace('_', ' ', $currentPeriodStatus))) ?></strong><div class="stat-foot"><span class="stat-neutral">Periode <?= e(format_indonesian_date('F Y')) ?></span></div></article>
</div>

<section class="panel attendance-overview-panel">
    <div class="panel-heading"><div><h3>Ringkasan kehadiran hari ini</h3><p>Data sesuai catatan absensi tanggal <?= e(format_indonesian_date('d F Y')) ?>.</p></div><a class="inline-link" href="<?= e(url('attendance.php')) ?>">Buka absensi →</a></div>
    <div class="attendance-overview-grid">
        <div><span>Sudah dicatat</span><strong><?= number_format((int) ($todayAttendanceSummary['recorded'] ?? 0)) ?></strong><small>dari <?= number_format($activeEmployees) ?> karyawan aktif</small></div>
        <div><span>Hadir</span><strong><?= number_format((int) ($todayAttendanceSummary['present_count'] ?? 0)) ?></strong><small>status hadir</small></div>
        <div><span>Terlambat</span><strong><?= number_format((int) ($todayAttendanceSummary['late_count'] ?? 0)) ?></strong><small>status terlambat</small></div>
        <div><span>Menunggu cuti / izin</span><strong><?= number_format($pendingLeaveCount) ?></strong><small><a href="<?= e(url('leave.php')) ?>">Periksa pengajuan</a></small></div>
        <div><span>Menunggu lembur</span><strong><?= number_format($pendingOvertimeCount) ?></strong><small><a href="<?= e(url('overtime.php')) ?>">Periksa pengajuan</a></small></div>
    </div>
</section>

<div class="dashboard-grid">
    <section class="panel payroll-chart-panel">
        <div class="panel-heading"><div><h3>Ringkasan pembayaran gaji</h3><p>Enam bulan terakhir · berdasarkan pembayaran yang tercatat</p></div><span class="panel-label">PAYROLL</span></div>
        <div class="chart-total"><strong><?= e(format_rupiah($paidThisMonth)) ?></strong><span>Total pembayaran bulan ini</span></div>
        <div class="dashboard-bars" aria-label="Grafik pembayaran gaji enam bulan terakhir">
            <?php foreach ($chartData as $item): ?>
                <div class="dashboard-bar-item"><div class="bar-track"><div class="bar-fill" style="height: <?= (int) max(3, ($item['amount'] / $maxChart) * 100) ?>%" title="<?= e(format_rupiah($item['amount'])) ?>"></div></div><span><?= e($item['label']) ?></span></div>
            <?php endforeach; ?>
        </div>
        <div class="chart-caption"><span><i></i> Total pembayaran tercatat</span><small>Data akan muncul setelah payroll dibangun dan diproses.</small></div>
    </section>

    <section class="panel activity-panel">
        <div class="panel-heading"><div><h3>Aktivitas terbaru</h3><p>Riwayat aktivitas akun pada sistem</p></div><span class="activity-live"><i></i> LIVE</span></div>
        <?php if (!$activities): ?>
            <div class="empty-state"><span class="empty-icon">◷</span><strong>Belum ada aktivitas</strong><p>Aktivitas login dan perubahan data akan tercatat di sini.</p></div>
        <?php else: ?>
            <div class="activity-list">
                <?php foreach ($activities as $activity): ?>
                    <div class="activity-item"><span class="activity-dot"></span><div class="activity-copy"><strong><?= e($activity['description']) ?></strong><small><?= e($activity['full_name'] ?? 'Sistem') ?> · <?= e(date('d M Y, H:i', strtotime($activity['created_at']))) ?></small></div></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="panel quick-panel">
    <div class="panel-heading"><div><h3>Akses cepat</h3><p>Buka modul yang sudah aktif atau lihat tahapan berikutnya</p></div></div>
    <div class="quick-grid">
        <a class="quick-item quick-item-link" href="<?= e(url('employees.php')) ?>"><span class="quick-icon">♙</span><div><strong>Data karyawan</strong><small>Tambah, cari, edit, dan kelola status karyawan</small></div><span class="coming-tag ready-tag">BUKA</span></a>
        <a class="quick-item quick-item-link" href="<?= e(url('departments.php')) ?>"><span class="quick-icon">▤</span><div><strong>Divisi & Jabatan</strong><small>Atur struktur organisasi dan gaji acuan</small></div><span class="coming-tag ready-tag">BUKA</span></a>
        <a class="quick-item quick-item-link" href="<?= e(url('attendance.php')) ?>"><span class="quick-icon">◷</span><div><strong>Absensi & Rekap</strong><small>Input kehadiran harian dan lihat rekap bulanan</small></div><span class="coming-tag ready-tag">BUKA</span></a>
        <a class="quick-item quick-item-link" href="<?= e(url('leave.php')) ?>"><span class="quick-icon">▣</span><div><strong>Cuti & Izin</strong><small>Catat dan tinjau pengajuan karyawan</small></div><span class="coming-tag ready-tag">BUKA</span></a>
        <a class="quick-item quick-item-link" href="<?= e(url('overtime.php')) ?>"><span class="quick-icon">↗</span><div><strong>Lembur</strong><small>Catat durasi dan setujui jam lembur</small></div><span class="coming-tag ready-tag">BUKA</span></a>
        <a class="quick-item quick-item-link" href="<?= e(url('payroll.php')) ?>"><span class="quick-icon">◈</span><div><strong>Proses Penggajian</strong><small>Hitung gaji, tinjau, setujui, dan catat pembayaran</small></div><span class="coming-tag ready-tag">BUKA</span></a>
        <a class="quick-item quick-item-link" href="<?= e(url('payslips.php')) ?>"><span class="quick-icon">▱</span><div><strong>Slip Gaji</strong><small>Lihat, cetak, dan simpan slip gaji sebagai PDF</small></div><span class="coming-tag ready-tag">BUKA</span></a>
        <a class="quick-item quick-item-link" href="<?= e(url('reports.php')) ?>"><span class="quick-icon">▥</span><div><strong>Laporan Penggajian</strong><small>Rekap gaji per periode, divisi, dan karyawan</small></div><span class="coming-tag ready-tag">BUKA</span></a>
    </div>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
