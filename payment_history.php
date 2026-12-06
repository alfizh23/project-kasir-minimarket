<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/payroll_helpers.php';
require_login();
require_roles(['super_admin', 'hr', 'finance']);

$pdo = db();
$fromDate = trim((string) ($_GET['from'] ?? ''));
$toDate = trim((string) ($_GET['to'] ?? ''));
$employeeId = max(0, (int) ($_GET['employee_id'] ?? 0));
$departmentId = max(0, (int) ($_GET['department_id'] ?? 0));
$method = (string) ($_GET['method'] ?? 'all');
if (!in_array($method, ['all', 'bank_transfer', 'cash', 'other'], true)) $method = 'all';
if (!valid_date_or_null($fromDate) || !valid_date_or_null($toDate) || ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate)) {
    $fromDate = '';
    $toDate = '';
    set_flash('warning', 'Rentang tanggal tidak valid; filter tanggal dikosongkan.');
}

$where = ['1=1'];
$params = [];
if ($fromDate !== '') { $where[] = 'pl.payment_date >= :from_date'; $params['from_date'] = $fromDate; }
if ($toDate !== '') { $where[] = 'pl.payment_date <= :to_date'; $params['to_date'] = $toDate; }
if ($employeeId > 0) { $where[] = 'e.id = :employee_id'; $params['employee_id'] = $employeeId; }
if ($departmentId > 0) { $where[] = 'e.department_id = :department_id'; $params['department_id'] = $departmentId; }
if ($method !== 'all') { $where[] = 'pl.payment_method = :payment_method'; $params['payment_method'] = $method; }
$sql = 'SELECT pl.id AS payment_log_id, pl.amount_paid, pl.payment_date, pl.payment_method, pl.payment_reference, pl.recorded_at,
               p.id AS payroll_id, pp.period_month, pp.period_year, e.employee_code, e.full_name,
               d.department_name, pos.position_name, u.full_name AS recorded_by_name
        FROM payroll_payment_logs pl
        JOIN payrolls p ON p.id=pl.payroll_id
        JOIN payroll_periods pp ON pp.id=p.period_id
        JOIN employees e ON e.id=p.employee_id
        LEFT JOIN departments d ON d.id=e.department_id
        LEFT JOIN positions pos ON pos.id=e.position_id
        LEFT JOIN users u ON u.id=pl.recorded_by
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY pl.payment_date DESC, pl.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();
$totalPaid = array_sum(array_map(static fn($row) => (float) $row['amount_paid'], $payments));
$employees = $pdo->query('SELECT id, employee_code, full_name FROM employees ORDER BY full_name')->fetchAll();
$departments = $pdo->query('SELECT id, department_name FROM departments ORDER BY department_name')->fetchAll();
$methodLabels = ['bank_transfer' => 'Transfer bank', 'cash' => 'Tunai', 'other' => 'Lainnya'];

$pageTitle = 'Riwayat Pembayaran';
$activeMenu = 'payment_history';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro no-print">
    <div><div class="eyebrow">PAYMENT REGISTER</div><h2>Riwayat Pembayaran</h2><p>Daftar pembayaran gaji yang sudah dicatat oleh Finance, termasuk metode dan referensi transaksi.</p></div>
    <a class="button button-outline button-small" href="<?= e(url('reports.php')) ?>">Buka laporan →</a>
</div>
<div class="stats-grid payment-history-stats">
    <article class="stat-card"><div class="stat-top"><span>Transaksi tercatat</span><span class="stat-icon navy-icon">▤</span></div><strong class="stat-value"><?= number_format(count($payments)) ?></strong><div class="stat-foot"><span class="stat-neutral">Sesuai filter yang dipilih</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Total pembayaran</span><span class="stat-icon green-icon">◈</span></div><strong class="stat-value stat-currency"><?= e(format_rupiah($totalPaid)) ?></strong><div class="stat-foot"><span class="stat-neutral">Berdasarkan nilai saat dibayar</span></div></article>
</div>
<section class="panel table-panel">
    <div class="panel-heading"><div><h3>Filter riwayat</h3><p>Filter berdasarkan tanggal transaksi, karyawan, divisi, atau metode.</p></div><span class="panel-label">PAYMENT FILTER</span></div>
    <form class="filter-form payment-filter-form" method="get" action="<?= e(url('payment_history.php')) ?>">
        <label class="filter-date-field">Dari tanggal<input type="date" name="from" value="<?= e($fromDate) ?>"></label>
        <label class="filter-date-field">Sampai tanggal<input type="date" name="to" value="<?= e($toDate) ?>"></label>
        <select name="employee_id"><option value="0">Semua karyawan</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>" <?= $employeeId === (int) $employee['id'] ? 'selected' : '' ?>><?= e($employee['employee_code'] . ' — ' . $employee['full_name']) ?></option><?php endforeach; ?></select>
        <select name="department_id"><option value="0">Semua divisi</option><?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>" <?= $departmentId === (int) $department['id'] ? 'selected' : '' ?>><?= e($department['department_name']) ?></option><?php endforeach; ?></select>
        <select name="method"><option value="all">Semua metode</option><option value="bank_transfer" <?= $method === 'bank_transfer' ? 'selected' : '' ?>>Transfer bank</option><option value="cash" <?= $method === 'cash' ? 'selected' : '' ?>>Tunai</option><option value="other" <?= $method === 'other' ? 'selected' : '' ?>>Lainnya</option></select>
        <button class="button button-primary button-small" type="submit">Terapkan</button><a class="button button-outline button-small" href="<?= e(url('payment_history.php')) ?>">Reset</a>
    </form>
    <?php if (!$payments): ?><div class="empty-state table-empty"><span class="empty-icon">▤</span><strong>Belum ada pembayaran pada filter ini</strong><p>Riwayat akan muncul ketika pembayaran dicatat pada Proses Penggajian.</p></div><?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>TANGGAL BAYAR</th><th>KARYAWAN</th><th>PERIODE GAJI</th><th>METODE</th><th>REFERENSI</th><th>DICATAT OLEH</th><th>NOMINAL</th><th>SLIP</th></tr></thead><tbody>
    <?php foreach ($payments as $payment): ?><tr>
        <td><strong class="table-primary-text"><?= e(date('d/m/Y', strtotime($payment['payment_date']))) ?></strong></td>
        <td><strong class="table-primary-text"><?= e($payment['full_name']) ?></strong><small class="table-subtext"><?= e($payment['employee_code']) ?> · <?= e($payment['department_name'] ?: 'Tanpa divisi') ?></small></td>
        <td><?= e(indonesian_month_name((int) $payment['period_month']) . ' ' . (int) $payment['period_year']) ?></td>
        <td><?= e($methodLabels[$payment['payment_method']] ?? $payment['payment_method']) ?></td>
        <td><?= e($payment['payment_reference'] ?: '—') ?></td>
        <td><?= e($payment['recorded_by_name'] ?: 'Riwayat lama') ?></td>
        <td><strong class="salary-text"><?= e(format_rupiah($payment['amount_paid'])) ?></strong></td>
        <td><a class="action-button" href="<?= e(url('payslip.php?id=' . (int) $payment['payroll_id'])) ?>">Buka slip</a></td>
    </tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
