<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/payroll_helpers.php';
require_login();

$pdo = db();
$user = current_user();
$canManage = in_array($user['role'] ?? '', ['super_admin', 'hr'], true);
$statusLabels = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManage) {
        http_response_code(403);
        exit('Akses ditolak. Hanya HR atau Super Administrator yang dapat mengelola lembur.');
    }
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        exit('Token keamanan tidak valid. Muat ulang halaman dan coba kembali.');
    }

    $action = (string) ($_POST['action'] ?? 'create');
    try {
        if ($action === 'review') {
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $approvedMinutes = (int) ($_POST['approved_minutes'] ?? 0);
            if ($requestId < 1 || !in_array($decision, ['approve', 'reject'], true)) {
                throw new RuntimeException('Data persetujuan lembur tidak valid.');
            }
            $find = $pdo->prepare("SELECT requested_minutes FROM overtime_requests WHERE id = :id AND request_status = 'pending' LIMIT 1");
            $find->execute(['id' => $requestId]);
            $request = $find->fetch();
            if (!$request) {
                throw new RuntimeException('Pengajuan lembur tidak ditemukan atau sudah diproses.');
            }
            if ($decision === 'approve' && ($approvedMinutes < 1 || $approvedMinutes > (int) $request['requested_minutes'])) {
                throw new RuntimeException('Durasi lembur yang disetujui harus antara 1 menit dan durasi yang diajukan.');
            }
            $newStatus = $decision === 'approve' ? 'approved' : 'rejected';
            $approvedValue = $decision === 'approve' ? $approvedMinutes : 0;
            $update = $pdo->prepare("UPDATE overtime_requests SET request_status = :status, approved_minutes = :approved_minutes, reviewed_by = :reviewed_by, reviewed_at = NOW() WHERE id = :id AND request_status = 'pending'");
            $update->execute(['status' => $newStatus, 'approved_minutes' => $approvedValue, 'reviewed_by' => (int) ($user['id'] ?? 0), 'id' => $requestId]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Pengajuan lembur telah berubah. Muat ulang halaman.');
            }
            log_activity($pdo, (int) ($user['id'] ?? 0), 'overtime_' . $newStatus, "Pengajuan lembur #{$requestId} " . ($newStatus === 'approved' ? 'disetujui.' : 'ditolak.'));
            set_flash('success', $newStatus === 'approved' ? 'Pengajuan lembur berhasil disetujui.' : 'Pengajuan lembur berhasil ditolak.');
        } else {
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            $overtimeDate = (string) ($_POST['overtime_date'] ?? '');
            $startTime = (string) ($_POST['start_time'] ?? '');
            $endTime = (string) ($_POST['end_time'] ?? '');
            $breakMinutes = (int) ($_POST['break_minutes'] ?? 0);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if ($employeeId < 1 || !valid_date_or_null($overtimeDate) || $overtimeDate === '') {
                throw new RuntimeException('Pilih karyawan dan tanggal lembur yang valid.');
            }
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $endTime) || $startTime === $endTime) {
                throw new RuntimeException('Jam mulai dan selesai harus valid serta tidak boleh sama.');
            }
            if ($breakMinutes < 0 || $breakMinutes > 360) {
                throw new RuntimeException('Durasi istirahat harus antara 0 sampai 360 menit.');
            }
            if (strlen($reason) < 5 || strlen($reason) > 2000) {
                throw new RuntimeException('Alasan lembur wajib diisi antara 5 sampai 2.000 karakter.');
            }
            $start = new DateTime($overtimeDate . ' ' . $startTime . ':00');
            $end = new DateTime($overtimeDate . ' ' . $endTime . ':00');
            if ($end <= $start) {
                $end->modify('+1 day'); // Mendukung shift yang melewati tengah malam.
            }
            $durationMinutes = (int) floor(($end->getTimestamp() - $start->getTimestamp()) / 60) - $breakMinutes;
            if ($durationMinutes < 15 || $durationMinutes > 1080) {
                throw new RuntimeException('Durasi bersih lembur harus minimal 15 menit dan maksimal 18 jam.');
            }
            $employeeCheck = $pdo->prepare("SELECT id FROM employees WHERE id = :id AND employment_status = 'active' LIMIT 1");
            $employeeCheck->execute(['id' => $employeeId]);
            if (!$employeeCheck->fetchColumn()) {
                throw new RuntimeException('Karyawan tidak ditemukan atau tidak berstatus aktif.');
            }
            $insert = $pdo->prepare("INSERT INTO overtime_requests (employee_id, overtime_date, start_time, end_time, break_minutes, requested_minutes, approved_minutes, reason, request_status, created_by) VALUES (:employee_id, :overtime_date, :start_time, :end_time, :break_minutes, :requested_minutes, NULL, :reason, 'pending', :created_by)");
            $insert->execute([
                'employee_id' => $employeeId,
                'overtime_date' => $overtimeDate,
                'start_time' => $startTime . ':00',
                'end_time' => $endTime . ':00',
                'break_minutes' => $breakMinutes,
                'requested_minutes' => $durationMinutes,
                'reason' => $reason,
                'created_by' => (int) ($user['id'] ?? 0),
            ]);
            $newId = (int) $pdo->lastInsertId();
            log_activity($pdo, (int) ($user['id'] ?? 0), 'overtime_created', "Mencatat pengajuan lembur #{$newId} untuk karyawan ID {$employeeId}.");
            set_flash('success', 'Pengajuan lembur berhasil disimpan dan menunggu persetujuan.');
        }
    } catch (Throwable $exception) {
        set_flash('danger', $exception instanceof RuntimeException ? $exception->getMessage() : 'Pengajuan lembur tidak dapat diproses. Periksa data dan coba kembali.');
        error_log('Overtime request error: ' . $exception->getMessage());
    }
    redirect('overtime.php');
}

$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'pending', 'approved', 'rejected'], true)) {
    $statusFilter = 'all';
}
$month = (string) ($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}
$search = trim((string) ($_GET['q'] ?? ''));
$where = ['DATE_FORMAT(ot.overtime_date, \'%Y-%m\') = :month'];
$params = ['month' => $month];
if ($statusFilter !== 'all') {
    $where[] = 'ot.request_status = :status';
    $params['status'] = $statusFilter;
}
if ($search !== '') {
    $where[] = '(e.full_name LIKE :name OR e.employee_code LIKE :code OR ot.reason LIKE :reason)';
    $params['name'] = '%' . $search . '%';
    $params['code'] = '%' . $search . '%';
    $params['reason'] = '%' . $search . '%';
}
$list = $pdo->prepare(
    "SELECT ot.*, e.employee_code, e.full_name, d.department_name, reviewer.full_name AS reviewer_name
     FROM overtime_requests ot
     INNER JOIN employees e ON e.id = ot.employee_id
     LEFT JOIN departments d ON d.id = e.department_id
     LEFT JOIN users reviewer ON reviewer.id = ot.reviewed_by
     WHERE " . implode(' AND ', $where) . "
     ORDER BY CASE ot.request_status WHEN 'pending' THEN 0 ELSE 1 END, ot.overtime_date DESC, ot.created_at DESC
     LIMIT 200"
);
$list->execute($params);
$requests = $list->fetchAll();
$employees = $pdo->query("SELECT id, employee_code, full_name FROM employees WHERE employment_status = 'active' ORDER BY full_name")->fetchAll();
$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM overtime_requests WHERE request_status = 'pending'")->fetchColumn();
$approvedMinutesThisMonth = (int) $pdo->query("SELECT COALESCE(SUM(approved_minutes), 0) FROM overtime_requests WHERE request_status = 'approved' AND DATE_FORMAT(overtime_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')")->fetchColumn();
$totalMinutesThisMonth = (int) $pdo->query("SELECT COALESCE(SUM(requested_minutes), 0) FROM overtime_requests WHERE DATE_FORMAT(overtime_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')")->fetchColumn();

$pageTitle = 'Lembur';
$activeMenu = 'overtime';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">PENGELOLAAN WAKTU KERJA</div><h2>Lembur Karyawan</h2><p>Catat waktu kerja tambahan, hitung durasi bersih, dan proses persetujuannya.</p></div>
    <div class="intro-date"><span>PENGAJUAN MENUNGGU</span><strong><?= number_format($pendingCount) ?> pengajuan</strong></div>
</div>
<?php if (!$canManage): ?><div class="notice-panel"><span class="notice-icon">i</span><div><strong>Mode lihat saja.</strong><p>Akun Anda dapat melihat riwayat lembur. Pencatatan dan persetujuan hanya tersedia untuk HR atau Super Administrator.</p></div></div><?php endif; ?>
<div class="stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Menunggu persetujuan</span><span class="stat-icon gold-icon">◷</span></div><strong class="stat-value"><?= number_format($pendingCount) ?></strong><div class="stat-foot"><span class="stat-neutral">Semua periode</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Lembur disetujui bulan ini</span><span class="stat-icon green-icon">✓</span></div><strong class="stat-value stat-duration"><?= e(minutes_to_duration($approvedMinutesThisMonth)) ?></strong><div class="stat-foot"><span class="stat-neutral">Durasi yang disahkan HR</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Durasi diajukan bulan ini</span><span class="stat-icon navy-icon">◷</span></div><strong class="stat-value stat-duration"><?= e(minutes_to_duration($totalMinutesThisMonth)) ?></strong><div class="stat-foot"><span class="stat-neutral">Termasuk pengajuan menunggu</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Karyawan aktif</span><span class="stat-icon maroon-icon">♙</span></div><strong class="stat-value"><?= number_format(count($employees)) ?></strong><div class="stat-foot"><span class="stat-neutral">Dapat dipilih untuk lembur</span></div></article>
</div>

<div class="structure-grid leave-layout">
    <section class="panel structure-form-panel">
        <div class="panel-heading"><div><h3>Catat lembur</h3><p>Masukkan waktu mulai, selesai, dan istirahat.</p></div><span class="panel-label">NEW OVERTIME</span></div>
        <?php if ($canManage): ?>
            <?php if (!$employees): ?><div class="empty-inline">Belum ada karyawan aktif. Tambahkan karyawan terlebih dahulu.</div><?php else: ?>
            <form method="post" action="<?= e(url('overtime.php')) ?>" class="compact-form" id="overtimeForm">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create">
                <label class="form-field"><span>Karyawan <b>*</b></span><select name="employee_id" required><option value="">Pilih karyawan</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>"><?= e($employee['employee_code'] . ' — ' . $employee['full_name']) ?></option><?php endforeach; ?></select></label>
                <label class="form-field"><span>Tanggal lembur <b>*</b></span><input type="date" name="overtime_date" value="<?= e(date('Y-m-d')) ?>" required></label>
                <div class="form-grid"><label class="form-field"><span>Jam mulai <b>*</b></span><input type="time" name="start_time" id="overtimeStart" required></label><label class="form-field"><span>Jam selesai <b>*</b></span><input type="time" name="end_time" id="overtimeEnd" required></label><label class="form-field"><span>Istirahat (menit)</span><input type="number" name="break_minutes" min="0" max="360" value="0"></label><div class="duration-preview"><span>PERKIRAAN DURASI BERSIH</span><strong id="durationPreview">—</strong><small>Durasi dihitung dari jam selesai dikurangi jam mulai dan waktu istirahat.</small></div></div>
                <label class="form-field"><span>Alasan / pekerjaan lembur <b>*</b></span><textarea name="reason" rows="3" maxlength="2000" required placeholder="Contoh: penyelesaian laporan bulanan..."></textarea></label>
                <div class="compact-form-actions"><button class="button button-primary button-small" type="submit">Simpan Pengajuan Lembur</button></div>
            </form>
            <?php endif; ?>
        <?php else: ?><div class="empty-inline">Akun ini hanya dapat melihat riwayat lembur.</div><?php endif; ?>
    </section>
    <section class="panel leave-guidance-panel">
        <div class="panel-heading"><div><h3>Ketentuan pencatatan</h3><p>Perhitungan durasi di modul ini.</p></div><span class="panel-label">REVIEW FLOW</span></div>
        <div class="workflow-list"><div class="workflow-step"><span>1</span><div><strong>Catat waktu kerja tambahan</strong><small>Masukkan jam mulai, selesai, dan waktu istirahat.</small></div></div><div class="workflow-step"><span>2</span><div><strong>Durasi bersih dihitung otomatis</strong><small>Sistem mendukung lembur yang melewati tengah malam.</small></div></div><div class="workflow-step"><span>3</span><div><strong>HR memeriksa dan menyetujui</strong><small>Durasi disetujui dapat disesuaikan hingga maksimal durasi yang diajukan.</small></div></div></div>
        <div class="security-note"><span>i</span><div>Persetujuan lembur hanya mencatat durasi yang disahkan. Nilai rupiah lembur akan dihitung pada Tahap 4 menggunakan kebijakan dan parameter perusahaan.</div></div>
    </section>
</div>

<section class="panel table-panel">
    <div class="panel-heading table-panel-heading"><div><h3>Riwayat lembur</h3><p>Durasi yang disetujui akan menjadi sumber data untuk proses penggajian berikutnya.</p></div><span class="panel-label">OVERTIME HISTORY</span></div>
    <form class="filter-form" method="get" action="<?= e(url('overtime.php')) ?>">
        <label class="filter-date-field"><span>Bulan</span><input type="month" name="month" value="<?= e($month) ?>"></label>
        <select name="status" aria-label="Filter status"><option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Semua status</option><option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Menunggu</option><option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Disetujui</option><option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Ditolak</option></select>
        <label class="search-box"><span>⌕</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Cari nama, kode, atau alasan..."></label>
        <button class="button button-primary button-small" type="submit">Terapkan</button><a class="button button-outline button-small" href="<?= e(url('overtime.php')) ?>">Reset</a>
    </form>
    <?php if (!$requests): ?><div class="empty-state table-empty"><span class="empty-icon">◷</span><strong>Belum ada catatan lembur pada bulan ini</strong><p>Ubah bulan atau tambahkan pengajuan lembur baru.</p></div><?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>KARYAWAN</th><th>TANGGAL &amp; WAKTU</th><th>DIAJUKAN</th><th>DISETUJUI</th><th>ALASAN</th><th>STATUS</th><th class="text-right">AKSI</th></tr></thead><tbody>
    <?php foreach ($requests as $request): ?><tr>
        <td><div class="employee-cell"><span class="employee-avatar"><?= e(strtoupper(substr($request['full_name'], 0, 1))) ?></span><span><strong><?= e($request['full_name']) ?></strong><small><?= e($request['employee_code']) ?> · <?= e($request['department_name'] ?: 'Tanpa divisi') ?></small></span></div></td>
        <td><strong class="table-primary-text"><?= e(date('d/m/Y', strtotime($request['overtime_date']))) ?></strong><small class="table-subtext"><?= e(substr($request['start_time'], 0, 5)) ?> – <?= e(substr($request['end_time'], 0, 5)) ?><?= $request['end_time'] <= $request['start_time'] ? ' (+1 hari)' : '' ?></small></td>
        <td><?= e(minutes_to_duration((int) $request['requested_minutes'])) ?></td><td><?= $request['approved_minutes'] !== null ? e(minutes_to_duration((int) $request['approved_minutes'])) : '—' ?></td>
        <td class="reason-cell"><?= e($request['reason']) ?></td>
        <td><span class="status-pill status-<?= e($request['request_status']) ?>"><?= e($statusLabels[$request['request_status']] ?? $request['request_status']) ?></span></td>
        <td><div class="row-actions"><?php if ($canManage && $request['request_status'] === 'pending'): ?><form method="post" action="<?= e(url('overtime.php')) ?>" class="overtime-review-form" onsubmit="return confirm('Setujui durasi lembur ini?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="review"><input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>"><input type="hidden" name="decision" value="approve"><span class="minute-label">Menit:</span><input class="approval-minutes" type="number" name="approved_minutes" min="1" max="<?= (int) $request['requested_minutes'] ?>" value="<?= (int) $request['requested_minutes'] ?>" title="Durasi disetujui dalam menit" aria-label="Durasi disetujui dalam menit"><button class="action-button action-approve" type="submit">Setujui</button></form><form method="post" action="<?= e(url('overtime.php')) ?>" onsubmit="return confirm('Tolak pengajuan lembur ini?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="review"><input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>"><input type="hidden" name="decision" value="reject"><button class="action-button action-danger" type="submit">Tolak</button></form><?php else: ?><span class="table-subtext">Tidak ada aksi</span><?php endif; ?></div></td>
    </tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const startInput = document.getElementById('overtimeStart');
    const endInput = document.getElementById('overtimeEnd');
    const breakInput = document.querySelector('input[name="break_minutes"]');
    const preview = document.getElementById('durationPreview');
    if (!startInput || !endInput || !breakInput || !preview) return;
    function updateDuration() {
        if (!startInput.value || !endInput.value || startInput.value === endInput.value) {
            preview.textContent = '—';
            return;
        }
        const [sh, sm] = startInput.value.split(':').map(Number);
        const [eh, em] = endInput.value.split(':').map(Number);
        let total = (eh * 60 + em) - (sh * 60 + sm);
        if (total <= 0) total += 1440;
        total -= Math.max(0, Number(breakInput.value) || 0);
        if (total < 0) total = 0;
        preview.textContent = Math.floor(total / 60) + ' jam ' + (total % 60) + ' menit';
    }
    [startInput, endInput, breakInput].forEach(function (element) { element.addEventListener('input', updateDuration); });
});
</script>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
