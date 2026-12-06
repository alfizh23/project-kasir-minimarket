<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/payroll_helpers.php';
require_login();
require_roles(['super_admin', 'hr', 'finance']);

$pdo = db();
$payrollId = max(0, (int) ($_GET['id'] ?? 0));
$statement = $pdo->prepare(
    "SELECT p.*, pp.period_month, pp.period_year, pp.start_date, pp.end_date, pp.status AS period_status,
            e.employee_code, e.full_name, e.email, e.phone, e.join_date,
            d.department_name, pos.position_name,
            u.full_name AS approver_name
     FROM payrolls p
     JOIN payroll_periods pp ON pp.id=p.period_id
     JOIN employees e ON e.id=p.employee_id
     LEFT JOIN departments d ON d.id=e.department_id
     LEFT JOIN positions pos ON pos.id=e.position_id
     LEFT JOIN users u ON u.id=pp.approved_by
     WHERE p.id=:id
       AND p.status IN ('approved','paid')
       AND pp.status IN ('approved','paid','closed')
     LIMIT 1"
);
$statement->execute(['id' => $payrollId]);
$payroll = $statement->fetch();
if (!$payroll) {
    http_response_code(404);
    exit('Slip gaji tidak ditemukan atau belum disetujui.');
}

$detailsStatement = $pdo->prepare('SELECT component_name_snapshot, component_type, amount, notes FROM payroll_details WHERE payroll_id=:id ORDER BY FIELD(component_type, "earning", "deduction"), id');
$detailsStatement->execute(['id' => $payrollId]);
$details = $detailsStatement->fetchAll();
$earnings = array_values(array_filter($details, static fn($item) => $item['component_type'] === 'earning'));
$deductions = array_values(array_filter($details, static fn($item) => $item['component_type'] === 'deduction'));

$company = $pdo->query('SELECT company_name, company_address, company_phone, company_email FROM company_settings WHERE id=1 LIMIT 1')->fetch() ?: [];
$paymentStatement = $pdo->prepare('SELECT amount_paid, payment_date, payment_method, payment_reference, recorded_at FROM payroll_payment_logs WHERE payroll_id=:id ORDER BY id DESC LIMIT 1');
$paymentStatement->execute(['id' => $payrollId]);
$payment = $paymentStatement->fetch() ?: null;
$paymentMethodLabels = ['bank_transfer' => 'Transfer bank', 'cash' => 'Tunai', 'other' => 'Lainnya'];

$pageTitle = 'Slip Gaji';
$activeMenu = 'payslips';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro no-print">
    <div><div class="eyebrow">SALARY STATEMENT</div><h2>Slip Gaji</h2><p>Dokumen penghasilan resmi berdasarkan snapshot hasil payroll yang disetujui.</p></div>
    <div class="slip-toolbar"><a class="button button-outline button-small" href="<?= e(url('payslips.php')) ?>">← Kembali</a><button class="button button-primary button-small" type="button" onclick="window.print()">Cetak / Simpan PDF</button></div>
</div>

<article class="payslip-paper">
    <header class="payslip-header">
        <div class="payslip-brand-mark">P</div>
        <div class="payslip-company">
            <h2><?= e($company['company_name'] ?? 'Nama Perusahaan Anda') ?></h2>
            <?php if (!empty($company['company_address'])): ?><p><?= nl2br(e($company['company_address'])) ?></p><?php endif; ?>
            <p><?= e($company['company_phone'] ?? '') ?><?= !empty($company['company_phone']) && !empty($company['company_email']) ? ' · ' : '' ?><?= e($company['company_email'] ?? '') ?></p>
        </div>
        <div class="payslip-document-label"><strong>SLIP GAJI</strong><span><?= e(indonesian_month_name((int) $payroll['period_month']) . ' ' . (int) $payroll['period_year']) ?></span></div>
    </header>

    <div class="payslip-divider"></div>
    <section class="payslip-employee-grid">
        <div><span>Nama karyawan</span><strong><?= e($payroll['full_name']) ?></strong></div>
        <div><span>ID karyawan</span><strong><?= e($payroll['employee_code']) ?></strong></div>
        <div><span>Divisi</span><strong><?= e($payroll['department_name'] ?: '—') ?></strong></div>
        <div><span>Jabatan</span><strong><?= e($payroll['position_name'] ?: '—') ?></strong></div>
        <div><span>Periode kerja</span><strong><?= e(date('d/m/Y', strtotime($payroll['start_date'])) . ' – ' . date('d/m/Y', strtotime($payroll['end_date']))) ?></strong></div>
        <div><span>Status payroll</span><strong><?= $payroll['status'] === 'paid' ? 'Sudah dibayar' : 'Disetujui — belum dibayar' ?></strong></div>
    </section>

    <div class="payslip-columns">
        <section class="payslip-detail-section">
            <h3>Pendapatan</h3>
            <?php if (!$earnings): ?><p class="payslip-empty">Tidak ada rincian pendapatan.</p><?php else: ?>
                <?php foreach ($earnings as $item): ?><div class="payslip-line"><span><?= e($item['component_name_snapshot']) ?></span><strong><?= e(format_rupiah($item['amount'])) ?></strong></div><?php endforeach; ?>
            <?php endif; ?>
            <div class="payslip-subtotal"><span>Total pendapatan kotor</span><strong><?= e(format_rupiah($payroll['gross_salary'])) ?></strong></div>
        </section>
        <section class="payslip-detail-section">
            <h3>Potongan</h3>
            <?php if (!$deductions): ?><p class="payslip-empty">Tidak ada potongan.</p><?php else: ?>
                <?php foreach ($deductions as $item): ?><div class="payslip-line"><span><?= e($item['component_name_snapshot']) ?></span><strong><?= e(format_rupiah($item['amount'])) ?></strong></div><?php endforeach; ?>
            <?php endif; ?>
            <div class="payslip-subtotal"><span>Total potongan</span><strong><?= e(format_rupiah($payroll['total_deductions'])) ?></strong></div>
        </section>
    </div>

    <section class="payslip-net-box"><div><span>GAJI BERSIH DITERIMA</span><small>Total pendapatan dikurangi seluruh potongan</small></div><strong><?= e(format_rupiah($payroll['net_salary'])) ?></strong></section>

    <section class="payslip-payment-info">
        <h3>Informasi pembayaran</h3>
        <?php if ($payroll['status'] === 'paid' && $payment): ?>
            <div><span>Tanggal pembayaran</span><strong><?= e(date('d F Y', strtotime($payment['payment_date']))) ?></strong></div>
            <div><span>Metode</span><strong><?= e($paymentMethodLabels[$payment['payment_method']] ?? $payment['payment_method']) ?></strong></div>
            <div><span>Referensi transaksi</span><strong><?= e($payment['payment_reference'] ?: '—') ?></strong></div>
        <?php else: ?>
            <div class="payslip-unpaid-note">Payroll telah disetujui, tetapi pembayaran belum dicatat oleh Finance.</div>
        <?php endif; ?>
    </section>

    <footer class="payslip-footer">
        <p>Dokumen ini dibuat dari data Payroll Management System. Simpan sebagai arsip pribadi karyawan.</p>
        <div><span>Disetujui oleh</span><strong><?= e($payroll['approver_name'] ?: 'Finance / Administrator') ?></strong></div>
    </footer>
</article>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
