<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/payroll_helpers.php';
require_login();

$pdo = db();
$user = current_user();
$periodId = max(0, (int) ($_GET['id'] ?? $_POST['period_id'] ?? 0));
$periodStatement = $pdo->prepare('SELECT * FROM payroll_periods WHERE id=:id LIMIT 1');
$periodStatement->execute(['id' => $periodId]);
$period = $periodStatement->fetch();
if (!$period) {
    http_response_code(404);
    exit('Periode penggajian tidak ditemukan.');
}

$canEdit = payroll_can_edit();
$canReview = payroll_can_review();
$periodIsEditable = payroll_period_is_editable($period);

function invalidate_payroll_calculation(PDO $pdo, int $periodId): void
{
    $delete = $pdo->prepare("DELETE FROM payrolls WHERE period_id=:period_id AND status='draft'");
    $delete->execute(['period_id' => $periodId]);
    $update = $pdo->prepare("UPDATE payroll_periods SET status='draft' WHERE id=:id AND status='calculated'");
    $update->execute(['id' => $periodId]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        exit('Token keamanan tidak valid. Muat ulang halaman dan coba kembali.');
    }

    $action = (string) ($_POST['action'] ?? '');
    try {
        if (in_array($action, ['add_adjustment', 'delete_adjustment', 'calculate'], true) && !$canEdit) {
            http_response_code(403);
            exit('Hanya HR atau Super Administrator yang dapat menyiapkan dan menghitung payroll.');
        }
        if (in_array($action, ['review', 'approve', 'pay'], true) && !$canReview) {
            http_response_code(403);
            exit('Hanya Finance atau Super Administrator yang dapat memeriksa, menyetujui, atau mencatat pembayaran.');
        }

        if ($action === 'add_adjustment') {
            if (!payroll_period_is_editable($period)) throw new RuntimeException('Periode ini sudah dikunci dan tidak dapat diubah.');
            $employeeId = max(0, (int) ($_POST['employee_id'] ?? 0));
            $type = (string) ($_POST['component_type'] ?? 'earning');
            $name = trim((string) ($_POST['adjustment_name'] ?? ''));
            $amountRaw = trim((string) ($_POST['amount'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            if (!in_array($type, ['earning', 'deduction'], true)) throw new RuntimeException('Jenis penyesuaian tidak valid.');
            if ($name === '' || text_length($name) > 100) throw new RuntimeException('Nama penyesuaian wajib diisi dan maksimal 100 karakter.');
            if (!is_numeric($amountRaw) || (float) $amountRaw <= 0) throw new RuntimeException('Nominal penyesuaian harus lebih besar dari nol.');
            if (text_length($notes) > 255) throw new RuntimeException('Catatan maksimal 255 karakter.');
            $employeeCheck = $pdo->prepare("SELECT id FROM employees WHERE id=:id AND employment_status='active' AND employment_type='monthly' AND (join_date IS NULL OR join_date <= :end_date) LIMIT 1");
            $employeeCheck->execute(['id' => $employeeId, 'end_date' => $period['end_date']]);
            if (!$employeeCheck->fetchColumn()) throw new RuntimeException('Karyawan tidak aktif, bukan karyawan bulanan, atau belum masuk pada periode tersebut.');

            $insert = $pdo->prepare('INSERT INTO payroll_adjustments (period_id, employee_id, component_type, adjustment_name, amount, notes, created_by) VALUES (:period_id, :employee_id, :component_type, :adjustment_name, :amount, :notes, :created_by)');
            $insert->execute(['period_id' => $periodId, 'employee_id' => $employeeId, 'component_type' => $type, 'adjustment_name' => $name, 'amount' => round((float) $amountRaw, 2), 'notes' => $notes !== '' ? $notes : null, 'created_by' => (int) $user['id']]);
            invalidate_payroll_calculation($pdo, $periodId);
            log_activity($pdo, (int) $user['id'], 'payroll_adjustment_added', 'Menambahkan penyesuaian periode ' . payroll_period_label($period));
            set_flash('success', 'Penyesuaian satu kali berhasil ditambahkan. Hitung ulang periode untuk menerapkannya.');
            redirect('payroll_process.php?id=' . $periodId);
        }

        if ($action === 'delete_adjustment') {
            if (!payroll_period_is_editable($period)) throw new RuntimeException('Periode ini sudah dikunci dan tidak dapat diubah.');
            $adjustmentId = max(0, (int) ($_POST['adjustment_id'] ?? 0));
            $delete = $pdo->prepare('DELETE FROM payroll_adjustments WHERE id=:id AND period_id=:period_id');
            $delete->execute(['id' => $adjustmentId, 'period_id' => $periodId]);
            invalidate_payroll_calculation($pdo, $periodId);
            log_activity($pdo, (int) $user['id'], 'payroll_adjustment_deleted', 'Menghapus penyesuaian payroll periode ' . payroll_period_label($period));
            set_flash('success', 'Penyesuaian dihapus. Hitung ulang periode untuk memperbarui hasil.');
            redirect('payroll_process.php?id=' . $periodId);
        }

        if ($action === 'calculate') {
            $pdo->beginTransaction();
            $lockPeriod = $pdo->prepare('SELECT * FROM payroll_periods WHERE id=:id FOR UPDATE');
            $lockPeriod->execute(['id' => $periodId]);
            $lockedPeriod = $lockPeriod->fetch();
            if (!$lockedPeriod || !in_array($lockedPeriod['status'], ['draft', 'calculated'], true)) {
                throw new RuntimeException('Periode tidak lagi berada pada status Draft atau Sudah dihitung.');
            }
            $paidCheck = $pdo->prepare("SELECT COUNT(*) FROM payrolls WHERE period_id=:id AND status='paid'");
            $paidCheck->execute(['id' => $periodId]);
            if ((int) $paidCheck->fetchColumn() > 0) throw new RuntimeException('Periode yang sudah memiliki pembayaran tidak boleh dihitung ulang.');

            // Hitung ulang menghapus snapshot draft lama. Penyesuaian periode tetap dipertahankan.
            $deleteOld = $pdo->prepare("DELETE FROM payrolls WHERE period_id=:id AND status='draft'");
            $deleteOld->execute(['id' => $periodId]);

            $employeeStatement = $pdo->prepare(
                "SELECT e.id, e.employee_code, e.full_name, e.base_salary,
                    COALESCE((SELECT h.base_salary FROM employee_salary_histories h
                              WHERE h.employee_id=e.id AND h.effective_date <= :period_end
                              ORDER BY h.effective_date DESC, h.id DESC LIMIT 1), e.base_salary) AS period_base_salary
                 FROM employees e
                 WHERE e.employment_status='active' AND e.employment_type='monthly'
                   AND (e.join_date IS NULL OR e.join_date <= :period_end_2)
                 ORDER BY e.full_name"
            );
            $employeeStatement->execute(['period_end' => $lockedPeriod['end_date'], 'period_end_2' => $lockedPeriod['end_date']]);
            $employees = $employeeStatement->fetchAll();
            if (!$employees) throw new RuntimeException('Tidak ada karyawan bulanan aktif yang dapat dihitung. Periksa data karyawan terlebih dahulu.');

            $assignmentStatement = $pdo->prepare(
                'SELECT esc.employee_id, esc.amount_override, sc.id AS component_id, sc.component_name,
                        sc.component_type, sc.calculation_type, sc.default_amount
                 FROM employee_salary_components esc
                 JOIN salary_components sc ON sc.id=esc.component_id
                 WHERE esc.is_active=1 AND sc.is_active=1
                   AND esc.effective_from <= :period_start
                   AND (esc.effective_until IS NULL OR esc.effective_until >= :period_end)
                 ORDER BY sc.component_type, sc.component_name'
            );
            $assignmentStatement->execute(['period_start' => $lockedPeriod['start_date'], 'period_end' => $lockedPeriod['end_date']]);
            $assignmentMap = [];
            foreach ($assignmentStatement->fetchAll() as $assignment) $assignmentMap[(int) $assignment['employee_id']][] = $assignment;

            $adjustmentStatement = $pdo->prepare('SELECT * FROM payroll_adjustments WHERE period_id=:period_id ORDER BY id');
            $adjustmentStatement->execute(['period_id' => $periodId]);
            $adjustmentMap = [];
            foreach ($adjustmentStatement->fetchAll() as $adjustment) $adjustmentMap[(int) $adjustment['employee_id']][] = $adjustment;

            $attendanceStatement = $pdo->prepare(
                "SELECT employee_id,
                    SUM(attendance_status='present') AS present_count,
                    SUM(attendance_status='late') AS late_count,
                    SUM(attendance_status='sick') AS sick_count,
                    SUM(attendance_status='leave') AS leave_count,
                    SUM(attendance_status='absent') AS absent_count
                 FROM attendances WHERE attendance_date BETWEEN :start_date AND :end_date GROUP BY employee_id"
            );
            $attendanceStatement->execute(['start_date' => $lockedPeriod['start_date'], 'end_date' => $lockedPeriod['end_date']]);
            $attendanceMap = [];
            foreach ($attendanceStatement->fetchAll() as $row) $attendanceMap[(int) $row['employee_id']] = $row;

            $overtimeStatement = $pdo->prepare(
                "SELECT employee_id, COALESCE(SUM(approved_minutes),0) AS approved_minutes
                 FROM overtime_requests WHERE request_status='approved' AND overtime_date BETWEEN :start_date AND :end_date
                 GROUP BY employee_id"
            );
            $overtimeStatement->execute(['start_date' => $lockedPeriod['start_date'], 'end_date' => $lockedPeriod['end_date']]);
            $overtimeMap = [];
            foreach ($overtimeStatement->fetchAll() as $row) $overtimeMap[(int) $row['employee_id']] = (int) $row['approved_minutes'];

            // Cicilan yang sudah dipesan oleh payroll draft/calculated lain mengurangi saldo yang tersedia.
            $reservedStatement = $pdo->prepare(
                "SELECT pld.loan_id, COALESCE(SUM(pld.amount),0) AS reserved_amount
                 FROM payroll_loan_deductions pld
                 JOIN payrolls p ON p.id=pld.payroll_id
                 WHERE p.status <> 'paid' AND p.period_id <> :period_id
                 GROUP BY pld.loan_id"
            );
            $reservedStatement->execute(['period_id' => $periodId]);
            $reservedMap = [];
            foreach ($reservedStatement->fetchAll() as $row) $reservedMap[(int) $row['loan_id']] = (float) $row['reserved_amount'];

            $loansStatement = $pdo->query("SELECT * FROM loans WHERE status='active' AND remaining_amount > 0 ORDER BY employee_id, id");
            $loansMap = [];
            foreach ($loansStatement->fetchAll() as $loan) $loansMap[(int) $loan['employee_id']][] = $loan;

            $insertPayroll = $pdo->prepare('INSERT INTO payrolls (period_id, employee_id, base_salary, gross_salary, total_deductions, net_salary, status) VALUES (:period_id, :employee_id, :base_salary, :gross_salary, :total_deductions, :net_salary, "draft")');
            $insertDetail = $pdo->prepare('INSERT INTO payroll_details (payroll_id, component_id, component_name_snapshot, component_type, amount, notes) VALUES (:payroll_id, :component_id, :component_name, :component_type, :amount, :notes)');
            $insertLoanDeduction = $pdo->prepare('INSERT INTO payroll_loan_deductions (payroll_id, loan_id, amount) VALUES (:payroll_id, :loan_id, :amount)');
            $updatePayroll = $pdo->prepare('UPDATE payrolls SET gross_salary=:gross, total_deductions=:deductions, net_salary=:net WHERE id=:id');

            $payrollCount = 0;
            $periodGrossTotal = 0.0;
            $periodDeductionTotal = 0.0;
            $periodNetTotal = 0.0;
            foreach ($employees as $employee) {
                $employeeId = (int) $employee['id'];
                $baseSalary = round((float) $employee['period_base_salary'], 2);
                if ($baseSalary < 0) throw new RuntimeException('Gaji pokok tidak valid untuk ' . $employee['full_name'] . '.');
                $earnings = 0.0;
                $deductions = 0.0;
                $detailRows = [];
                $detailRows[] = ['component_id' => null, 'name' => 'Gaji Pokok', 'type' => 'earning', 'amount' => $baseSalary, 'notes' => 'Menggunakan riwayat gaji yang berlaku sampai akhir periode.'];

                foreach ($assignmentMap[$employeeId] ?? [] as $assignment) {
                    $configuredAmount = $assignment['amount_override'] !== null ? (float) $assignment['amount_override'] : (float) $assignment['default_amount'];
                    $value = payroll_component_amount($assignment['calculation_type'], $configuredAmount, $baseSalary);
                    if ($value <= 0) continue;
                    $detailRows[] = ['component_id' => (int) $assignment['component_id'], 'name' => $assignment['component_name'], 'type' => $assignment['component_type'], 'amount' => $value, 'notes' => 'Komponen karyawan sesuai masa berlaku.'];
                    if ($assignment['component_type'] === 'earning') $earnings += $value; else $deductions += $value;
                }

                foreach ($adjustmentMap[$employeeId] ?? [] as $adjustment) {
                    $value = round((float) $adjustment['amount'], 2);
                    $detailRows[] = ['component_id' => null, 'name' => $adjustment['adjustment_name'], 'type' => $adjustment['component_type'], 'amount' => $value, 'notes' => $adjustment['notes'] ?: 'Penyesuaian satu kali untuk periode ini.'];
                    if ($adjustment['component_type'] === 'earning') $earnings += $value; else $deductions += $value;
                }

                $loanRows = [];
                foreach ($loansMap[$employeeId] ?? [] as $loan) {
                    $available = max(0, round((float) $loan['remaining_amount'] - ($reservedMap[(int) $loan['id']] ?? 0), 2));
                    $installment = min((float) $loan['monthly_deduction'], $available);
                    $installment = round($installment, 2);
                    if ($installment <= 0) continue;
                    $loanRows[] = ['loan_id' => (int) $loan['id'], 'amount' => $installment];
                    $detailRows[] = ['component_id' => null, 'name' => 'Potongan Kasbon #' . (int) $loan['id'], 'type' => 'deduction', 'amount' => $installment, 'notes' => 'Cicilan kasbon; saldo berkurang saat pembayaran payroll dicatat.'];
                    $deductions += $installment;
                }

                $gross = round($baseSalary + $earnings, 2);
                $deductions = round($deductions, 2);
                $net = round($gross - $deductions, 2);
                if ($net < 0) throw new RuntimeException('Total potongan melebihi pendapatan untuk ' . $employee['full_name'] . '. Periksa komponen, penyesuaian, dan kasbon.');

                $insertPayroll->execute(['period_id' => $periodId, 'employee_id' => $employeeId, 'base_salary' => $baseSalary, 'gross_salary' => $gross, 'total_deductions' => $deductions, 'net_salary' => $net]);
                $payrollId = (int) $pdo->lastInsertId();
                foreach ($detailRows as $detail) {
                    if ($detail['amount'] <= 0) continue;
                    $insertDetail->execute(['payroll_id' => $payrollId, 'component_id' => $detail['component_id'], 'component_name' => $detail['name'], 'component_type' => $detail['type'], 'amount' => $detail['amount'], 'notes' => $detail['notes']]);
                }
                foreach ($loanRows as $loanRow) {
                    $insertLoanDeduction->execute(['payroll_id' => $payrollId, 'loan_id' => $loanRow['loan_id'], 'amount' => $loanRow['amount']]);
                }
                $updatePayroll->execute(['gross' => $gross, 'deductions' => $deductions, 'net' => $net, 'id' => $payrollId]);
                $payrollCount++;
                $periodGrossTotal += $gross;
                $periodDeductionTotal += $deductions;
                $periodNetTotal += $net;
            }

            $setStatus = $pdo->prepare("UPDATE payroll_periods SET status='calculated' WHERE id=:id");
            $setStatus->execute(['id' => $periodId]);
            log_activity($pdo, (int) $user['id'], 'payroll_calculated', 'Menghitung ' . $payrollCount . ' payroll untuk periode ' . payroll_period_label($lockedPeriod));
            $pdo->commit();
            set_flash('success', 'Perhitungan selesai untuk ' . number_format($payrollCount) . ' karyawan. Periksa rincian sebelum menandai periode sebagai diperiksa.');
            redirect('payroll_process.php?id=' . $periodId);
        }

        if ($action === 'review') {
            if ($period['status'] !== 'calculated') throw new RuntimeException('Periode harus berstatus Sudah dihitung sebelum diperiksa.');
            $countStatement = $pdo->prepare('SELECT COUNT(*) FROM payrolls WHERE period_id=:id');
            $countStatement->execute(['id' => $periodId]);
            if ((int) $countStatement->fetchColumn() < 1) throw new RuntimeException('Belum ada hasil payroll untuk diperiksa.');
            $update = $pdo->prepare("UPDATE payroll_periods SET status='reviewed' WHERE id=:id AND status='calculated'");
            $update->execute(['id' => $periodId]);
            log_activity($pdo, (int) $user['id'], 'payroll_reviewed', 'Memeriksa payroll periode ' . payroll_period_label($period));
            set_flash('success', 'Periode ditandai sudah diperiksa. Langkah berikutnya adalah persetujuan.');
            redirect('payroll_process.php?id=' . $periodId);
        }

        if ($action === 'approve') {
            if ($period['status'] !== 'reviewed') throw new RuntimeException('Periode harus diperiksa terlebih dahulu sebelum disetujui.');
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT status FROM payroll_periods WHERE id=:id FOR UPDATE');
            $lock->execute(['id' => $periodId]);
            if ($lock->fetchColumn() !== 'reviewed') throw new RuntimeException('Status periode telah berubah. Muat ulang halaman.');
            $countStatement = $pdo->prepare("SELECT COUNT(*) FROM payrolls WHERE period_id=:id AND status='draft'");
            $countStatement->execute(['id' => $periodId]);
            if ((int) $countStatement->fetchColumn() < 1) throw new RuntimeException('Tidak ada payroll draft yang dapat disetujui.');
            $approvePayrolls = $pdo->prepare("UPDATE payrolls SET status='approved' WHERE period_id=:id AND status='draft'");
            $approvePayrolls->execute(['id' => $periodId]);
            $approvePeriod = $pdo->prepare("UPDATE payroll_periods SET status='approved', approved_by=:user_id, approved_at=NOW() WHERE id=:id");
            $approvePeriod->execute(['user_id' => (int) $user['id'], 'id' => $periodId]);
            log_activity($pdo, (int) $user['id'], 'payroll_approved', 'Menyetujui payroll periode ' . payroll_period_label($period));
            $pdo->commit();
            set_flash('success', 'Periode penggajian disetujui. Pembayaran karyawan sekarang dapat dicatat.');
            redirect('payroll_process.php?id=' . $periodId);
        }

        if ($action === 'pay') {
            if ($period['status'] !== 'approved') throw new RuntimeException('Periode harus disetujui sebelum pembayaran dicatat.');
            $payrollId = max(0, (int) ($_POST['payroll_id'] ?? 0));
            $paymentDate = (string) ($_POST['payment_date'] ?? '');
            $method = (string) ($_POST['payment_method'] ?? 'bank_transfer');
            $reference = trim((string) ($_POST['payment_reference'] ?? ''));
            if (!valid_date_or_null($paymentDate) || $paymentDate === '') throw new RuntimeException('Tanggal pembayaran tidak valid.');
            if (!in_array($method, ['bank_transfer', 'cash', 'other'], true)) throw new RuntimeException('Metode pembayaran tidak valid.');
            if (text_length($reference) > 120) throw new RuntimeException('Referensi pembayaran maksimal 120 karakter.');

            $pdo->beginTransaction();
            $payrollLock = $pdo->prepare('SELECT * FROM payrolls WHERE id=:payroll_id AND period_id=:period_id FOR UPDATE');
            $payrollLock->execute(['payroll_id' => $payrollId, 'period_id' => $periodId]);
            $payrollRow = $payrollLock->fetch();
            if (!$payrollRow || $payrollRow['status'] !== 'approved') throw new RuntimeException('Data payroll tidak ditemukan atau sudah dibayar.');

            $loanRowsStatement = $pdo->prepare('SELECT * FROM payroll_loan_deductions WHERE payroll_id=:payroll_id AND applied_at IS NULL FOR UPDATE');
            $loanRowsStatement->execute(['payroll_id' => $payrollId]);
            $loanRows = $loanRowsStatement->fetchAll();
            foreach ($loanRows as $loanRow) {
                $loanLock = $pdo->prepare('SELECT remaining_amount, status FROM loans WHERE id=:id FOR UPDATE');
                $loanLock->execute(['id' => (int) $loanRow['loan_id']]);
                $loan = $loanLock->fetch();
                if (!$loan || $loan['status'] !== 'active' || (float) $loan['remaining_amount'] + 0.001 < (float) $loanRow['amount']) {
                    throw new RuntimeException('Saldo salah satu kasbon berubah. Batalkan proses dan hitung ulang payroll setelah memeriksa pinjaman.');
                }
                $newRemaining = round((float) $loan['remaining_amount'] - (float) $loanRow['amount'], 2);
                $newStatus = $newRemaining <= 0.009 ? 'paid' : 'active';
                $updateLoan = $pdo->prepare('UPDATE loans SET remaining_amount=:remaining, status=:status WHERE id=:id');
                $updateLoan->execute(['remaining' => max(0, $newRemaining), 'status' => $newStatus, 'id' => (int) $loanRow['loan_id']]);
                $markApplied = $pdo->prepare('UPDATE payroll_loan_deductions SET applied_at=NOW() WHERE id=:id');
                $markApplied->execute(['id' => (int) $loanRow['id']]);
            }

            $updatePayroll = $pdo->prepare("UPDATE payrolls SET status='paid', payment_date=:payment_date, payment_method=:payment_method, payment_reference=:payment_reference WHERE id=:id");
            $updatePayroll->execute(['payment_date' => $paymentDate, 'payment_method' => $method, 'payment_reference' => $reference !== '' ? $reference : null, 'id' => $payrollId]);
            $insertPaymentLog = $pdo->prepare('INSERT INTO payroll_payment_logs (payroll_id, amount_paid, payment_date, payment_method, payment_reference, recorded_by) VALUES (:payroll_id, :amount_paid, :payment_date, :payment_method, :payment_reference, :recorded_by)');
            $insertPaymentLog->execute([
                'payroll_id' => $payrollId,
                'amount_paid' => $payrollRow['net_salary'],
                'payment_date' => $paymentDate,
                'payment_method' => $method,
                'payment_reference' => $reference !== '' ? $reference : null,
                'recorded_by' => (int) $user['id'],
            ]);
            $unpaidStatement = $pdo->prepare("SELECT COUNT(*) FROM payrolls WHERE period_id=:period_id AND status <> 'paid'");
            $unpaidStatement->execute(['period_id' => $periodId]);
            if ((int) $unpaidStatement->fetchColumn() === 0) {
                $markPeriodPaid = $pdo->prepare("UPDATE payroll_periods SET status='paid' WHERE id=:id AND status='approved'");
                $markPeriodPaid->execute(['id' => $periodId]);
            }
            log_activity($pdo, (int) $user['id'], 'payroll_payment_recorded', 'Mencatat pembayaran payroll karyawan ID ' . (int) $payrollRow['employee_id'] . ' untuk periode ' . payroll_period_label($period));
            $pdo->commit();
            set_flash('success', 'Pembayaran berhasil dicatat. Saldo kasbon terkait telah diperbarui.');
            redirect('payroll_process.php?id=' . $periodId);
        }

        if ($action === 'close') {
            require_roles(['super_admin']);
            if ($period['status'] !== 'paid') throw new RuntimeException('Periode hanya dapat ditutup setelah seluruh karyawan dibayar.');
            $update = $pdo->prepare("UPDATE payroll_periods SET status='closed' WHERE id=:id AND status='paid'");
            $update->execute(['id' => $periodId]);
            log_activity($pdo, (int) $user['id'], 'payroll_period_closed', 'Menutup periode penggajian ' . payroll_period_label($period));
            set_flash('success', 'Periode penggajian berhasil ditutup.');
            redirect('payroll_process.php?id=' . $periodId);
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $exception instanceof PDOException ? 'Proses tidak berhasil karena masalah database. Periksa data dan coba kembali.' : $exception->getMessage());
        redirect('payroll_process.php?id=' . $periodId);
    }
}

$periodStatement->execute(['id' => $periodId]);
$period = $periodStatement->fetch();
$periodIsEditable = payroll_period_is_editable($period);

$employees = $pdo->query("SELECT id, employee_code, full_name FROM employees WHERE employment_status='active' AND employment_type='monthly' ORDER BY full_name")->fetchAll();
$adjustmentStatement = $pdo->prepare('SELECT pa.*, e.employee_code, e.full_name FROM payroll_adjustments pa JOIN employees e ON e.id=pa.employee_id WHERE pa.period_id=:period_id ORDER BY e.full_name, pa.id');
$adjustmentStatement->execute(['period_id' => $periodId]);
$adjustments = $adjustmentStatement->fetchAll();

$payrollStatement = $pdo->prepare(
    'SELECT p.*, e.employee_code, e.full_name, d.department_name, pos.position_name,
       (SELECT SUM(a.attendance_status="present") FROM attendances a WHERE a.employee_id=e.id AND a.attendance_date BETWEEN :att_start AND :att_end) AS present_count,
       (SELECT SUM(a.attendance_status="late") FROM attendances a WHERE a.employee_id=e.id AND a.attendance_date BETWEEN :att_start2 AND :att_end2) AS late_count,
       (SELECT SUM(a.attendance_status="sick") FROM attendances a WHERE a.employee_id=e.id AND a.attendance_date BETWEEN :att_start3 AND :att_end3) AS sick_count,
       (SELECT SUM(a.attendance_status="leave") FROM attendances a WHERE a.employee_id=e.id AND a.attendance_date BETWEEN :att_start4 AND :att_end4) AS leave_count,
       (SELECT SUM(a.attendance_status="absent") FROM attendances a WHERE a.employee_id=e.id AND a.attendance_date BETWEEN :att_start5 AND :att_end5) AS absent_count,
       (SELECT COALESCE(SUM(o.approved_minutes),0) FROM overtime_requests o WHERE o.employee_id=e.id AND o.request_status="approved" AND o.overtime_date BETWEEN :ot_start AND :ot_end) AS approved_overtime_minutes
     FROM payrolls p JOIN employees e ON e.id=p.employee_id
     LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN positions pos ON pos.id=e.position_id
     WHERE p.period_id=:period_id ORDER BY e.full_name'
);
$payrollStatement->execute([
    'att_start' => $period['start_date'], 'att_end' => $period['end_date'],
    'att_start2' => $period['start_date'], 'att_end2' => $period['end_date'],
    'att_start3' => $period['start_date'], 'att_end3' => $period['end_date'],
    'att_start4' => $period['start_date'], 'att_end4' => $period['end_date'],
    'att_start5' => $period['start_date'], 'att_end5' => $period['end_date'],
    'ot_start' => $period['start_date'], 'ot_end' => $period['end_date'],
    'period_id' => $periodId,
]);
$payrollRows = $payrollStatement->fetchAll();
$detailStatement = $pdo->prepare('SELECT * FROM payroll_details WHERE payroll_id=:payroll_id ORDER BY FIELD(component_type, "earning", "deduction"), id');
$detailsMap = [];
foreach ($payrollRows as $payrollRow) {
    $detailStatement->execute(['payroll_id' => (int) $payrollRow['id']]);
    $detailsMap[(int) $payrollRow['id']] = $detailStatement->fetchAll();
}
$totalGross = array_sum(array_column($payrollRows, 'gross_salary'));
$totalDeductions = array_sum(array_column($payrollRows, 'total_deductions'));
$totalNet = array_sum(array_column($payrollRows, 'net_salary'));
$paidCount = count(array_filter($payrollRows, static fn($row) => $row['status'] === 'paid'));
$paymentMethods = ['bank_transfer' => 'Transfer bank', 'cash' => 'Tunai', 'other' => 'Lainnya'];

$pageTitle = 'Rincian Penggajian';
$activeMenu = 'payroll';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">RINCIAN PAYROLL</div><h2><?= e(payroll_period_label($period)) ?></h2><p><?= e(date('d/m/Y', strtotime($period['start_date']))) ?> sampai <?= e(date('d/m/Y', strtotime($period['end_date']))) ?> · <?= number_format(count($payrollRows)) ?> data payroll tersimpan.</p></div>
    <a class="button button-outline button-small" href="<?= e(url('payroll.php')) ?>">← Kembali ke Periode</a>
</div>

<div class="payroll-status-banner">
    <div><span class="panel-label">STATUS PERIODE</span><strong><?= e(payroll_status_text($period['status'])) ?></strong><small><?= $period['status'] === 'draft' ? 'Atur komponen dan penyesuaian, lalu hitung gaji.' : ($period['status'] === 'calculated' ? 'Periksa setiap rincian sebelum menandai periode sudah diperiksa.' : ($period['status'] === 'reviewed' ? 'Hasil telah diperiksa dan menunggu persetujuan.' : ($period['status'] === 'approved' ? 'Periode disetujui. Catat pembayaran per karyawan.' : 'Simpan sebagai arsip periode yang telah diselesaikan.'))) ?></small></div>
    <span class="status-pill status-<?= e($period['status']) ?>"><?= e(payroll_status_text($period['status'])) ?></span>
</div>

<div class="stats-grid payroll-stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Total karyawan</span><span class="stat-icon navy-icon">♙</span></div><strong class="stat-value"><?= number_format(count($payrollRows)) ?></strong><div class="stat-foot"><span class="stat-neutral">Karyawan bulanan aktif</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Total pendapatan kotor</span><span class="stat-icon green-icon">＋</span></div><strong class="stat-value stat-currency"><?= e(format_rupiah($totalGross)) ?></strong><div class="stat-foot"><span class="stat-neutral">Gaji pokok dan pendapatan</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Total potongan</span><span class="stat-icon gold-icon">−</span></div><strong class="stat-value stat-currency"><?= e(format_rupiah($totalDeductions)) ?></strong><div class="stat-foot"><span class="stat-neutral">Termasuk kasbon</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Total gaji bersih</span><span class="stat-icon maroon-icon">◈</span></div><strong class="stat-value stat-currency"><?= e(format_rupiah($totalNet)) ?></strong><div class="stat-foot"><span class="stat-neutral"><?= number_format($paidCount) ?> dari <?= number_format(count($payrollRows)) ?> sudah dibayar</span></div></article>
</div>

<?php if ($periodIsEditable): ?>
<div class="structure-grid">
    <section class="panel structure-form-panel">
        <div class="panel-heading"><div><h3>Penyesuaian satu kali</h3><p>Masukkan bonus, lembur rupiah, reimburse, atau potongan periode ini.</p></div><span class="panel-label">PERIOD ADJUSTMENT</span></div>
        <?php if (!$employees): ?><div class="empty-inline">Tidak ada karyawan bulanan aktif yang dapat dipilih.</div><?php else: ?>
        <form method="post" action="<?= e(url('payroll_process.php?id=' . $periodId)) ?>" class="compact-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="period_id" value="<?= $periodId ?>"><input type="hidden" name="action" value="add_adjustment">
            <label class="form-field"><span>Karyawan <b>*</b></span><select name="employee_id" required><option value="">Pilih karyawan</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>"><?= e($employee['employee_code'] . ' — ' . $employee['full_name']) ?></option><?php endforeach; ?></select></label>
            <div class="form-grid"><label class="form-field"><span>Jenis penyesuaian <b>*</b></span><select name="component_type" required><option value="earning">Pendapatan (+)</option><option value="deduction">Potongan (−)</option></select></label><label class="form-field"><span>Nominal (Rp) <b>*</b></span><input type="number" name="amount" min="1" step="1000" required placeholder="Contoh: 250000"></label></div>
            <label class="form-field"><span>Nama penyesuaian <b>*</b></span><input type="text" name="adjustment_name" maxlength="100" required placeholder="Contoh: Bonus Kinerja / Upah Lembur"></label>
            <label class="form-field"><span>Catatan</span><input type="text" name="notes" maxlength="255" placeholder="Keterangan pendukung (opsional)"></label>
            <div class="compact-form-actions"><button class="button button-primary button-small" type="submit">＋ Tambah Penyesuaian</button></div>
        </form><?php endif; ?>
    </section>
    <section class="panel payroll-info-panel">
        <div class="panel-heading"><div><h3>Sebelum menghitung gaji</h3><p>Pastikan nilai sumber sudah benar.</p></div><span class="panel-label">CHECKLIST</span></div>
        <div class="workflow-list"><div class="workflow-step"><span>1</span><div><strong>Gaji pokok dan riwayat gaji</strong><small>Sistem mengambil gaji yang efektif sampai akhir periode.</small></div></div><div class="workflow-step"><span>2</span><div><strong>Komponen karyawan</strong><small>Komponen harus ditetapkan untuk karyawan dan mencakup seluruh tanggal periode.</small></div></div><div class="workflow-step"><span>3</span><div><strong>Penyesuaian dan kasbon</strong><small>Bonus, nominal lembur, pajak, BPJS, atau potongan khusus dapat dimasukkan sesuai kebijakan yang sudah diperiksa.</small></div></div></div>
        <div class="security-note"><span>i</span><div>Perhitungan otomatis saat ini untuk karyawan bulanan. Tipe harian dan shift belum dihitung karena memerlukan aturan upah harian/shift perusahaan. Absensi dan lembur ditampilkan sebagai informasi; potongan kehadiran dan nilai rupiah lembur harus dimasukkan sebagai penyesuaian setelah diverifikasi.</div></div>
    </section>
</div>

<section class="panel table-panel structure-list-panel">
    <div class="panel-heading"><div><h3>Penyesuaian periode</h3><p>Penyesuaian hanya berlaku satu kali pada periode ini. Tambah atau hapus penyesuaian akan meminta perhitungan ulang.</p></div><span class="panel-label">ADJUSTMENTS</span></div>
    <?php if (!$adjustments): ?><div class="empty-inline">Belum ada penyesuaian tambahan untuk periode ini.</div><?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>KARYAWAN</th><th>NAMA PENYESUAIAN</th><th>JENIS</th><th>NOMINAL</th><th>CATATAN</th><th>AKSI</th></tr></thead><tbody><?php foreach ($adjustments as $adjustment): ?><tr><td><strong><?= e($adjustment['full_name']) ?></strong><small class="table-subtext"><?= e($adjustment['employee_code']) ?></small></td><td><?= e($adjustment['adjustment_name']) ?></td><td><?= $adjustment['component_type'] === 'earning' ? 'Pendapatan' : 'Potongan' ?></td><td><strong class="salary-text"><?= e(format_rupiah($adjustment['amount'])) ?></strong></td><td><?= e($adjustment['notes'] ?: '—') ?></td><td><form method="post" action="<?= e(url('payroll_process.php?id=' . $periodId)) ?>" onsubmit="return confirm('Hapus penyesuaian ini?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="period_id" value="<?= $periodId ?>"><input type="hidden" name="action" value="delete_adjustment"><input type="hidden" name="adjustment_id" value="<?= (int) $adjustment['id'] ?>"><button class="action-button action-danger" type="submit">Hapus</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php endif; ?>

<?php if (in_array($period['status'], ['draft', 'calculated'], true) && $canEdit): ?>
<section class="panel payroll-action-panel">
    <div><strong><?= $period['status'] === 'calculated' ? 'Perhitungan sudah tersedia' : 'Siap menghitung penggajian?' ?></strong><p><?= $period['status'] === 'calculated' ? 'Hitung ulang akan mengganti snapshot payroll draft berdasarkan data komponen dan penyesuaian terkini.' : 'Sistem akan membuat rincian gaji untuk seluruh karyawan bulanan aktif yang memenuhi syarat periode.' ?></p></div>
    <form method="post" action="<?= e(url('payroll_process.php?id=' . $periodId)) ?>" onsubmit="return confirm('Jalankan perhitungan payroll untuk periode ini?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="period_id" value="<?= $periodId ?>"><input type="hidden" name="action" value="calculate"><button class="button button-primary" type="submit">↻ <?= $period['status'] === 'calculated' ? 'Hitung Ulang Gaji' : 'Hitung Gaji Sekarang' ?></button></form>
</section>
<?php endif; ?>

<section class="panel table-panel payroll-results-panel">
    <div class="panel-heading"><div><h3>Rincian gaji karyawan</h3><p>Nilai disimpan sebagai snapshot pada saat perhitungan dilakukan.</p></div><span class="panel-label">PAYROLL DETAILS</span></div>
    <?php if (!$payrollRows): ?><div class="empty-state table-empty"><span class="empty-icon">▤</span><strong>Belum ada hasil perhitungan</strong><p>Tambahkan data pendukung lalu jalankan perhitungan gaji.</p></div><?php else: ?>
    <div class="table-wrap"><table class="data-table payroll-result-table"><thead><tr><th>KARYAWAN</th><th>GAJI POKOK</th><th>PENDAPATAN KOTOR</th><th>POTONGAN</th><th>GAJI BERSIH</th><th>ABSENSI</th><th>LEMBUR DISETUJUI</th><th>STATUS</th><th>RINCIAN / AKSI</th></tr></thead><tbody>
    <?php foreach ($payrollRows as $row): ?>
        <tr>
            <td><strong class="table-primary-text"><?= e($row['full_name']) ?></strong><small class="table-subtext"><?= e($row['employee_code']) ?> · <?= e($row['position_name'] ?: 'Tanpa jabatan') ?></small></td>
            <td><?= e(format_rupiah($row['base_salary'])) ?></td><td><?= e(format_rupiah($row['gross_salary'])) ?></td><td><?= e(format_rupiah($row['total_deductions'])) ?></td><td><strong class="salary-text"><?= e(format_rupiah($row['net_salary'])) ?></strong></td>
            <td><span class="attendance-mini">H <?= (int) ($row['present_count'] ?? 0) ?> · T <?= (int) ($row['late_count'] ?? 0) ?><br>S <?= (int) ($row['sick_count'] ?? 0) ?> · I <?= (int) ($row['leave_count'] ?? 0) ?> · A <?= (int) ($row['absent_count'] ?? 0) ?></span></td>
            <td><?= e(minutes_to_duration((int) ($row['approved_overtime_minutes'] ?? 0))) ?></td>
            <td><span class="status-pill status-<?= e($row['status']) ?>"><?= $row['status'] === 'draft' ? 'Draft' : ($row['status'] === 'approved' ? 'Disetujui' : 'Dibayar') ?></span></td>
            <td><details class="payroll-details"><summary>Lihat rincian</summary><div class="payroll-detail-popover"><strong><?= e($row['full_name']) ?></strong><?php foreach ($detailsMap[(int) $row['id']] ?? [] as $detail): ?><div class="detail-line"><span><?= e($detail['component_name_snapshot']) ?></span><strong class="<?= $detail['component_type'] === 'deduction' ? 'detail-deduction' : '' ?>"><?= $detail['component_type'] === 'deduction' ? '− ' : '+ ' ?><?= e(format_rupiah($detail['amount'])) ?></strong></div><?php endforeach; ?><div class="detail-line detail-total"><span>Gaji bersih</span><strong><?= e(format_rupiah($row['net_salary'])) ?></strong></div>
            <?php if ($row['status'] === 'approved' && $period['status'] === 'approved' && $canReview): ?><form class="payment-form" method="post" action="<?= e(url('payroll_process.php?id=' . $periodId)) ?>" onsubmit="return confirm('Catat pembayaran untuk <?= e($row['full_name']) ?>? Pastikan dana benar-benar sudah dikirim atau diserahkan.');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="period_id" value="<?= $periodId ?>"><input type="hidden" name="action" value="pay"><input type="hidden" name="payroll_id" value="<?= (int) $row['id'] ?>"><label>Tanggal bayar<input type="date" name="payment_date" value="<?= e(date('Y-m-d')) ?>" required></label><label>Metode<select name="payment_method"><option value="bank_transfer">Transfer bank</option><option value="cash">Tunai</option><option value="other">Lainnya</option></select></label><label>Referensi / bukti (opsional)<input type="text" name="payment_reference" maxlength="120" placeholder="Nomor transaksi"></label><button class="button button-primary button-small" type="submit">Catat Pembayaran</button></form><?php elseif ($row['status'] === 'paid'): ?><div class="payment-confirmation"><strong>Sudah dibayar</strong><small><?= e($row['payment_date'] ? date('d/m/Y', strtotime($row['payment_date'])) : '-') ?> · <?= e($paymentMethods[$row['payment_method']] ?? $row['payment_method'] ?? '-') ?></small><small>Referensi: <?= e($row['payment_reference'] ?: '—') ?></small></div><?php endif; ?></div></details></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>

<?php if ($period['status'] === 'calculated' && $canReview): ?>
<section class="panel payroll-action-panel"><div><strong>Perhitungan siap diperiksa</strong><p>Pastikan total pendapatan, potongan, kasbon, dan penyesuaian sesuai dokumen pendukung sebelum melanjutkan.</p></div><form method="post" action="<?= e(url('payroll_process.php?id=' . $periodId)) ?>" onsubmit="return confirm('Tandai periode ini sudah diperiksa? Setelah itu HR tidak dapat mengubah perhitungan.');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="period_id" value="<?= $periodId ?>"><input type="hidden" name="action" value="review"><button class="button button-primary" type="submit">Tandai Sudah Diperiksa</button></form></section>
<?php endif; ?>

<?php if ($period['status'] === 'reviewed' && $canReview): ?>
<section class="panel payroll-action-panel"><div><strong>Menunggu persetujuan final</strong><p>Persetujuan akan mengunci perhitungan dan mengubah seluruh payroll menjadi siap dibayar.</p></div><form method="post" action="<?= e(url('payroll_process.php?id=' . $periodId)) ?>" onsubmit="return confirm('Setujui seluruh penggajian periode ini? Setelah disetujui, nilai payroll tidak dapat dihitung ulang.');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="period_id" value="<?= $periodId ?>"><input type="hidden" name="action" value="approve"><button class="button button-primary" type="submit">✓ Setujui Penggajian</button></form></section>
<?php endif; ?>

<?php if ($period['status'] === 'paid' && ($user['role'] ?? '') === 'super_admin'): ?>
<section class="panel payroll-action-panel"><div><strong>Semua pembayaran telah dicatat</strong><p>Tutup periode untuk menyelesaikan administrasi bulan ini. Periode yang ditutup menjadi arsip dan tidak dapat diubah melalui alur biasa.</p></div><form method="post" action="<?= e(url('payroll_process.php?id=' . $periodId)) ?>" onsubmit="return confirm('Tutup periode ini?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="period_id" value="<?= $periodId ?>"><input type="hidden" name="action" value="close"><button class="button button-primary" type="submit">Tutup Periode</button></form></section>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
