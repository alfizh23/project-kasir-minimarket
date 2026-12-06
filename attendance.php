<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_login();

$pdo = db();
$user = current_user();
$canManage = in_array($user['role'] ?? '', ['super_admin', 'hr'], true);
$allowedStatuses = ['present', 'late', 'sick', 'leave', 'absent'];

$selectedDate = (string) ($_GET['date'] ?? date('Y-m-d'));
if (!valid_date_or_null($selectedDate) || $selectedDate === '') {
    $selectedDate = date('Y-m-d');
}
$month = (string) ($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}
$departmentId = max(0, (int) ($_GET['department'] ?? 0));
$search = trim((string) ($_GET['q'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canManage) {
        http_response_code(403);
        exit('Akses ditolak. Hanya HR atau Super Administrator yang dapat mencatat absensi.');
    }
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        exit('Token keamanan tidak valid. Muat ulang halaman dan coba kembali.');
    }

    $postDate = (string) ($_POST['attendance_date'] ?? '');
    if (!valid_date_or_null($postDate) || $postDate === '') {
        set_flash('danger', 'Tanggal absensi tidak valid.');
        redirect('attendance.php');
    }

    $rows = $_POST['attendance'] ?? [];
    if (!is_array($rows) || !$rows) {
        set_flash('warning', 'Tidak ada baris absensi yang dikirim.');
        redirect('attendance.php?' . http_build_query(['date' => $postDate, 'month' => $month, 'department' => $departmentId, 'q' => $search]));
    }

    $employeeStatement = $pdo->query("SELECT id, employment_type FROM employees WHERE employment_status = 'active'");
    $activeEmployeeMap = [];
    foreach ($employeeStatement->fetchAll() as $employeeRow) {
        $activeEmployeeMap[(int) $employeeRow['id']] = $employeeRow['employment_type'];
    }

    $upsert = $pdo->prepare(
        'INSERT INTO attendances (employee_id, attendance_date, check_in, check_out, attendance_status, notes, recorded_by)
         VALUES (:employee_id, :attendance_date, :check_in, :check_out, :attendance_status, :notes, :recorded_by)
         ON DUPLICATE KEY UPDATE
            check_in = VALUES(check_in),
            check_out = VALUES(check_out),
            attendance_status = VALUES(attendance_status),
            notes = VALUES(notes),
            recorded_by = VALUES(recorded_by)'
    );

    $saved = 0;
    try {
        $pdo->beginTransaction();
        foreach ($rows as $employeeIdRaw => $row) {
            $employeeId = (int) $employeeIdRaw;
            if ($employeeId < 1 || !isset($activeEmployeeMap[$employeeId]) || !is_array($row)) {
                continue;
            }

            $status = (string) ($row['status'] ?? '');
            if ($status === '') {
                continue; // Baris kosong berarti absensi karyawan tersebut belum dicatat.
            }
            if (!in_array($status, $allowedStatuses, true)) {
                throw new RuntimeException('Status absensi salah satu karyawan tidak valid.');
            }

            $checkIn = trim((string) ($row['check_in'] ?? ''));
            $checkOut = trim((string) ($row['check_out'] ?? ''));
            $notes = trim((string) ($row['notes'] ?? ''));
            if (strlen($notes) > 2000) {
                throw new RuntimeException('Catatan absensi maksimal 2.000 karakter.');
            }
            foreach ([$checkIn, $checkOut] as $timeValue) {
                if ($timeValue !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $timeValue)) {
                    throw new RuntimeException('Format jam absensi tidak valid.');
                }
            }

            if (in_array($status, ['present', 'late'], true) && $checkIn === '') {
                throw new RuntimeException('Jam masuk wajib diisi untuk status Hadir atau Terlambat.');
            }
            if ($status === 'absent' || $status === 'sick' || $status === 'leave') {
                $checkIn = '';
                $checkOut = '';
            }
            if ($checkIn !== '' && $checkOut !== '' && $checkOut === $checkIn) {
                throw new RuntimeException('Jam masuk dan jam pulang tidak boleh sama.');
            }
            if ($checkIn !== '' && $checkOut !== '' && $checkOut < $checkIn && $activeEmployeeMap[$employeeId] !== 'shift') {
                throw new RuntimeException('Jam pulang tidak boleh lebih awal dari jam masuk. Untuk shift lintas tengah malam, gunakan tipe karyawan Shift.');
            }

            $upsert->execute([
                'employee_id' => $employeeId,
                'attendance_date' => $postDate,
                'check_in' => $checkIn !== '' ? $checkIn . ':00' : null,
                'check_out' => $checkOut !== '' ? $checkOut . ':00' : null,
                'attendance_status' => $status,
                'notes' => $notes !== '' ? $notes : null,
                'recorded_by' => (int) ($user['id'] ?? 0),
            ]);
            $saved++;
        }
        $pdo->commit();
        if ($saved > 0) {
            log_activity($pdo, (int) ($user['id'] ?? 0), 'attendance_saved', "Menyimpan atau memperbarui {$saved} catatan absensi tanggal {$postDate}.");
            set_flash('success', "Berhasil menyimpan {$saved} catatan absensi untuk " . date('d-m-Y', strtotime($postDate)) . '.');
        } else {
            set_flash('warning', 'Belum ada status absensi yang dipilih. Pilih status pada minimal satu karyawan.');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', $exception instanceof RuntimeException ? $exception->getMessage() : 'Absensi gagal disimpan. Periksa data dan coba kembali.');
        error_log('Attendance save error: ' . $exception->getMessage());
    }

    redirect('attendance.php?' . http_build_query(['date' => $postDate, 'month' => $month, 'department' => $departmentId, 'q' => $search]));
}

$departments = $pdo->query('SELECT id, department_name FROM departments ORDER BY department_name')->fetchAll();
$where = ["e.employment_status = 'active'"];
$params = ['attendance_date' => $selectedDate];
if ($departmentId > 0) {
    $where[] = 'e.department_id = :department_id';
    $params['department_id'] = $departmentId;
}
if ($search !== '') {
    $where[] = '(e.full_name LIKE :search_name OR e.employee_code LIKE :search_code OR e.phone LIKE :search_phone)';
    $params['search_name'] = '%' . $search . '%';
    $params['search_code'] = '%' . $search . '%';
    $params['search_phone'] = '%' . $search . '%';
}
$listStatement = $pdo->prepare(
    'SELECT e.id, e.employee_code, e.full_name, e.employment_type, d.department_name,
            a.attendance_status, a.check_in, a.check_out, a.notes
     FROM employees e
     LEFT JOIN departments d ON d.id = e.department_id
     LEFT JOIN attendances a ON a.employee_id = e.id AND a.attendance_date = :attendance_date
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY e.full_name ASC'
);
$listStatement->execute($params);
$employees = $listStatement->fetchAll();

$summary = ['present' => 0, 'late' => 0, 'sick' => 0, 'leave' => 0, 'absent' => 0, 'recorded' => 0];
foreach ($employees as $employee) {
    $status = $employee['attendance_status'];
    if ($status && isset($summary[$status])) {
        $summary[$status]++;
        $summary['recorded']++;
    }
}
$summary['unrecorded'] = max(0, count($employees) - $summary['recorded']);

$monthStart = $month . '-01';
$monthEnd = date('Y-m-t', strtotime($monthStart));
$monthStatement = $pdo->prepare(
    "SELECT e.id, e.employee_code, e.full_name, d.department_name,
            SUM(CASE WHEN a.attendance_status = 'present' THEN 1 ELSE 0 END) AS present_days,
            SUM(CASE WHEN a.attendance_status = 'late' THEN 1 ELSE 0 END) AS late_days,
            SUM(CASE WHEN a.attendance_status = 'sick' THEN 1 ELSE 0 END) AS sick_days,
            SUM(CASE WHEN a.attendance_status = 'leave' THEN 1 ELSE 0 END) AS leave_days,
            SUM(CASE WHEN a.attendance_status = 'absent' THEN 1 ELSE 0 END) AS absent_days,
            COUNT(a.id) AS recorded_days
     FROM employees e
     LEFT JOIN departments d ON d.id = e.department_id
     LEFT JOIN attendances a ON a.employee_id = e.id AND a.attendance_date BETWEEN :month_start AND :month_end
     WHERE e.employment_status = 'active'
     GROUP BY e.id, e.employee_code, e.full_name, d.department_name
     ORDER BY e.full_name ASC"
);
$monthStatement->execute(['month_start' => $monthStart, 'month_end' => $monthEnd]);
$monthlyRows = $monthStatement->fetchAll();

$pageTitle = 'Absensi & Rekap';
$activeMenu = 'attendance';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div>
        <div class="eyebrow">MANAJEMEN KEHADIRAN</div>
        <h2>Absensi Karyawan</h2>
        <p>Catat kehadiran harian dan pantau rekapnya berdasarkan bulan.</p>
    </div>
    <div class="intro-date"><span>TANGGAL ABSENSI</span><strong><?= e(format_indonesian_date('d F Y', strtotime($selectedDate))) ?></strong></div>
</div>

<?php if (!$canManage): ?>
    <div class="notice-panel"><span class="notice-icon">i</span><div><strong>Mode lihat saja.</strong><p>Akun Anda dapat melihat rekap absensi. Pencatatan dan perubahan absensi hanya tersedia untuk HR atau Super Administrator.</p></div></div>
<?php endif; ?>

<div class="stats-grid attendance-stats">
    <article class="stat-card"><div class="stat-top"><span>Hadir</span><span class="stat-icon green-icon">✓</span></div><strong class="stat-value"><?= number_format($summary['present']) ?></strong><div class="stat-foot"><span class="stat-neutral">Status hadir pada tanggal ini</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Terlambat</span><span class="stat-icon gold-icon">◷</span></div><strong class="stat-value"><?= number_format($summary['late']) ?></strong><div class="stat-foot"><span class="stat-neutral">Dicatat sebagai terlambat</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Sakit / Cuti</span><span class="stat-icon blue-icon">＋</span></div><strong class="stat-value"><?= number_format($summary['sick'] + $summary['leave']) ?></strong><div class="stat-foot"><span class="stat-neutral">Sakit <?= $summary['sick'] ?> · Cuti/izin <?= $summary['leave'] ?></span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Belum dicatat</span><span class="stat-icon maroon-icon">!</span></div><strong class="stat-value"><?= number_format($summary['unrecorded']) ?></strong><div class="stat-foot"><span class="stat-neutral">Dari <?= number_format(count($employees)) ?> karyawan pada filter ini</span></div></article>
</div>

<section class="panel table-panel">
    <div class="panel-heading table-panel-heading">
        <div><h3>Input kehadiran harian</h3><p>Pilih status kehadiran setiap karyawan, lalu simpan sekaligus.</p></div>
        <span class="panel-label">DAILY ATTENDANCE</span>
    </div>
    <form class="filter-form attendance-filter" method="get" action="<?= e(url('attendance.php')) ?>">
        <label class="filter-date-field"><span>Tanggal</span><input type="date" name="date" value="<?= e($selectedDate) ?>"></label>
        <select name="department" aria-label="Filter divisi">
            <option value="0">Semua divisi</option>
            <?php foreach ($departments as $department): ?>
                <option value="<?= (int) $department['id'] ?>" <?= $departmentId === (int) $department['id'] ? 'selected' : '' ?>><?= e($department['department_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="search-box"><span>⌕</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Cari nama, kode, atau telepon..."></label>
        <input type="hidden" name="month" value="<?= e($month) ?>">
        <button class="button button-primary button-small" type="submit">Tampilkan</button>
        <a class="button button-outline button-small" href="<?= e(url('attendance.php')) ?>">Reset</a>
    </form>

    <?php if (!$employees): ?>
        <div class="empty-state table-empty"><span class="empty-icon">◷</span><strong>Belum ada karyawan aktif</strong><p>Tambahkan karyawan aktif atau ubah filter pencarian untuk mencatat kehadiran.</p><a class="button button-primary button-small" href="<?= e(url('employees.php')) ?>">Buka Data Karyawan</a></div>
    <?php else: ?>
        <form method="post" action="<?= e(url('attendance.php')) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="attendance_date" value="<?= e($selectedDate) ?>">
            <div class="table-wrap">
                <table class="data-table attendance-table">
                    <thead><tr><th>KARYAWAN</th><th>STATUS</th><th>JAM MASUK</th><th>JAM PULANG</th><th>CATATAN</th></tr></thead>
                    <tbody>
                    <?php foreach ($employees as $employee): ?>
                        <tr>
                            <td><div class="employee-cell"><span class="employee-avatar"><?= e(strtoupper(substr($employee['full_name'], 0, 1))) ?></span><span><strong><?= e($employee['full_name']) ?></strong><small><?= e($employee['employee_code']) ?> · <?= e($employee['department_name'] ?: 'Tanpa divisi') ?></small></span></div></td>
                            <td><select class="table-input attendance-status-select" name="attendance[<?= (int) $employee['id'] ?>][status]"><option value="">Belum dicatat</option><option value="present" <?= $employee['attendance_status'] === 'present' ? 'selected' : '' ?>>Hadir</option><option value="late" <?= $employee['attendance_status'] === 'late' ? 'selected' : '' ?>>Terlambat</option><option value="sick" <?= $employee['attendance_status'] === 'sick' ? 'selected' : '' ?>>Sakit</option><option value="leave" <?= $employee['attendance_status'] === 'leave' ? 'selected' : '' ?>>Cuti / Izin</option><option value="absent" <?= $employee['attendance_status'] === 'absent' ? 'selected' : '' ?>>Alfa</option></select></td>
                            <td><input class="table-input time-input" type="time" name="attendance[<?= (int) $employee['id'] ?>][check_in]" value="<?= e($employee['check_in'] ? substr($employee['check_in'], 0, 5) : '') ?>" aria-label="Jam masuk <?= e($employee['full_name']) ?>"></td>
                            <td><input class="table-input time-input" type="time" name="attendance[<?= (int) $employee['id'] ?>][check_out]" value="<?= e($employee['check_out'] ? substr($employee['check_out'], 0, 5) : '') ?>" aria-label="Jam pulang <?= e($employee['full_name']) ?>"></td>
                            <td><input class="table-input notes-input" type="text" maxlength="2000" name="attendance[<?= (int) $employee['id'] ?>][notes]" value="<?= e($employee['notes']) ?>" placeholder="Opsional" aria-label="Catatan <?= e($employee['full_name']) ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="attendance-form-footer">
                <p><strong>Catatan:</strong> Pilihan “Belum dicatat” tidak mengubah data absensi yang sudah ada. Status Hadir/Terlambat wajib memiliki jam masuk.</p>
                <?php if ($canManage): ?><button class="button button-primary" type="submit">Simpan Absensi</button><?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</section>

<section class="panel table-panel" id="rekap-bulanan">
    <div class="panel-heading table-panel-heading">
        <div><h3>Rekap kehadiran bulanan</h3><p>Jumlah hari yang sudah dicatat untuk setiap karyawan aktif. Hari kerja mengikuti data yang dimasukkan HR.</p></div>
        <span class="panel-label">MONTHLY RECAP</span>
    </div>
    <form class="filter-form month-filter" method="get" action="<?= e(url('attendance.php')) ?>#rekap-bulanan">
        <label class="filter-date-field"><span>Bulan rekap</span><input type="month" name="month" value="<?= e($month) ?>"></label>
        <input type="hidden" name="date" value="<?= e($selectedDate) ?>">
        <input type="hidden" name="department" value="<?= $departmentId ?>">
        <input type="hidden" name="q" value="<?= e($search) ?>">
        <button class="button button-primary button-small" type="submit">Lihat Rekap</button>
    </form>
    <?php if (!$monthlyRows): ?>
        <div class="empty-state table-empty"><span class="empty-icon">▦</span><strong>Belum ada data karyawan</strong><p>Rekap akan muncul setelah karyawan ditambahkan.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>KARYAWAN</th><th>HADIR</th><th>TERLAMBAT</th><th>SAKIT</th><th>CUTI / IZIN</th><th>ALFA</th><th>TOTAL DICATAT</th></tr></thead>
                <tbody>
                <?php foreach ($monthlyRows as $row): ?>
                    <tr>
                        <td><div class="employee-cell"><span class="employee-avatar"><?= e(strtoupper(substr($row['full_name'], 0, 1))) ?></span><span><strong><?= e($row['full_name']) ?></strong><small><?= e($row['employee_code']) ?> · <?= e($row['department_name'] ?: 'Tanpa divisi') ?></small></span></div></td>
                        <td><?= (int) $row['present_days'] ?></td><td><?= (int) $row['late_days'] ?></td><td><?= (int) $row['sick_days'] ?></td><td><?= (int) $row['leave_days'] ?></td><td><?= (int) $row['absent_days'] ?></td><td><strong><?= (int) $row['recorded_days'] ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
