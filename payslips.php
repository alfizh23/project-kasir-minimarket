<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/payroll_helpers.php';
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
$search = trim((string) ($_GET['q'] ?? ''));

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
if ($search !== '') {
    $where[] = '(e.full_name LIKE :search_name OR e.employee_code LIKE :search_code)';
    $params['search_name'] = '%' . $search . '%';
    $params['search_code'] = '%' . $search . '%';
}
$sql = 'SELECT p.id AS payroll_id, p.status AS payroll_status, p.net_salary, p.gross_salary,
               p.payment_date, pp.period_month, pp.period_year,
               e.employee_code, e.full_name, d.department_name, pos.position_name
        FROM payrolls p
        JOIN payroll_periods pp ON pp.id=p.period_id
        JOIN employees e ON e.id=p.employee_id
        LEFT JOIN departments d ON d.id=e.department_id
        LEFT JOIN positions pos ON pos.id=e.position_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY pp.period_year DESC, pp.period_month DESC, e.full_name ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$departments = $pdo->query('SELECT id, department_name FROM departments ORDER BY department_name')->fetchAll();

$pageTitle = 'Slip Gaji';
$activeMenu = 'payslips';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">PAYROLL DOCUMENTS</div><h2>Slip Gaji Karyawan</h2><p>Pilih hasil penggajian yang sudah disetujui untuk melihat, mencetak, atau menyimpannya sebagai PDF.</p></div>
    <a class="button button-outline button-small" href="<?= e(url('reports.php')) ?>">Lihat laporan →</a>
</div>

<section class="panel table-panel">
    <div class="panel-heading"><div><h3>Daftar slip gaji</h3><p><?= number_format(count($rows)) ?> data ditemukan. Slip hanya tersedia setelah payroll disetujui.</p></div><span class="panel-label">PAYSLIP REGISTER</span></div>
    <form class="filter-form" method="get" action="<?= e(url('payslips.php')) ?>">
        <input class="search-box" type="search" name="q" value="<?= e($search) ?>" placeholder="Cari nama atau ID karyawan..." aria-label="Cari karyawan">
        <select name="year" aria-label="Tahun"><option value="all" <?= $selectedYear === 'all' ? 'selected' : '' ?>>Semua tahun</option><?php foreach ($yearOptions as $year): ?><option value="<?= (int) $year ?>" <?= (string) $selectedYear === (string) $year ? 'selected' : '' ?>><?= (int) $year ?></option><?php endforeach; ?></select>
        <select name="month" aria-label="Bulan"><option value="0">Semua bulan</option><?php for ($month = 1; $month <= 12; $month++): ?><option value="<?= $month ?>" <?= $selectedMonth === $month ? 'selected' : '' ?>><?= e(indonesian_month_name($month)) ?></option><?php endfor; ?></select>
        <select name="department_id" aria-label="Divisi"><option value="0">Semua divisi</option><?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>" <?= $departmentId === (int) $department['id'] ? 'selected' : '' ?>><?= e($department['department_name']) ?></option><?php endforeach; ?></select>
        <button class="button button-primary button-small" type="submit">Terapkan</button>
        <a class="button button-outline button-small" href="<?= e(url('payslips.php')) ?>">Reset</a>
    </form>
    <?php if (!$rows): ?>
        <div class="empty-state table-empty"><span class="empty-icon">▱</span><strong>Belum ada slip gaji untuk filter ini</strong><p>Slip akan tersedia setelah proses penggajian disetujui. Periksa menu Proses Penggajian.</p><a class="button button-outline button-small" href="<?= e(url('payroll.php')) ?>">Buka Proses Penggajian</a></div>
    <?php else: ?>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>PERIODE</th><th>KARYAWAN</th><th>DIVISI / JABATAN</th><th>GAJI KOTOR</th><th>GAJI BERSIH</th><th>STATUS</th><th class="text-right">AKSI</th></tr></thead><tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><strong class="table-primary-text"><?= e(indonesian_month_name((int) $row['period_month']) . ' ' . (int) $row['period_year']) ?></strong></td>
                <td><strong class="table-primary-text"><?= e($row['full_name']) ?></strong><small class="table-subtext"><?= e($row['employee_code']) ?></small></td>
                <td><?= e($row['department_name'] ?: 'Belum diatur') ?><small class="table-subtext"><?= e($row['position_name'] ?: '—') ?></small></td>
                <td><?= e(format_rupiah($row['gross_salary'])) ?></td>
                <td><strong class="salary-text"><?= e(format_rupiah($row['net_salary'])) ?></strong></td>
                <td><span class="status-pill <?= $row['payroll_status'] === 'paid' ? 'status-approved' : 'status-pending' ?>"><?= $row['payroll_status'] === 'paid' ? 'Sudah dibayar' : 'Menunggu pembayaran' ?></span></td>
                <td class="text-right"><a class="action-button" href="<?= e(url('payslip.php?id=' . (int) $row['payroll_id'])) ?>">Lihat slip →</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
