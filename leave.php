<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_login();

$pdo = db();
$user = current_user();
$canManage = in_array($user['role'] ?? '', ['super_admin', 'hr'], true);
$leaveTypes = ['annual', 'sick', 'permission', 'unpaid', 'other'];
$typeLabels = ['annual' => 'Cuti tahunan', 'sick' => 'Sakit', 'permission' => 'Izin', 'unpaid' => 'Cuti tanpa upah', 'other' => 'Lainnya'];
$statusLabels = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManage) {
        http_response_code(403);
        exit('Akses ditolak. Hanya HR atau Super Administrator yang dapat mengelola pengajuan cuti dan izin.');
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
            if ($requestId < 1 || !in_array($decision, ['approve', 'reject'], true)) {
                throw new RuntimeException('Permintaan persetujuan tidak valid.');
            }
            $newStatus = $decision === 'approve' ? 'approved' : 'rejected';
            $review = $pdo->prepare("UPDATE leave_requests SET request_status = :status, reviewed_by = :reviewed_by, reviewed_at = NOW() WHERE id = :id AND request_status = 'pending'");
            $review->execute(['status' => $newStatus, 'reviewed_by' => (int) ($user['id'] ?? 0), 'id' => $requestId]);
            if ($review->rowCount() !== 1) {
                throw new RuntimeException('Pengajuan tidak ditemukan atau sudah pernah diproses.');
            }
            log_activity($pdo, (int) ($user['id'] ?? 0), 'leave_' . $newStatus, "Pengajuan cuti/izin #{$requestId} " . ($newStatus === 'approved' ? 'disetujui.' : 'ditolak.'));
            set_flash('success', $newStatus === 'approved' ? 'Pengajuan berhasil disetujui.' : 'Pengajuan berhasil ditolak.');
        } else {
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            $leaveType = (string) ($_POST['leave_type'] ?? '');
            $startDate = (string) ($_POST['start_date'] ?? '');
            $endDate = (string) ($_POST['end_date'] ?? '');
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if ($employeeId < 1 || !in_array($leaveType, $leaveTypes, true)) {
                throw new RuntimeException('Pilih karyawan dan jenis cuti/izin yang benar.');
            }
            if (!valid_date_or_null($startDate) || !valid_date_or_null($endDate) || $startDate === '' || $endDate === '' || $endDate < $startDate) {
                throw new RuntimeException('Tanggal mulai dan selesai tidak valid. Tanggal selesai harus sama atau setelah tanggal mulai.');
            }
            if (strlen($reason) < 5 || strlen($reason) > 2000) {
                throw new RuntimeException('Alasan wajib diisi antara 5 sampai 2.000 karakter.');
            }
            $employeeCheck = $pdo->prepare("SELECT id FROM employees WHERE id = :id AND employment_status = 'active' LIMIT 1");
            $employeeCheck->execute(['id' => $employeeId]);
            if (!$employeeCheck->fetchColumn()) {
                throw new RuntimeException('Karyawan tidak ditemukan atau tidak berstatus aktif.');
            }
            $insert = $pdo->prepare('INSERT INTO leave_requests (employee_id, leave_type, start_date, end_date, reason, request_status) VALUES (:employee_id, :leave_type, :start_date, :end_date, :reason, \'pending\')');
            $insert->execute(['employee_id' => $employeeId, 'leave_type' => $leaveType, 'start_date' => $startDate, 'end_date' => $endDate, 'reason' => $reason]);
            $newId = (int) $pdo->lastInsertId();
            log_activity($pdo, (int) ($user['id'] ?? 0), 'leave_created', "Membuat pengajuan cuti/izin #{$newId} untuk karyawan ID {$employeeId}.");
            set_flash('success', 'Pengajuan cuti/izin berhasil disimpan dengan status Menunggu.');
        }
    } catch (Throwable $exception) {
        set_flash('danger', $exception instanceof RuntimeException ? $exception->getMessage() : 'Pengajuan tidak dapat diproses. Periksa kembali data Anda.');
        error_log('Leave request error: ' . $exception->getMessage());
    }
    redirect('leave.php');
}

$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'pending', 'approved', 'rejected'], true)) {
    $statusFilter = 'all';
}
$search = trim((string) ($_GET['q'] ?? ''));
$where = [];
$params = [];
if ($statusFilter !== 'all') {
    $where[] = 'lr.request_status = :status';
    $params['status'] = $statusFilter;
}
if ($search !== '') {
    $where[] = '(e.full_name LIKE :name OR e.employee_code LIKE :code OR lr.reason LIKE :reason)';
    $params['name'] = '%' . $search . '%';
    $params['code'] = '%' . $search . '%';
    $params['reason'] = '%' . $search . '%';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$list = $pdo->prepare(
    "SELECT lr.*, e.employee_code, e.full_name, d.department_name, reviewer.full_name AS reviewer_name
     FROM leave_requests lr
     INNER JOIN employees e ON e.id = lr.employee_id
     LEFT JOIN departments d ON d.id = e.department_id
     LEFT JOIN users reviewer ON reviewer.id = lr.reviewed_by
     {$whereSql}
     ORDER BY CASE lr.request_status WHEN 'pending' THEN 0 ELSE 1 END, lr.created_at DESC
     LIMIT 200"
);
$list->execute($params);
$requests = $list->fetchAll();
$employees = $pdo->query("SELECT id, employee_code, full_name FROM employees WHERE employment_status = 'active' ORDER BY full_name")->fetchAll();
$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE request_status = 'pending'")->fetchColumn();
$approvedThisMonth = (int) $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE request_status = 'approved' AND DATE_FORMAT(reviewed_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')")->fetchColumn();
$rejectedThisMonth = (int) $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE request_status = 'rejected' AND DATE_FORMAT(reviewed_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')")->fetchColumn();

$pageTitle = 'Cuti & Izin';
$activeMenu = 'leave';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">MANAJEMEN KETIDAKHADIRAN</div><h2>Cuti &amp; Izin</h2><p>Catat pengajuan, periksa alasan, dan kelola persetujuan cuti atau izin karyawan.</p></div>
    <div class="intro-date"><span>PENGAJUAN MENUNGGU</span><strong><?= number_format($pendingCount) ?> pengajuan</strong></div>
</div>
<?php if (!$canManage): ?><div class="notice-panel"><span class="notice-icon">i</span><div><strong>Mode lihat saja.</strong><p>Akun Anda dapat melihat pengajuan. Pembuatan dan persetujuan pengajuan hanya tersedia untuk HR atau Super Administrator.</p></div></div><?php endif; ?>

<div class="stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Menunggu persetujuan</span><span class="stat-icon gold-icon">◷</span></div><strong class="stat-value"><?= number_format($pendingCount) ?></strong><div class="stat-foot"><span class="stat-neutral">Perlu ditinjau HR</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Disetujui bulan ini</span><span class="stat-icon green-icon">✓</span></div><strong class="stat-value"><?= number_format($approvedThisMonth) ?></strong><div class="stat-foot"><span class="stat-neutral">Keputusan bulan berjalan</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Ditolak bulan ini</span><span class="stat-icon maroon-icon">×</span></div><strong class="stat-value"><?= number_format($rejectedThisMonth) ?></strong><div class="stat-foot"><span class="stat-neutral">Keputusan bulan berjalan</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Karyawan aktif</span><span class="stat-icon navy-icon">♙</span></div><strong class="stat-value"><?= number_format(count($employees)) ?></strong><div class="stat-foot"><span class="stat-neutral">Dapat dipilih untuk pengajuan</span></div></article>
</div>

<div class="structure-grid leave-layout">
    <section class="panel structure-form-panel">
        <div class="panel-heading"><div><h3>Buat pengajuan cuti / izin</h3><p>Admin atau HR dapat mencatat pengajuan untuk karyawan.</p></div><span class="panel-label">NEW REQUEST</span></div>
        <?php if ($canManage): ?>
            <?php if (!$employees): ?><div class="empty-inline">Belum ada karyawan aktif. Tambahkan karyawan terlebih dahulu.</div><?php else: ?>
            <form method="post" action="<?= e(url('leave.php')) ?>" class="compact-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="create">
                <label class="form-field"><span>Karyawan <b>*</b></span><select name="employee_id" required><option value="">Pilih karyawan</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>"><?= e($employee['employee_code'] . ' — ' . $employee['full_name']) ?></option><?php endforeach; ?></select></label>
                <label class="form-field"><span>Jenis pengajuan <b>*</b></span><select name="leave_type" required><?php foreach ($typeLabels as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
                <div class="form-grid"><label class="form-field"><span>Tanggal mulai <b>*</b></span><input type="date" name="start_date" required></label><label class="form-field"><span>Tanggal selesai <b>*</b></span><input type="date" name="end_date" required></label></div>
                <label class="form-field"><span>Alasan / keterangan <b>*</b></span><textarea name="reason" rows="4" maxlength="2000" required placeholder="Jelaskan alasan pengajuan secara singkat dan jelas..."></textarea></label>
                <div class="compact-form-actions"><button class="button button-primary button-small" type="submit">Simpan Pengajuan</button></div>
            </form>
            <?php endif; ?>
        <?php else: ?><div class="empty-inline">Akun ini hanya dapat melihat data pengajuan.</div><?php endif; ?>
    </section>

    <section class="panel leave-guidance-panel">
        <div class="panel-heading"><div><h3>Alur pengajuan</h3><p>Proses yang digunakan di modul ini.</p></div><span class="panel-label">WORKFLOW</span></div>
        <div class="workflow-list"><div class="workflow-step"><span>1</span><div><strong>Pengajuan dicatat</strong><small>HR memasukkan karyawan, jenis, tanggal, dan alasan.</small></div></div><div class="workflow-step"><span>2</span><div><strong>Menunggu pemeriksaan</strong><small>Status awal selalu Menunggu hingga ditinjau.</small></div></div><div class="workflow-step"><span>3</span><div><strong>Disetujui atau ditolak</strong><small>Keputusan dan nama peninjau tersimpan sebagai riwayat.</small></div></div></div>
        <div class="security-note"><span>i</span><div>Persetujuan pengajuan belum otomatis mengisi absensi. HR perlu mencocokkan jadwal kerja dan mencatat status Cuti/Izin pada halaman Absensi agar akhir pekan atau hari libur tidak ikut dihitung.</div></div>
    </section>
</div>

<section class="panel table-panel">
    <div class="panel-heading table-panel-heading"><div><h3>Daftar pengajuan</h3><p>Maksimal 200 data terbaru ditampilkan. Riwayat tetap tersimpan di database.</p></div><span class="panel-label">REQUEST HISTORY</span></div>
    <form class="filter-form" method="get" action="<?= e(url('leave.php')) ?>">
        <label class="search-box"><span>⌕</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Cari nama, kode, atau alasan..."></label>
        <select name="status" aria-label="Filter status"><option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Semua status</option><option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Menunggu</option><option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Disetujui</option><option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Ditolak</option></select>
        <button class="button button-primary button-small" type="submit">Terapkan</button><a class="button button-outline button-small" href="<?= e(url('leave.php')) ?>">Reset</a>
    </form>
    <?php if (!$requests): ?><div class="empty-state table-empty"><span class="empty-icon">▤</span><strong>Belum ada pengajuan</strong><p>Pengajuan yang dibuat akan muncul di tabel ini.</p></div><?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>KARYAWAN</th><th>JENIS &amp; PERIODE</th><th>ALASAN</th><th>STATUS</th><th>DITINJAU OLEH</th><th class="text-right">AKSI</th></tr></thead><tbody>
    <?php foreach ($requests as $request): ?><tr>
        <td><div class="employee-cell"><span class="employee-avatar"><?= e(strtoupper(substr($request['full_name'], 0, 1))) ?></span><span><strong><?= e($request['full_name']) ?></strong><small><?= e($request['employee_code']) ?> · <?= e($request['department_name'] ?: 'Tanpa divisi') ?></small></span></div></td>
        <td><strong class="table-primary-text"><?= e($typeLabels[$request['leave_type']] ?? 'Lainnya') ?></strong><small class="table-subtext"><?= e(date('d/m/Y', strtotime($request['start_date']))) ?> – <?= e(date('d/m/Y', strtotime($request['end_date']))) ?></small></td>
        <td class="reason-cell"><?= e($request['reason']) ?></td>
        <td><span class="status-pill status-<?= e($request['request_status']) ?>"><?= e($statusLabels[$request['request_status']] ?? $request['request_status']) ?></span></td>
        <td><?= e($request['reviewer_name'] ?: '—') ?><?php if ($request['reviewed_at']): ?><small class="table-subtext"><?= e(date('d/m/Y H:i', strtotime($request['reviewed_at']))) ?></small><?php endif; ?></td>
        <td><div class="row-actions"><?php if ($canManage && $request['request_status'] === 'pending'): ?><form method="post" action="<?= e(url('leave.php')) ?>" onsubmit="return confirm('Setujui pengajuan ini?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="review"><input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>"><input type="hidden" name="decision" value="approve"><button class="action-button action-approve" type="submit">Setujui</button></form><form method="post" action="<?= e(url('leave.php')) ?>" onsubmit="return confirm('Tolak pengajuan ini?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="review"><input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>"><input type="hidden" name="decision" value="reject"><button class="action-button action-danger" type="submit">Tolak</button></form><?php else: ?><span class="table-subtext">Tidak ada aksi</span><?php endif; ?></div></td>
    </tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
