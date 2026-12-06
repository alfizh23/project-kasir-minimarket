<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/payroll_helpers.php';
require_once __DIR__ . '/includes/report_helpers.php';
require_login();
require_roles(['super_admin', 'hr', 'finance']);

$pdo = db();
$yearOptions = $pdo->query('SELECT DISTINCT period_year FROM payroll_periods ORDER BY period_year DESC')->fetchAll(PDO::FETCH_COLUMN);
$yearOptions[] = (int) date('Y');
$yearOptions = array_values(array_unique(array_map('intval', $yearOptions)));
rsort($yearOptions);
$selectedYearRaw = (string) ($_GET['year'] ?? (string) date('Y'));
$selectedYear = $selectedYearRaw === 'all' ? 'all' : (int) $selectedYearRaw;
if ($selectedYear !== 'all' && ($selectedYear < 2020 || $selectedYear > 2100)) $selectedYear = (int) date('Y');
$selectedMonth = max(0, min(12, (int) ($_GET['month'] ?? 0)));
$departmentId = max(0, (int) ($_GET['department_id'] ?? 0));
$employeeId = max(0, (int) ($_GET['employee_id'] ?? 0));
$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'paid', 'approved'], true)) $statusFilter = 'all';

$where = ["pp.status IN ('approved','paid','closed')", "p.status IN ('approved','paid')"];
$params = [];
if ($selectedYear !== 'all' && $selectedYear >= 2020 && $selectedYear <= 2100) {
    $where[] = 'pp.period_year = :period_year';
    $params['period_year'] = $selectedYear;
}
if ($selectedMonth > 0) {
    $where[] = 'pp.period_month = :period_month';
    $params['period_month'] = $selectedMonth;
}
if ($departmentId > 0) {
    $where[] = 'e.department_id = :department_id';
    $params['department_id'] = $departmentId;
}
if ($employeeId > 0) {
    $where[] = 'e.id = :employee_id';
    $params['employee_id'] = $employeeId;
}
if ($statusFilter !== 'all') {
    $where[] = 'p.status = :payroll_status';
    $params['payroll_status'] = $statusFilter;
}
$whereSql = implode(' AND ', $where);

$sql = "SELECT p.id AS payroll_id, p.base_salary, p.gross_salary, p.total_deductions, p.net_salary,
               p.status AS payroll_status, p.payment_date, p.payment_method, p.payment_reference,
               pp.period_month, pp.period_year, e.id AS employee_id, e.employee_code, e.full_name,
               d.department_name, pos.position_name
        FROM payrolls p
        JOIN payroll_periods pp ON pp.id=p.period_id
        JOIN employees e ON e.id=p.employee_id
        LEFT JOIN departments d ON d.id=e.department_id
        LEFT JOIN positions pos ON pos.id=e.position_id
        WHERE {$whereSql}
        ORDER BY pp.period_year DESC, pp.period_month DESC, d.department_name, e.full_name";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$summary = ['employees' => count($rows), 'gross' => 0.0, 'deductions' => 0.0, 'net' => 0.0, 'paid' => 0.0, 'outstanding' => 0.0];
$departmentSummary = [];
foreach ($rows as $row) {
    $summary['gross'] += (float) $row['gross_salary'];
    $summary['deductions'] += (float) $row['total_deductions'];
    $summary['net'] += (float) $row['net_salary'];
    if ($row['payroll_status'] === 'paid') $summary['paid'] += (float) $row['net_salary'];
    else $summary['outstanding'] += (float) $row['net_salary'];
    $departmentName = $row['department_name'] ?: 'Belum diatur';
    if (!isset($departmentSummary[$departmentName])) $departmentSummary[$departmentName] = ['count' => 0, 'gross' => 0.0, 'deductions' => 0.0, 'net' => 0.0, 'paid' => 0.0];
    $departmentSummary[$departmentName]['count']++;
    $departmentSummary[$departmentName]['gross'] += (float) $row['gross_salary'];
    $departmentSummary[$departmentName]['deductions'] += (float) $row['total_deductions'];
    $departmentSummary[$departmentName]['net'] += (float) $row['net_salary'];
    if ($row['payroll_status'] === 'paid') $departmentSummary[$departmentName]['paid'] += (float) $row['net_salary'];
}
ksort($departmentSummary, SORT_NATURAL | SORT_FLAG_CASE);

if (($_GET['export'] ?? '') === 'csv') {
    $csvRows = [];
    foreach ($rows as $row) {
        $csvRows[] = [
            indonesian_month_name((int) $row['period_month']) . ' ' . (int) $row['period_year'],
            report_csv_safe($row['employee_code']),
            report_csv_safe($row['full_name']),
            report_csv_safe($row['department_name'] ?: 'Belum diatur'),
            report_csv_safe($row['position_name'] ?: 'Belum diatur'),
            (float) $row['base_salary'], (float) $row['gross_salary'], (float) $row['total_deductions'], (float) $row['net_salary'],
            $row['payroll_status'] === 'paid' ? 'Sudah dibayar' : 'Menunggu pembayaran',
            $row['payment_date'] ?: '', report_csv_safe($row['payment_method'] ?: ''), report_csv_safe($row['payment_reference'] ?: ''),
        ];
    }
    report_send_csv('laporan-penggajian.csv', ['Periode', 'ID Karyawan', 'Nama Karyawan', 'Divisi', 'Jabatan', 'Gaji Pokok', 'Pendapatan Kotor', 'Total Potongan', 'Gaji Bersih', 'Status', 'Tanggal Bayar', 'Metode', 'Referensi'], $csvRows);
}

$departments = $pdo->query('SELECT id, department_name FROM departments ORDER BY department_name')->fetchAll();
$employees = $pdo->query('SELECT id, employee_code, full_name FROM employees ORDER BY full_name')->fetchAll();
$queryForCsv = $_GET;
$queryForCsv['export'] = 'csv';
$csvUrl = url('reports.php?' . http_build_query($queryForCsv));
$periodDescription = ($selectedYear === 'all' ? 'Semua tahun' : (string) $selectedYear) . ($selectedMonth > 0 ? ' · ' . indonesian_month_name($selectedMonth) : ' · Semua bulan');

$pageTitle = 'Laporan Penggajian';
$activeMenu = 'reports';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro no-print">
    <div><div class="eyebrow">PAYROLL ANALYTICS</div><h2>Laporan Penggajian</h2><p>Ringkasan nominal penggajian berdasarkan periode, divisi, karyawan, dan status pembayaran.</p></div>
    <div class="slip-toolbar"><a class="button button-outline button-small" href="<?= e($csvUrl) ?>">↓ Ekspor Excel (CSV)</a><button class="button button-primary button-small" type="button" onclick="window.print()">Cetak Laporan</button></div>
</div>

<section class="panel report-filter-panel no-print">
    <div class="panel-heading"><div><h3>Filter laporan</h3><p>Tentukan periode dan cakupan data yang ingin ditampilkan.</p></div><span class="panel-label">REPORT FILTER</span></div>
    <form class="filter-form report-filter-form" method="get" action="<?= e(url('reports.php')) ?>">
        <select name="year" aria-label="Tahun"><option value="all" <?= $selectedYear === 'all' ? 'selected' : '' ?>>Semua tahun</option><?php foreach ($yearOptions as $year): ?><option value="<?= (int) $year ?>" <?= (string) $selectedYear === (string) $year ? 'selected' : '' ?>><?= (int) $year ?></option><?php endforeach; ?></select>
        <select name="month" aria-label="Bulan"><option value="0">Semua bulan</option><?php for ($month = 1; $month <= 12; $month++): ?><option value="<?= $month ?>" <?= $selectedMonth === $month ? 'selected' : '' ?>><?= e(indonesian_month_name($month)) ?></option><?php endfor; ?></select>
        <select name="department_id" aria-label="Divisi"><option value="0">Semua divisi</option><?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>" <?= $departmentId === (int) $department['id'] ? 'selected' : '' ?>><?= e($department['department_name']) ?></option><?php endforeach; ?></select>
        <select name="employee_id" aria-label="Karyawan"><option value="0">Semua karyawan</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>" <?= $employeeId === (int) $employee['id'] ? 'selected' : '' ?>><?= e($employee['employee_code'] . ' — ' . $employee['full_name']) ?></option><?php endforeach; ?></select>
        <select name="status" aria-label="Status pembayaran"><option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Semua status</option><option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Sudah dibayar</option><option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Belum dibayar</option></select>
        <button class="button button-primary button-small" type="submit">Tampilkan</button>
        <a class="button button-outline button-small" href="<?= e(url('reports.php')) ?>">Reset</a>
    </form>
</section>

<div class="report-heading print-only"><h1>Laporan Penggajian</h1><p><?= e($periodDescription) ?> · Dicetak <?= e(format_indonesian_date('d F Y')) ?></p></div>
<div class="stats-grid report-stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Data payroll</span><span class="stat-icon navy-icon">▤</span></div><strong class="stat-value"><?= number_format($summary['employees']) ?></strong><div class="stat-foot"><span class="stat-neutral">Baris penggajian sesuai filter</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Total pendapatan kotor</span><span class="stat-icon green-icon">＋</span></div><strong class="stat-value stat-currency"><?= e(format_rupiah($summary['gross'])) ?></strong><div class="stat-foot"><span class="stat-neutral">Sebelum potongan</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Total potongan</span><span class="stat-icon gold-icon">−</span></div><strong class="stat-value stat-currency"><?= e(format_rupiah($summary['deductions'])) ?></strong><div class="stat-foot"><span class="stat-neutral">Pajak / iuran / kasbon dan lainnya</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Total gaji bersih</span><span class="stat-icon maroon-icon">◈</span></div><strong class="stat-value stat-currency"><?= e(format_rupiah($summary['net'])) ?></strong><div class="stat-foot"><span class="stat-neutral">Seluruh payroll yang terpilih</span></div></article>
</div>
<div class="report-payment-summary">
    <div><span>Total sudah dibayar</span><strong><?= e(format_rupiah($summary['paid'])) ?></strong></div>
    <div><span>Belum dibayar</span><strong><?= e(format_rupiah($summary['outstanding'])) ?></strong></div>
    <div><span>Cakupan laporan</span><strong><?= e($periodDescription) ?></strong></div>
</div>

<section class="panel table-panel report-section">
    <div class="panel-heading"><div><h3>Ringkasan per divisi</h3><p>Akumulasi gaji pada data yang sesuai filter laporan.</p></div><span class="panel-label">BY DEPARTMENT</span></div>
    <?php if (!$departmentSummary): ?><div class="empty-inline">Belum ada data payroll yang disetujui untuk filter ini.</div><?php else: ?>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>DIVISI</th><th>JUMLAH PAYROLL</th><th>PENDAPATAN KOTOR</th><th>POTONGAN</th><th>GAJI BERSIH</th><th>SUDAH DIBAYAR</th></tr></thead><tbody>
        <?php foreach ($departmentSummary as $name => $item): ?><tr><td><strong class="table-primary-text"><?= e($name) ?></strong></td><td><?= number_format($item['count']) ?></td><td><?= e(format_rupiah($item['gross'])) ?></td><td><?= e(format_rupiah($item['deductions'])) ?></td><td><strong class="salary-text"><?= e(format_rupiah($item['net'])) ?></strong></td><td><?= e(format_rupiah($item['paid'])) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>

<section class="panel table-panel report-section">
    <div class="panel-heading"><div><h3>Rincian penggajian</h3><p><?= number_format(count($rows)) ?> baris data · <?= e($periodDescription) ?></p></div><span class="panel-label">PAYROLL DETAIL</span></div>
    <?php if (!$rows): ?><div class="empty-state table-empty"><span class="empty-icon">▥</span><strong>Belum ada data laporan</strong><p>Pastikan periode penggajian sudah disetujui.</p></div><?php else: ?>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>PERIODE</th><th>KARYAWAN</th><th>DIVISI</th><th>GAJI POKOK</th><th>KOTOR</th><th>POTONGAN</th><th>BERSIH</th><th>STATUS</th><th class="no-print">SLIP</th></tr></thead><tbody>
        <?php foreach ($rows as $row): ?><tr>
            <td><?= e(indonesian_month_name((int) $row['period_month']) . ' ' . (int) $row['period_year']) ?></td>
            <td><strong class="table-primary-text"><?= e($row['full_name']) ?></strong><small class="table-subtext"><?= e($row['employee_code']) ?></small></td>
            <td><?= e($row['department_name'] ?: '—') ?></td>
            <td><?= e(format_rupiah($row['base_salary'])) ?></td>
            <td><?= e(format_rupiah($row['gross_salary'])) ?></td>
            <td><?= e(format_rupiah($row['total_deductions'])) ?></td>
            <td><strong class="salary-text"><?= e(format_rupiah($row['net_salary'])) ?></strong></td>
            <td><span class="status-pill <?= $row['payroll_status'] === 'paid' ? 'status-approved' : 'status-pending' ?>"><?= $row['payroll_status'] === 'paid' ? 'Dibayar' : 'Belum dibayar' ?></span></td>
            <td class="no-print"><a class="action-button" href="<?= e(url('payslip.php?id=' . (int) $row['payroll_id'])) ?>">Slip →</a></td>
        </tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
