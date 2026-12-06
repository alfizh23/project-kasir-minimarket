<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_login();
require_roles(['super_admin', 'hr']);

$pdo = db();
$errors = [];
$editingDepartment = null;
$editingPosition = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.');
        redirect('departments.php');
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save_department') {
        $id = (int) ($_POST['department_id'] ?? 0);
        $code = strtoupper(trim((string) ($_POST['department_code'] ?? '')));
        $name = trim((string) ($_POST['department_name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));

        if ($code === '' || text_length($code) > 20) $errors[] = 'Kode divisi wajib diisi dan maksimal 20 karakter.';
        if ($name === '' || text_length($name) > 100) $errors[] = 'Nama divisi wajib diisi dan maksimal 100 karakter.';

        if (!$errors) {
            try {
                if ($id > 0) {
                    $statement = $pdo->prepare('UPDATE departments SET department_code=:code, department_name=:name, description=:description WHERE id=:id');
                    $statement->execute(['code' => $code, 'name' => $name, 'description' => $description ?: null, 'id' => $id]);
                    log_activity($pdo, (int) current_user()['id'], 'department_updated', 'Memperbarui divisi ' . $name . '.');
                    set_flash('success', 'Data divisi berhasil diperbarui.');
                } else {
                    $statement = $pdo->prepare('INSERT INTO departments (department_code, department_name, description) VALUES (:code, :name, :description)');
                    $statement->execute(['code' => $code, 'name' => $name, 'description' => $description ?: null]);
                    log_activity($pdo, (int) current_user()['id'], 'department_created', 'Menambahkan divisi ' . $name . '.');
                    set_flash('success', 'Divisi baru berhasil ditambahkan.');
                }
                redirect('departments.php');
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') $errors[] = 'Kode divisi sudah digunakan. Gunakan kode lain.';
                else {
                    error_log('Department save error: ' . $exception->getMessage());
                    $errors[] = 'Divisi belum dapat disimpan. Periksa database.';
                }
            }
        }
        $editingDepartment = ['id' => $id, 'department_code' => $code, 'department_name' => $name, 'description' => $description];
    } elseif ($action === 'delete_department') {
        $id = (int) ($_POST['department_id'] ?? 0);
        $check = $pdo->prepare('SELECT (SELECT COUNT(*) FROM employees WHERE department_id=:id) + (SELECT COUNT(*) FROM positions WHERE department_id=:id2)');
        $check->execute(['id' => $id, 'id2' => $id]);
        if ((int) $check->fetchColumn() > 0) {
            set_flash('warning', 'Divisi tidak dapat dihapus karena masih digunakan oleh karyawan atau jabatan. Pindahkan data terkait terlebih dahulu.');
        } else {
            $delete = $pdo->prepare('DELETE FROM departments WHERE id=:id');
            $delete->execute(['id' => $id]);
            log_activity($pdo, (int) current_user()['id'], 'department_deleted', 'Menghapus divisi ID ' . $id . '.');
            set_flash('success', 'Divisi berhasil dihapus.');
        }
        redirect('departments.php');
    } elseif ($action === 'save_position') {
        $id = (int) ($_POST['position_id'] ?? 0);
        $departmentId = ($_POST['position_department_id'] ?? '') !== '' ? (int) $_POST['position_department_id'] : null;
        $name = trim((string) ($_POST['position_name'] ?? ''));
        $salaryRaw = trim((string) ($_POST['default_base_salary'] ?? '0'));
        $description = trim((string) ($_POST['position_description'] ?? ''));

        if ($name === '' || text_length($name) > 100) $errors[] = 'Nama jabatan wajib diisi dan maksimal 100 karakter.';
        if ($salaryRaw === '' || !is_numeric($salaryRaw) || (float) $salaryRaw < 0) $errors[] = 'Gaji acuan harus berupa angka dan tidak boleh negatif.';
        if ($departmentId !== null) {
            $check = $pdo->prepare('SELECT COUNT(*) FROM departments WHERE id=:id');
            $check->execute(['id' => $departmentId]);
            if ((int) $check->fetchColumn() === 0) $errors[] = 'Divisi yang dipilih tidak ditemukan.';
        }

        if (!$errors) {
            try {
                if ($id > 0) {
                    $statement = $pdo->prepare('UPDATE positions SET department_id=:department_id, position_name=:name, default_base_salary=:salary, description=:description WHERE id=:id');
                    $statement->execute(['department_id' => $departmentId, 'name' => $name, 'salary' => (float) $salaryRaw, 'description' => $description ?: null, 'id' => $id]);
                    log_activity($pdo, (int) current_user()['id'], 'position_updated', 'Memperbarui jabatan ' . $name . '.');
                    set_flash('success', 'Data jabatan berhasil diperbarui.');
                } else {
                    $statement = $pdo->prepare('INSERT INTO positions (department_id, position_name, default_base_salary, description) VALUES (:department_id, :name, :salary, :description)');
                    $statement->execute(['department_id' => $departmentId, 'name' => $name, 'salary' => (float) $salaryRaw, 'description' => $description ?: null]);
                    log_activity($pdo, (int) current_user()['id'], 'position_created', 'Menambahkan jabatan ' . $name . '.');
                    set_flash('success', 'Jabatan baru berhasil ditambahkan.');
                }
                redirect('departments.php');
            } catch (PDOException $exception) {
                error_log('Position save error: ' . $exception->getMessage());
                $errors[] = 'Jabatan belum dapat disimpan. Periksa database.';
            }
        }
        $editingPosition = ['id' => $id, 'department_id' => $departmentId, 'position_name' => $name, 'default_base_salary' => $salaryRaw, 'description' => $description];
    } elseif ($action === 'delete_position') {
        $id = (int) ($_POST['position_id'] ?? 0);
        $check = $pdo->prepare('SELECT COUNT(*) FROM employees WHERE position_id=:id');
        $check->execute(['id' => $id]);
        if ((int) $check->fetchColumn() > 0) {
            set_flash('warning', 'Jabatan tidak dapat dihapus karena masih digunakan oleh karyawan. Ubah jabatan karyawan terlebih dahulu.');
        } else {
            $delete = $pdo->prepare('DELETE FROM positions WHERE id=:id');
            $delete->execute(['id' => $id]);
            log_activity($pdo, (int) current_user()['id'], 'position_deleted', 'Menghapus jabatan ID ' . $id . '.');
            set_flash('success', 'Jabatan berhasil dihapus.');
        }
        redirect('departments.php');
    } else {
        set_flash('danger', 'Perintah tidak dikenali.');
        redirect('departments.php');
    }
}

if (!$editingDepartment && isset($_GET['edit_department'])) {
    $statement = $pdo->prepare('SELECT * FROM departments WHERE id=:id');
    $statement->execute(['id' => (int) $_GET['edit_department']]);
    $editingDepartment = $statement->fetch() ?: null;
}
if (!$editingPosition && isset($_GET['edit_position'])) {
    $statement = $pdo->prepare('SELECT * FROM positions WHERE id=:id');
    $statement->execute(['id' => (int) $_GET['edit_position']]);
    $editingPosition = $statement->fetch() ?: null;
}

$departments = $pdo->query(
    'SELECT d.*, COUNT(DISTINCT e.id) AS employee_count, COUNT(DISTINCT p.id) AS position_count
     FROM departments d
     LEFT JOIN employees e ON e.department_id = d.id
     LEFT JOIN positions p ON p.department_id = d.id
     GROUP BY d.id ORDER BY d.department_name'
)->fetchAll();
$positions = $pdo->query(
    'SELECT p.*, d.department_name, COUNT(e.id) AS employee_count
     FROM positions p
     LEFT JOIN departments d ON d.id = p.department_id
     LEFT JOIN employees e ON e.position_id = p.id
     GROUP BY p.id ORDER BY d.department_name, p.position_name'
)->fetchAll();

$pageTitle = 'Divisi & Jabatan';
$activeMenu = 'departments';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">STRUKTUR ORGANISASI</div><h2>Divisi &amp; Jabatan</h2><p>Buat struktur organisasi terlebih dahulu agar data karyawan lebih rapi.</p></div>
    <a class="button button-outline" href="<?= e(url('employees.php')) ?>">Lihat Data Karyawan →</a>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><strong>Periksa kembali:</strong><ul class="form-error-list"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<div class="structure-grid">
    <section class="panel structure-form-panel">
        <div class="panel-heading"><div><h3><?= $editingDepartment ? 'Edit Divisi' : 'Tambah Divisi' ?></h3><p>Contoh: HRD, Finance, Operasional.</p></div><span class="form-section-icon">▤</span></div>
        <form method="post" class="compact-form" action="<?= e(url('departments.php')) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_department">
            <input type="hidden" name="department_id" value="<?= (int) ($editingDepartment['id'] ?? 0) ?>">
            <label class="form-field"><span>Kode divisi <b>*</b></span><input type="text" name="department_code" maxlength="20" required placeholder="Contoh: HRD" value="<?= e($editingDepartment['department_code'] ?? '') ?>"></label>
            <label class="form-field"><span>Nama divisi <b>*</b></span><input type="text" name="department_name" maxlength="100" required placeholder="Contoh: Human Resources" value="<?= e($editingDepartment['department_name'] ?? '') ?>"></label>
            <label class="form-field"><span>Keterangan</span><textarea name="description" rows="2" placeholder="Penjelasan singkat divisi"><?= e($editingDepartment['description'] ?? '') ?></textarea></label>
            <div class="compact-form-actions"><button class="button button-primary button-small" type="submit"><?= $editingDepartment ? 'Simpan Divisi' : '＋ Tambah Divisi' ?></button><?php if ($editingDepartment): ?><a class="button button-outline button-small" href="<?= e(url('departments.php')) ?>">Batal Edit</a><?php endif; ?></div>
        </form>
    </section>

    <section class="panel structure-form-panel">
        <div class="panel-heading"><div><h3><?= $editingPosition ? 'Edit Jabatan' : 'Tambah Jabatan' ?></h3><p>Tentukan divisi dan gaji acuan jabatan.</p></div><span class="form-section-icon navy-form-icon">♙</span></div>
        <form method="post" class="compact-form" action="<?= e(url('departments.php')) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_position">
            <input type="hidden" name="position_id" value="<?= (int) ($editingPosition['id'] ?? 0) ?>">
            <label class="form-field"><span>Divisi</span><select name="position_department_id"><option value="">Jabatan umum / belum ditentukan</option><?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>" <?= (string) ($editingPosition['department_id'] ?? '') === (string) $department['id'] ? 'selected' : '' ?>><?= e($department['department_name']) ?></option><?php endforeach; ?></select></label>
            <label class="form-field"><span>Nama jabatan <b>*</b></span><input type="text" name="position_name" maxlength="100" required placeholder="Contoh: Staff Administrasi" value="<?= e($editingPosition['position_name'] ?? '') ?>"></label>
            <label class="form-field"><span>Gaji pokok acuan (Rp)</span><input type="number" name="default_base_salary" min="0" step="1000" value="<?= e($editingPosition['default_base_salary'] ?? '0') ?>" required></label>
            <label class="form-field"><span>Keterangan</span><textarea name="position_description" rows="2" placeholder="Penjelasan singkat jabatan"><?= e($editingPosition['description'] ?? '') ?></textarea></label>
            <div class="compact-form-actions"><button class="button button-primary button-small" type="submit"><?= $editingPosition ? 'Simpan Jabatan' : '＋ Tambah Jabatan' ?></button><?php if ($editingPosition): ?><a class="button button-outline button-small" href="<?= e(url('departments.php')) ?>">Batal Edit</a><?php endif; ?></div>
        </form>
    </section>
</div>

<section class="panel table-panel structure-list-panel">
    <div class="panel-heading"><div><h3>Daftar divisi</h3><p><?= count($departments) ?> divisi terdaftar.</p></div><span class="panel-label">DEPARTMENTS</span></div>
    <?php if (!$departments): ?><div class="empty-state table-empty"><span class="empty-icon">▤</span><strong>Belum ada divisi</strong><p>Tambahkan divisi menggunakan formulir di atas.</p></div><?php else: ?>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>KODE</th><th>NAMA DIVISI</th><th>JUMLAH JABATAN</th><th>JUMLAH KARYAWAN</th><th class="text-right">AKSI</th></tr></thead><tbody>
        <?php foreach ($departments as $department): ?><tr><td><span class="code-pill"><?= e($department['department_code']) ?></span></td><td><strong class="table-primary-text"><?= e($department['department_name']) ?></strong><small class="table-subtext"><?= e($department['description'] ?: 'Tidak ada keterangan') ?></small></td><td><?= (int) $department['position_count'] ?></td><td><?= (int) $department['employee_count'] ?></td><td><div class="row-actions"><a class="action-button" href="?edit_department=<?= (int) $department['id'] ?>">Edit</a><form method="post" action="<?= e(url('departments.php')) ?>" onsubmit="return confirm('Hapus divisi ini? Divisi yang masih dipakai tidak dapat dihapus.');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_department"><input type="hidden" name="department_id" value="<?= (int) $department['id'] ?>"><button class="action-button action-danger" type="submit">Hapus</button></form></div></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>

<section class="panel table-panel structure-list-panel">
    <div class="panel-heading"><div><h3>Daftar jabatan</h3><p><?= count($positions) ?> jabatan terdaftar. Gaji acuan hanya nilai awal yang dapat disesuaikan pada masing-masing karyawan.</p></div><span class="panel-label">POSITIONS</span></div>
    <?php if (!$positions): ?><div class="empty-state table-empty"><span class="empty-icon">♙</span><strong>Belum ada jabatan</strong><p>Tambahkan jabatan menggunakan formulir di atas.</p></div><?php else: ?>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>NAMA JABATAN</th><th>DIVISI</th><th>GAJI ACUAN</th><th>JUMLAH KARYAWAN</th><th class="text-right">AKSI</th></tr></thead><tbody>
        <?php foreach ($positions as $position): ?><tr><td><strong class="table-primary-text"><?= e($position['position_name']) ?></strong><small class="table-subtext"><?= e($position['description'] ?: 'Tidak ada keterangan') ?></small></td><td><?= e($position['department_name'] ?: 'Umum') ?></td><td><strong class="salary-text"><?= e(format_rupiah($position['default_base_salary'])) ?></strong></td><td><?= (int) $position['employee_count'] ?></td><td><div class="row-actions"><a class="action-button" href="?edit_position=<?= (int) $position['id'] ?>">Edit</a><form method="post" action="<?= e(url('departments.php')) ?>" onsubmit="return confirm('Hapus jabatan ini? Jabatan yang masih dipakai tidak dapat dihapus.');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_position"><input type="hidden" name="position_id" value="<?= (int) $position['id'] ?>"><button class="action-button action-danger" type="submit">Hapus</button></form></div></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
