<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_login();
require_roles(['super_admin', 'hr']);

$pdo = db();
$search = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? 'all');
$departmentId = (int) ($_GET['department'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$allowedStatuses = ['active', 'inactive', 'resigned'];

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(e.employee_code LIKE :search_code OR e.full_name LIKE :search_name OR e.email LIKE :search_email OR e.phone LIKE :search_phone)';
    $like = '%' . $search . '%';
    $params['search_code'] = $like;
    $params['search_name'] = $like;
    $params['search_email'] = $like;
    $params['search_phone'] = $like;
}
if (in_array($status, $allowedStatuses, true)) {
    $where[] = 'e.employment_status = :status';
    $params['status'] = $status;
} else {
    $status = 'all';
}
if ($departmentId > 0) {
    $where[] = 'e.department_id = :department_id';
    $params['department_id'] = $departmentId;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStatement = $pdo->prepare("SELECT COUNT(*) FROM employees e $whereSql");
$countStatement->execute($params);
$totalRows = (int) $countStatement->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$listStatement = $pdo->prepare(
    "SELECT e.*, d.department_name, p.position_name
     FROM employees e
     LEFT JOIN departments d ON d.id = e.department_id
     LEFT JOIN positions p ON p.id = e.position_id
     $whereSql
     ORDER BY e.created_at DESC, e.id DESC
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $key => $value) {
    $listStatement->bindValue(':' . $key, $value);
}
$listStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStatement->execute();
$employees = $listStatement->fetchAll();
$departments = $pdo->query('SELECT id, department_name FROM departments ORDER BY department_name')->fetchAll();
$activeCount = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE employment_status = 'active'")->fetchColumn();
$inactiveCount = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE employment_status IN ('inactive', 'resigned')")->fetchColumn();

$pageTitle = 'Data Karyawan';
$activeMenu = 'employees';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div>
        <div class="eyebrow">MANAJEMEN SDM</div>
        <h2>Data Karyawan</h2>
        <p>Kelola identitas, informasi pekerjaan, dan gaji pokok karyawan perusahaan.</p>
    </div>
    <a class="button button-primary" href="<?= e(url('employee_form.php')) ?>"><span>＋</span> Tambah Karyawan</a>
</div>

<div class="stats-grid employee-summary">
    <article class="stat-card"><div class="stat-top"><span>Total data ditemukan</span><span class="stat-icon navy-icon">♙</span></div><strong class="stat-value"><?= number_format($totalRows, 0, ',', '.') ?></strong><div class="stat-foot"><span class="stat-neutral">Sesuai pencarian dan filter</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Karyawan aktif</span><span class="stat-icon maroon-icon">✓</span></div><strong class="stat-value"><?= number_format($activeCount, 0, ',', '.') ?></strong><div class="stat-foot"><span class="stat-neutral">Status kerja aktif</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Nonaktif / resign</span><span class="stat-icon gold-icon">◷</span></div><strong class="stat-value"><?= number_format($inactiveCount, 0, ',', '.') ?></strong><div class="stat-foot"><span class="stat-neutral">Tetap disimpan untuk riwayat</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Divisi tersedia</span><span class="stat-icon blue-icon">▤</span></div><strong class="stat-value"><?= count($departments) ?></strong><div class="stat-foot"><span class="stat-neutral"><a href="<?= e(url('departments.php')) ?>" class="inline-link">Kelola divisi & jabatan</a></span></div></article>
</div>

<section class="panel table-panel">
    <div class="panel-heading table-panel-heading">
        <div><h3>Daftar karyawan</h3><p>Data tersimpan langsung di database web_payroll.</p></div>
        <span class="panel-label">EMPLOYEE MASTER</span>
    </div>
    <form class="filter-form" method="get" action="<?= e(url('employees.php')) ?>">
        <label class="search-box"><span>⌕</span><input type="search" name="q" value="<?= e($search) ?>" placeholder="Cari nama, kode, email, atau telepon..."></label>
        <select name="department" aria-label="Filter divisi">
            <option value="0">Semua divisi</option>
            <?php foreach ($departments as $department): ?>
                <option value="<?= (int) $department['id'] ?>" <?= $departmentId === (int) $department['id'] ? 'selected' : '' ?>><?= e($department['department_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="status" aria-label="Filter status">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua status</option>
            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
            <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
            <option value="resigned" <?= $status === 'resigned' ? 'selected' : '' ?>>Resign</option>
        </select>
        <button class="button button-primary button-small" type="submit">Terapkan</button>
        <a class="button button-outline button-small" href="<?= e(url('employees.php')) ?>">Reset</a>
    </form>

    <?php if (!$employees): ?>
        <div class="empty-state table-empty">
            <span class="empty-icon">♙</span>
            <strong><?= $search !== '' || $departmentId > 0 || $status !== 'all' ? 'Data tidak ditemukan' : 'Belum ada data karyawan' ?></strong>
            <p><?= $search !== '' || $departmentId > 0 || $status !== 'all' ? 'Coba ubah kata kunci atau filter pencarian.' : 'Mulai dengan menambahkan data karyawan pertama perusahaan.' ?></p>
            <?php if ($search === '' && $departmentId === 0 && $status === 'all'): ?>
                <a class="button button-primary button-small" href="<?= e(url('employee_form.php')) ?>">＋ Tambah Karyawan Pertama</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>KARYAWAN</th><th>DIVISI & JABATAN</th><th>TIPE KERJA</th><th>GAJI POKOK</th><th>STATUS</th><th class="text-right">AKSI</th></tr></thead>
                <tbody>
                <?php foreach ($employees as $employee): ?>
                    <tr>
                        <td>
                            <div class="employee-cell">
                                <span class="employee-avatar"><?= e(strtoupper(substr($employee['full_name'], 0, 1))) ?></span>
                                <span><strong><?= e($employee['full_name']) ?></strong><small><?= e($employee['employee_code']) ?><?= $employee['email'] ? ' · ' . e($employee['email']) : '' ?></small></span>
                            </div>
                        </td>
                        <td><strong class="table-primary-text"><?= e($employee['department_name'] ?: 'Belum ditentukan') ?></strong><small class="table-subtext"><?= e($employee['position_name'] ?: 'Jabatan belum ditentukan') ?></small></td>
                        <td><?= e(match ($employee['employment_type']) { 'daily' => 'Harian', 'shift' => 'Shift', default => 'Bulanan' }) ?></td>
                        <td><strong class="salary-text"><?= e(format_rupiah($employee['base_salary'])) ?></strong></td>
                        <td><span class="status-pill status-<?= e($employee['employment_status']) ?>"><?= e(match ($employee['employment_status']) { 'inactive' => 'Nonaktif', 'resigned' => 'Resign', default => 'Aktif' }) ?></span></td>
                        <td>
                            <div class="row-actions">
                                <a class="action-button" href="<?= e(url('employee_form.php?id=' . (int) $employee['id'])) ?>">Edit</a>
                                <?php if ($employee['employment_status'] === 'active'): ?>
                                    <form method="post" action="<?= e(url('employee_status.php')) ?>" onsubmit="return confirm('Nonaktifkan karyawan ini? Riwayatnya tetap disimpan.');">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="employee_id" value="<?= (int) $employee['id'] ?>">
                                        <input type="hidden" name="new_status" value="inactive">
                                        <button class="action-button action-muted" type="submit">Nonaktifkan</button>
                                    </form>
                                <?php elseif ($employee['employment_status'] === 'inactive'): ?>
                                    <form method="post" action="<?= e(url('employee_status.php')) ?>" onsubmit="return confirm('Aktifkan kembali karyawan ini?');">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="employee_id" value="<?= (int) $employee['id'] ?>">
                                        <input type="hidden" name="new_status" value="active">
                                        <button class="action-button action-muted" type="submit">Aktifkan</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="table-pagination">
            <span>Menampilkan <?= number_format(min($totalRows, $offset + 1), 0, ',', '.') ?>–<?= number_format(min($totalRows, $offset + count($employees)), 0, ',', '.') ?> dari <?= number_format($totalRows, 0, ',', '.') ?> data</span>
            <div class="pagination-actions">
                <?php if ($page > 1): ?>
                    <a class="pagination-button" href="?<?= e(http_build_query(['q' => $search, 'status' => $status, 'department' => $departmentId, 'page' => $page - 1])) ?>">‹ Sebelumnya</a>
                <?php endif; ?>
                <span>Halaman <?= $page ?> / <?= $totalPages ?></span>
                <?php if ($page < $totalPages): ?>
                    <a class="pagination-button" href="?<?= e(http_build_query(['q' => $search, 'status' => $status, 'department' => $departmentId, 'page' => $page + 1])) ?>">Berikutnya ›</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
