<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/payroll_helpers.php';
require_login();
$pdo = db();
$user = current_user();
$canCreate = payroll_can_edit();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        exit('Token keamanan tidak valid. Muat ulang halaman dan coba kembali.');
    }
    if (!$canCreate) {
        http_response_code(403);
        exit('Hanya HR atau Super Administrator yang dapat membuat periode penggajian.');
    }

    $month = (int) ($_POST['period_month'] ?? 0);
    $year = (int) ($_POST['period_year'] ?? 0);
    if ($month < 1 || $month > 12 || $year < 2020 || $year > 2100) {
        set_flash('danger', 'Bulan atau tahun periode tidak valid.');
        redirect('payroll.php');
    }

    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = date('Y-m-t', strtotime($startDate));
    try {
        $insert = $pdo->prepare('INSERT INTO payroll_periods (period_month, period_year, start_date, end_date, status, created_by) VALUES (:month, :year, :start_date, :end_date, "draft", :created_by)');
        $insert->execute(['month' => $month, 'year' => $year, 'start_date' => $startDate, 'end_date' => $endDate, 'created_by' => (int) $user['id']]);
        $periodId = (int) $pdo->lastInsertId();
        log_activity($pdo, (int) $user['id'], 'payroll_period_created', 'Membuat periode penggajian ' . indonesian_month_name($month) . ' ' . $year);
        set_flash('success', 'Periode penggajian berhasil dibuat. Atur penugasan komponen dan penyesuaian sebelum menghitung gaji.');
        redirect('payroll_process.php?id=' . $periodId);
    } catch (PDOException $exception) {
        set_flash('danger', 'Periode tersebut sudah pernah dibuat atau data tidak dapat disimpan.');
        redirect('payroll.php');
    }
}

$periods = $pdo->query(
    'SELECT pp.*, u.full_name AS creator_name,
       (SELECT COUNT(*) FROM payrolls p WHERE p.period_id=pp.id) AS payroll_count,
       (SELECT COUNT(*) FROM payrolls p WHERE p.period_id=pp.id AND p.status="paid") AS paid_count,
       (SELECT COALESCE(SUM(p.net_salary),0) FROM payrolls p WHERE p.period_id=pp.id) AS total_net
     FROM payroll_periods pp
     LEFT JOIN users u ON u.id=pp.created_by
     ORDER BY pp.period_year DESC, pp.period_month DESC'
)->fetchAll();
$currentMonth = (int) date('n');
$currentYear = (int) date('Y');

$pageTitle = 'Proses Penggajian';
$activeMenu = 'payroll';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">PAYROLL PROCESSING</div><h2>Proses Penggajian</h2><p>Buat periode, hitung gaji, lakukan pemeriksaan dan persetujuan, lalu catat pembayaran.</p></div>
    <a class="button button-outline button-small" href="<?= e(url('salary_components.php')) ?>">Kelola Komponen Gaji →</a>
</div>

<div class="structure-grid">
    <section class="panel structure-form-panel">
        <div class="panel-heading"><div><h3>Buat periode penggajian</h3><p>Sistem membuat rentang tanggal satu bulan kalender.</p></div><span class="panel-label">NEW PAYROLL PERIOD</span></div>
        <?php if ($canCreate): ?>
        <form method="post" action="<?= e(url('payroll.php')) ?>" class="compact-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="form-grid">
                <label class="form-field"><span>Bulan <b>*</b></span><select name="period_month" required><?php for ($m=1; $m<=12; $m++): ?><option value="<?= $m ?>" <?= $m === $currentMonth ? 'selected' : '' ?>><?= e(indonesian_month_name($m)) ?></option><?php endfor; ?></select></label>
                <label class="form-field"><span>Tahun <b>*</b></span><input type="number" name="period_year" min="2020" max="2100" value="<?= $currentYear ?>" required></label>
            </div>
            <div class="compact-form-actions"><button class="button button-primary button-small" type="submit">＋ Buat Periode</button></div>
        </form>
        <?php else: ?><div class="empty-inline">Akun Finance dapat meninjau, menyetujui, dan mencatat pembayaran. Pembuatan dan perhitungan periode dilakukan oleh HR atau Super Administrator.</div><?php endif; ?>
    </section>
    <section class="panel payroll-info-panel">
        <div class="panel-heading"><div><h3>Alur penggajian</h3><p>Setiap periode melewati tahapan berikut.</p></div><span class="panel-label">CONTROL FLOW</span></div>
        <div class="workflow-list"><div class="workflow-step"><span>1</span><div><strong>Draft dan perhitungan</strong><small>HR menyiapkan komponen dan menghitung gaji karyawan.</small></div></div><div class="workflow-step"><span>2</span><div><strong>Pemeriksaan dan persetujuan</strong><small>Finance memeriksa hasil. Periode yang disetujui tidak bisa dihitung ulang.</small></div></div><div class="workflow-step"><span>3</span><div><strong>Pencatatan pembayaran</strong><small>Catat pembayaran setiap karyawan dan metode transfer atau tunai.</small></div></div></div>
    </section>
</div>

<section class="panel table-panel">
    <div class="panel-heading"><div><h3>Riwayat periode penggajian</h3><p><?= count($periods) ?> periode tersimpan. Pilih periode untuk melihat rincian dan melanjutkan proses.</p></div><span class="panel-label">PAYROLL PERIODS</span></div>
    <?php if (!$periods): ?><div class="empty-state table-empty"><span class="empty-icon">▤</span><strong>Belum ada periode penggajian</strong><p>Buat periode pertama menggunakan formulir di atas.</p></div><?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>PERIODE</th><th>RENTANG TANGGAL</th><th>JUMLAH KARYAWAN</th><th>TOTAL GAJI BERSIH</th><th>PEMBAYARAN</th><th>STATUS</th><th class="text-right">AKSI</th></tr></thead><tbody>
    <?php foreach ($periods as $period): ?>
        <tr><td><strong class="table-primary-text"><?= e(payroll_period_label($period)) ?></strong><small class="table-subtext">Dibuat oleh <?= e($period['creator_name'] ?: 'Pengguna') ?></small></td>
        <td><?= e(date('d/m/Y', strtotime($period['start_date']))) ?> – <?= e(date('d/m/Y', strtotime($period['end_date']))) ?></td>
        <td><?= number_format((int) $period['payroll_count']) ?> karyawan</td>
        <td><strong class="salary-text"><?= e(format_rupiah($period['total_net'])) ?></strong></td>
        <td><?= number_format((int) $period['paid_count']) ?> / <?= number_format((int) $period['payroll_count']) ?> dibayar</td>
        <td><span class="status-pill status-<?= e($period['status']) ?>"><?= e(payroll_status_text($period['status'])) ?></span></td>
        <td class="text-right"><a class="action-button" href="<?= e(url('payroll_process.php?id=' . (int) $period['id'])) ?>">Buka Periode →</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
