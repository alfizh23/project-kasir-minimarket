<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/payroll_helpers.php';
require_login();
require_roles(['super_admin', 'hr']);

$pdo = db();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        exit('Token keamanan tidak valid. Muat ulang halaman dan coba kembali.');
    }

    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'create') {
            $employeeId = max(0, (int) ($_POST['employee_id'] ?? 0));
            $loanDate = (string) ($_POST['loan_date'] ?? '');
            $loanAmountRaw = trim((string) ($_POST['loan_amount'] ?? ''));
            $monthlyRaw = trim((string) ($_POST['monthly_deduction'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            if ($employeeId < 1) throw new RuntimeException('Pilih karyawan terlebih dahulu.');
            if (!valid_date_or_null($loanDate) || $loanDate === '') throw new RuntimeException('Tanggal kasbon tidak valid.');
            if (!is_numeric($loanAmountRaw) || (float) $loanAmountRaw <= 0) throw new RuntimeException('Nominal kasbon harus lebih besar dari nol.');
            if (!is_numeric($monthlyRaw) || (float) $monthlyRaw <= 0) throw new RuntimeException('Potongan bulanan harus lebih besar dari nol.');
            if ((float) $monthlyRaw > (float) $loanAmountRaw) throw new RuntimeException('Potongan bulanan tidak boleh melebihi nominal kasbon.');
            if (text_length($notes) > 2000) throw new RuntimeException('Catatan maksimal 2.000 karakter.');

            $employeeCheck = $pdo->prepare("SELECT id FROM employees WHERE id=:id AND employment_status='active' AND employment_type='monthly' LIMIT 1");
            $employeeCheck->execute(['id' => $employeeId]);
            if (!$employeeCheck->fetchColumn()) throw new RuntimeException('Karyawan tidak aktif atau bukan karyawan bulanan.');

            $amount = round((float) $loanAmountRaw, 2);
            $monthly = round((float) $monthlyRaw, 2);
            $insert = $pdo->prepare('INSERT INTO loans (employee_id, loan_date, loan_amount, remaining_amount, monthly_deduction, status, notes, created_by) VALUES (:employee_id, :loan_date, :loan_amount, :remaining_amount, :monthly_deduction, "active", :notes, :created_by)');
            $insert->execute(['employee_id' => $employeeId, 'loan_date' => $loanDate, 'loan_amount' => $amount, 'remaining_amount' => $amount, 'monthly_deduction' => $monthly, 'notes' => $notes !== '' ? $notes : null, 'created_by' => (int) $user['id']]);
            log_activity($pdo, (int) $user['id'], 'loan_created', 'Mencatat kasbon karyawan ID ' . $employeeId . ' sebesar ' . format_rupiah($amount));
            set_flash('success', 'Kasbon berhasil dicatat. Potongan akan dimasukkan saat payroll dihitung.');
            redirect('loans.php');
        }

        if ($action === 'cancel') {
            $loanId = max(0, (int) ($_POST['loan_id'] ?? 0));
            $pdo->beginTransaction();
            $loanStatement = $pdo->prepare('SELECT * FROM loans WHERE id=:id FOR UPDATE');
            $loanStatement->execute(['id' => $loanId]);
            $loan = $loanStatement->fetch();
            if (!$loan || $loan['status'] !== 'active') throw new RuntimeException('Kasbon tidak ditemukan atau tidak lagi aktif.');
            $deducted = $pdo->prepare('SELECT COUNT(*) FROM payroll_loan_deductions WHERE loan_id=:id');
            $deducted->execute(['id' => $loanId]);
            if ((int) $deducted->fetchColumn() > 0 || (float) $loan['remaining_amount'] < (float) $loan['loan_amount']) {
                throw new RuntimeException('Kasbon yang sudah pernah dipotong tidak dapat dibatalkan dari menu ini.');
            }
            $update = $pdo->prepare("UPDATE loans SET status='cancelled' WHERE id=:id");
            $update->execute(['id' => $loanId]);
            $pdo->commit();
            log_activity($pdo, (int) $user['id'], 'loan_cancelled', 'Membatalkan kasbon ID ' . $loanId);
            set_flash('success', 'Kasbon berhasil dibatalkan.');
            redirect('loans.php');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $exception instanceof PDOException ? 'Kasbon tidak dapat disimpan. Periksa kembali data karyawan dan nominal.' : $exception->getMessage());
        redirect('loans.php');
    }
}

$employees = $pdo->query("SELECT id, employee_code, full_name FROM employees WHERE employment_status='active' AND employment_type='monthly' ORDER BY full_name")->fetchAll();
$loans = $pdo->query(
    'SELECT l.*, e.employee_code, e.full_name,
            (SELECT COALESCE(SUM(pld.amount),0) FROM payroll_loan_deductions pld WHERE pld.loan_id=l.id AND pld.applied_at IS NOT NULL) AS total_deducted,
            (SELECT COUNT(*) FROM payroll_loan_deductions pld WHERE pld.loan_id=l.id AND pld.applied_at IS NOT NULL) AS installment_count
     FROM loans l JOIN employees e ON e.id=l.employee_id
     ORDER BY FIELD(l.status, "active", "paid", "cancelled"), l.loan_date DESC, l.id DESC'
)->fetchAll();
$activeLoanTotal = 0.0;
$activeRemaining = 0.0;
foreach ($loans as $loan) {
    if ($loan['status'] === 'active') {
        $activeLoanTotal += (float) $loan['loan_amount'];
        $activeRemaining += (float) $loan['remaining_amount'];
    }
}

$pageTitle = 'Kasbon Karyawan';
$activeMenu = 'loans';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">PENGELOLAAN PINJAMAN</div><h2>Kasbon Karyawan</h2><p>Catat pinjaman karyawan dan cicilan bulanan yang akan dipotong saat penggajian.</p></div>
    <a class="button button-outline button-small" href="<?= e(url('payroll.php')) ?>">Buka Proses Penggajian →</a>
</div>

<div class="stats-grid payroll-stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Total pinjaman aktif</span><span class="stat-icon maroon-icon">◈</span></div><strong class="stat-value stat-currency"><?= e(format_rupiah($activeLoanTotal)) ?></strong><div class="stat-foot"><span class="stat-neutral">Nilai awal seluruh kasbon aktif</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Sisa pinjaman aktif</span><span class="stat-icon gold-icon">−</span></div><strong class="stat-value stat-currency"><?= e(format_rupiah($activeRemaining)) ?></strong><div class="stat-foot"><span class="stat-neutral">Belum dipotong dari pembayaran</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Kasbon tercatat</span><span class="stat-icon navy-icon">▤</span></div><strong class="stat-value"><?= number_format(count($loans)) ?></strong><div class="stat-foot"><span class="stat-neutral">Termasuk lunas dan dibatalkan</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Karyawan dapat dipilih</span><span class="stat-icon green-icon">♙</span></div><strong class="stat-value"><?= number_format(count($employees)) ?></strong><div class="stat-foot"><span class="stat-neutral">Karyawan bulanan aktif</span></div></article>
</div>

<div class="structure-grid">
    <section class="panel structure-form-panel">
        <div class="panel-heading"><div><h3>Catat kasbon baru</h3><p>Nominal cicilan akan dimasukkan ke perhitungan payroll.</p></div><span class="panel-label">NEW LOAN</span></div>
        <?php if (!$employees): ?><div class="empty-inline">Belum ada karyawan bulanan aktif. Tambahkan karyawan terlebih dahulu.</div><?php else: ?>
        <form method="post" action="<?= e(url('loans.php')) ?>" class="compact-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create">
            <label class="form-field"><span>Karyawan <b>*</b></span><select name="employee_id" required><option value="">Pilih karyawan</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>"><?= e($employee['employee_code'] . ' — ' . $employee['full_name']) ?></option><?php endforeach; ?></select></label>
            <div class="form-grid"><label class="form-field"><span>Tanggal kasbon <b>*</b></span><input type="date" name="loan_date" value="<?= e(date('Y-m-d')) ?>" required></label><label class="form-field"><span>Nominal kasbon (Rp) <b>*</b></span><input type="number" name="loan_amount" min="1" step="1000" required placeholder="Contoh: 2000000"></label><label class="form-field form-field-wide"><span>Potongan per bulan (Rp) <b>*</b></span><input type="number" name="monthly_deduction" min="1" step="1000" required placeholder="Contoh: 500000"></label></div>
            <label class="form-field"><span>Keterangan</span><textarea name="notes" rows="3" maxlength="2000" placeholder="Alasan atau kesepakatan kasbon..."></textarea></label>
            <div class="compact-form-actions"><button class="button button-primary button-small" type="submit">＋ Simpan Kasbon</button></div>
        </form><?php endif; ?>
    </section>
    <section class="panel payroll-info-panel">
        <div class="panel-heading"><div><h3>Bagaimana cicilan dipotong?</h3><p>Potongan kasbon mengikuti pembayaran payroll.</p></div><span class="panel-label">LOAN FLOW</span></div>
        <div class="workflow-list"><div class="workflow-step"><span>1</span><div><strong>Catat total pinjaman dan cicilan</strong><small>Sistem menyimpan nilai pokok dan sisa pinjaman.</small></div></div><div class="workflow-step"><span>2</span><div><strong>Masuk ke draft penggajian</strong><small>Cicilan yang belum dibayar akan muncul sebagai potongan kasbon.</small></div></div><div class="workflow-step"><span>3</span><div><strong>Sisa berkurang saat payroll dibayar</strong><small>Sistem tidak mengurangi saldo kasbon ketika baru dihitung atau disetujui.</small></div></div></div>
        <div class="security-note"><span>i</span><div>Jika satu payroll belum dibayar, cicilan tersebut dicadangkan agar tidak dihitung lagi pada periode lain. Jika payroll dibayar, barulah sisa kasbon berkurang.</div></div>
    </section>
</div>

<section class="panel table-panel">
    <div class="panel-heading"><div><h3>Daftar kasbon</h3><p>Riwayat pinjaman dan pembayaran cicilan karyawan.</p></div><span class="panel-label">LOAN REGISTER</span></div>
    <?php if (!$loans): ?><div class="empty-state table-empty"><span class="empty-icon">◈</span><strong>Belum ada kasbon</strong><p>Catat pinjaman karyawan melalui formulir di atas.</p></div><?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>KARYAWAN</th><th>TANGGAL</th><th>NILAI AWAL</th><th>POTONGAN / BULAN</th><th>SUDAH DIPOTONG</th><th>SISA</th><th>STATUS</th><th class="text-right">AKSI</th></tr></thead><tbody>
    <?php foreach ($loans as $loan): ?><tr>
        <td><strong class="table-primary-text"><?= e($loan['full_name']) ?></strong><small class="table-subtext"><?= e($loan['employee_code']) ?></small></td>
        <td><?= e(date('d/m/Y', strtotime($loan['loan_date']))) ?></td>
        <td><?= e(format_rupiah($loan['loan_amount'])) ?></td><td><?= e(format_rupiah($loan['monthly_deduction'])) ?></td>
        <td><?= e(format_rupiah($loan['total_deducted'])) ?><small class="table-subtext"><?= (int) $loan['installment_count'] ?> transaksi</small></td>
        <td><strong class="salary-text"><?= e(format_rupiah($loan['remaining_amount'])) ?></strong></td>
        <td><span class="status-pill <?= $loan['status'] === 'active' ? 'status-pending' : ($loan['status'] === 'paid' ? 'status-approved' : 'status-rejected') ?>"><?= $loan['status'] === 'active' ? 'Aktif' : ($loan['status'] === 'paid' ? 'Lunas' : 'Dibatalkan') ?></span></td>
        <td class="text-right"><?php if ($loan['status'] === 'active' && (float) $loan['remaining_amount'] === (float) $loan['loan_amount'] && (int) $loan['installment_count'] === 0): ?><form method="post" action="<?= e(url('loans.php')) ?>" onsubmit="return confirm('Batalkan kasbon yang belum pernah dipotong ini?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="loan_id" value="<?= (int) $loan['id'] ?>"><button class="action-button action-danger" type="submit">Batalkan</button></form><?php else: ?><span class="table-subtext">Riwayat</span><?php endif; ?></td>
    </tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
