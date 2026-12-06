<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_login();
require_roles(['super_admin', 'hr']);

$pdo = db();
$id = max(0, (int) ($_GET['id'] ?? $_POST['id'] ?? 0));
$isEdit = $id > 0;
$errors = [];
$departments = $pdo->query('SELECT id, department_name FROM departments ORDER BY department_name')->fetchAll();
$positions = $pdo->query('SELECT id, department_id, position_name, default_base_salary FROM positions ORDER BY position_name')->fetchAll();

$employee = [
    'employee_code' => '', 'full_name' => '', 'gender' => '', 'birth_date' => '', 'phone' => '', 'email' => '',
    'address' => '', 'department_id' => '', 'position_id' => '', 'employment_type' => 'monthly', 'join_date' => date('Y-m-d'),
    'bank_name' => '', 'bank_account_number' => '', 'bank_account_name' => '', 'base_salary' => '0',
    'employment_status' => 'active', 'salary_effective_date' => date('Y-m-d'),
];

if ($isEdit) {
    $statement = $pdo->prepare('SELECT * FROM employees WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $id]);
    $record = $statement->fetch();
    if (!$record) {
        set_flash('warning', 'Data karyawan tidak ditemukan.');
        redirect('employees.php');
    }
    $employee = array_merge($employee, $record);
    $employee['salary_effective_date'] = date('Y-m-d');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    }

    $fields = [
        'employee_code', 'full_name', 'gender', 'birth_date', 'phone', 'email', 'address', 'department_id', 'position_id',
        'employment_type', 'join_date', 'bank_name', 'bank_account_number', 'bank_account_name', 'base_salary',
        'employment_status', 'salary_effective_date'
    ];
    foreach ($fields as $field) {
        $employee[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    if ($employee['employee_code'] === '' || text_length($employee['employee_code']) > 30) $errors[] = 'Kode karyawan wajib diisi dan maksimal 30 karakter.';
    if ($employee['full_name'] === '' || text_length($employee['full_name']) > 150) $errors[] = 'Nama lengkap wajib diisi dan maksimal 150 karakter.';
    if (!in_array($employee['gender'], ['', 'male', 'female', 'other'], true)) $errors[] = 'Jenis kelamin tidak valid.';
    if (!valid_date_or_null($employee['birth_date'])) $errors[] = 'Tanggal lahir tidak valid.';
    if (!valid_date_or_null($employee['join_date'])) $errors[] = 'Tanggal masuk tidak valid.';
    if (!valid_date_or_null($employee['salary_effective_date'])) $errors[] = 'Tanggal berlaku gaji tidak valid.';
    if ($employee['email'] !== '' && !filter_var($employee['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
    if (!in_array($employee['employment_type'], ['monthly', 'daily', 'shift'], true)) $errors[] = 'Tipe karyawan tidak valid.';
    if (!in_array($employee['employment_status'], ['active', 'inactive', 'resigned'], true)) $errors[] = 'Status karyawan tidak valid.';
    if ($employee['base_salary'] === '' || !is_numeric($employee['base_salary']) || (float) $employee['base_salary'] < 0) $errors[] = 'Gaji pokok harus berupa angka dan tidak boleh negatif.';
    if ($isEdit && $employee['salary_effective_date'] === '') $errors[] = 'Tanggal berlaku gaji wajib diisi saat mengubah gaji pokok.';

    $departmentId = $employee['department_id'] !== '' ? (int) $employee['department_id'] : null;
    $positionId = $employee['position_id'] !== '' ? (int) $employee['position_id'] : null;

    if ($departmentId !== null) {
        $check = $pdo->prepare('SELECT COUNT(*) FROM departments WHERE id = :id');
        $check->execute(['id' => $departmentId]);
        if ((int) $check->fetchColumn() === 0) $errors[] = 'Divisi yang dipilih tidak ditemukan.';
    }
    if ($positionId !== null) {
        $check = $pdo->prepare('SELECT department_id FROM positions WHERE id = :id');
        $check->execute(['id' => $positionId]);
        $positionDepartment = $check->fetchColumn();
        if ($positionDepartment === false) {
            $errors[] = 'Jabatan yang dipilih tidak ditemukan.';
        } elseif ($positionDepartment !== null && $departmentId !== null && (int) $positionDepartment !== $departmentId) {
            $errors[] = 'Jabatan tersebut tidak terdaftar pada divisi yang dipilih.';
        }
    }

    if (!$errors) {
        $salary = round((float) $employee['base_salary'], 2);
        $payload = [
            'employee_code' => $employee['employee_code'], 'full_name' => $employee['full_name'],
            'gender' => $employee['gender'] !== '' ? $employee['gender'] : null,
            'birth_date' => $employee['birth_date'] !== '' ? $employee['birth_date'] : null,
            'phone' => $employee['phone'] !== '' ? $employee['phone'] : null,
            'email' => $employee['email'] !== '' ? $employee['email'] : null,
            'address' => $employee['address'] !== '' ? $employee['address'] : null,
            'department_id' => $departmentId, 'position_id' => $positionId,
            'employment_type' => $employee['employment_type'],
            'join_date' => $employee['join_date'] !== '' ? $employee['join_date'] : null,
            'bank_name' => $employee['bank_name'] !== '' ? $employee['bank_name'] : null,
            'bank_account_number' => $employee['bank_account_number'] !== '' ? $employee['bank_account_number'] : null,
            'bank_account_name' => $employee['bank_account_name'] !== '' ? $employee['bank_account_name'] : null,
            'base_salary' => $salary, 'employment_status' => $employee['employment_status'],
        ];

        try {
            $pdo->beginTransaction();
            if ($isEdit) {
                $oldSalaryStatement = $pdo->prepare('SELECT base_salary FROM employees WHERE id = :id FOR UPDATE');
                $oldSalaryStatement->execute(['id' => $id]);
                $oldSalary = (float) $oldSalaryStatement->fetchColumn();
                $sql = 'UPDATE employees SET employee_code=:employee_code, full_name=:full_name, gender=:gender, birth_date=:birth_date, phone=:phone, email=:email, address=:address, department_id=:department_id, position_id=:position_id, employment_type=:employment_type, join_date=:join_date, bank_name=:bank_name, bank_account_number=:bank_account_number, bank_account_name=:bank_account_name, base_salary=:base_salary, employment_status=:employment_status WHERE id=:id';
                $payload['id'] = $id;
                $pdo->prepare($sql)->execute($payload);
                if (abs($oldSalary - $salary) > 0.009) {
                    $history = $pdo->prepare('INSERT INTO employee_salary_histories (employee_id, base_salary, effective_date, notes, changed_by) VALUES (:employee_id, :base_salary, :effective_date, :notes, :changed_by)');
                    $history->execute([
                        'employee_id' => $id, 'base_salary' => $salary,
                        'effective_date' => $employee['salary_effective_date'],
                        'notes' => 'Perubahan gaji pokok melalui formulir data karyawan.',
                        'changed_by' => (int) current_user()['id'],
                    ]);
                }
                log_activity($pdo, (int) current_user()['id'], 'employee_updated', 'Memperbarui data karyawan ' . $employee['full_name'] . '.');
            } else {
                $sql = 'INSERT INTO employees (employee_code, full_name, gender, birth_date, phone, email, address, department_id, position_id, employment_type, join_date, bank_name, bank_account_number, bank_account_name, base_salary, employment_status) VALUES (:employee_code, :full_name, :gender, :birth_date, :phone, :email, :address, :department_id, :position_id, :employment_type, :join_date, :bank_name, :bank_account_number, :bank_account_name, :base_salary, :employment_status)';
                $pdo->prepare($sql)->execute($payload);
                $newId = (int) $pdo->lastInsertId();
                $history = $pdo->prepare('INSERT INTO employee_salary_histories (employee_id, base_salary, effective_date, notes, changed_by) VALUES (:employee_id, :base_salary, :effective_date, :notes, :changed_by)');
                $history->execute([
                    'employee_id' => $newId, 'base_salary' => $salary,
                    'effective_date' => $employee['join_date'] !== '' ? $employee['join_date'] : date('Y-m-d'),
                    'notes' => 'Gaji pokok awal saat karyawan didaftarkan.',
                    'changed_by' => (int) current_user()['id'],
                ]);
                log_activity($pdo, (int) current_user()['id'], 'employee_created', 'Menambahkan karyawan ' . $employee['full_name'] . '.');
            }
            $pdo->commit();
            set_flash('success', $isEdit ? 'Perubahan data karyawan berhasil disimpan.' : 'Karyawan baru berhasil ditambahkan.');
            redirect('employees.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($exception->getCode() === '23000') {
                $errors[] = 'Kode karyawan sudah digunakan. Gunakan kode yang berbeda.';
            } else {
                error_log('Employee save error: ' . $exception->getMessage());
                $errors[] = 'Data belum dapat disimpan. Periksa koneksi database dan struktur tabel.';
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Employee save error: ' . $exception->getMessage());
            $errors[] = 'Terjadi kesalahan saat menyimpan data.';
        }
    }
}

$pageTitle = $isEdit ? 'Edit Karyawan' : 'Tambah Karyawan';
$activeMenu = 'employees';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">MANAJEMEN SDM</div><h2><?= $isEdit ? 'Perbarui data karyawan' : 'Tambah karyawan baru' ?></h2><p>Isi informasi secara lengkap. Kolom bertanda * wajib diisi.</p></div>
    <a class="button button-outline" href="<?= e(url('employees.php')) ?>">← Kembali ke daftar</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger"><strong>Periksa kembali formulir:</strong><ul class="form-error-list"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if (!$departments): ?>
    <div class="notice-panel"><span class="notice-icon">i</span><div><strong>Divisi belum dibuat.</strong><p>Data karyawan tetap dapat disimpan tanpa divisi dan jabatan, tetapi sebaiknya buat struktur organisasi terlebih dahulu melalui <a class="inline-link" href="<?= e(url('departments.php')) ?>">menu Divisi &amp; Jabatan</a>.</p></div></div>
<?php endif; ?>

<form class="form-page" method="post" action="<?= e(url('employee_form.php' . ($isEdit ? '?id=' . $id : ''))) ?>">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <section class="panel form-section">
        <div class="form-section-heading"><span class="form-section-icon">♙</span><div><h3>Informasi pribadi</h3><p>Identitas dasar untuk administrasi karyawan.</p></div></div>
        <div class="form-grid">
            <label class="form-field"><span>Kode karyawan <b>*</b></span><input type="text" name="employee_code" maxlength="30" required value="<?= e($employee['employee_code']) ?>" placeholder="Contoh: EMP-0001"><small>Kode harus unik dan digunakan sebagai identitas internal.</small></label>
            <label class="form-field"><span>Nama lengkap <b>*</b></span><input type="text" name="full_name" maxlength="150" required value="<?= e($employee['full_name']) ?>" placeholder="Masukkan nama sesuai identitas"></label>
            <label class="form-field"><span>Jenis kelamin</span><select name="gender"><option value="">Pilih jenis kelamin</option><option value="male" <?= $employee['gender'] === 'male' ? 'selected' : '' ?>>Laki-laki</option><option value="female" <?= $employee['gender'] === 'female' ? 'selected' : '' ?>>Perempuan</option><option value="other" <?= $employee['gender'] === 'other' ? 'selected' : '' ?>>Lainnya</option></select></label>
            <label class="form-field"><span>Tanggal lahir</span><input type="date" name="birth_date" value="<?= e($employee['birth_date']) ?>"></label>
            <label class="form-field"><span>Nomor telepon</span><input type="tel" name="phone" maxlength="30" value="<?= e($employee['phone']) ?>" placeholder="08xxxxxxxxxx"></label>
            <label class="form-field"><span>Email</span><input type="email" name="email" maxlength="150" value="<?= e($employee['email']) ?>" placeholder="nama@email.com"></label>
            <label class="form-field form-field-wide"><span>Alamat</span><textarea name="address" rows="3" placeholder="Alamat lengkap karyawan"><?= e($employee['address']) ?></textarea></label>
        </div>
    </section>

    <section class="panel form-section">
        <div class="form-section-heading"><span class="form-section-icon navy-form-icon">▤</span><div><h3>Informasi pekerjaan</h3><p>Divisi, jabatan, tipe kerja, dan status kepegawaian.</p></div></div>
        <div class="form-grid">
            <label class="form-field"><span>Divisi</span><select name="department_id" id="departmentSelect"><option value="">Pilih divisi</option><?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>" <?= (string) $employee['department_id'] === (string) $department['id'] ? 'selected' : '' ?>><?= e($department['department_name']) ?></option><?php endforeach; ?></select></label>
            <label class="form-field"><span>Jabatan</span><select name="position_id" id="positionSelect"><option value="">Pilih jabatan</option><?php foreach ($positions as $position): ?><option value="<?= (int) $position['id'] ?>" data-department="<?= (int) ($position['department_id'] ?? 0) ?>" data-salary="<?= e($position['default_base_salary']) ?>" <?= (string) $employee['position_id'] === (string) $position['id'] ? 'selected' : '' ?>><?= e($position['position_name']) ?></option><?php endforeach; ?></select><small>Pilihan jabatan mengikuti divisi yang dipilih.</small></label>
            <label class="form-field"><span>Tipe karyawan <b>*</b></span><select name="employment_type" required><option value="monthly" <?= $employee['employment_type'] === 'monthly' ? 'selected' : '' ?>>Bulanan</option><option value="daily" <?= $employee['employment_type'] === 'daily' ? 'selected' : '' ?>>Harian</option><option value="shift" <?= $employee['employment_type'] === 'shift' ? 'selected' : '' ?>>Shift</option></select></label>
            <label class="form-field"><span>Tanggal masuk</span><input type="date" name="join_date" value="<?= e($employee['join_date']) ?>"></label>
            <label class="form-field"><span>Status karyawan <b>*</b></span><select name="employment_status" required><option value="active" <?= $employee['employment_status'] === 'active' ? 'selected' : '' ?>>Aktif</option><option value="inactive" <?= $employee['employment_status'] === 'inactive' ? 'selected' : '' ?>>Nonaktif</option><option value="resigned" <?= $employee['employment_status'] === 'resigned' ? 'selected' : '' ?>>Resign</option></select></label>
        </div>
    </section>

    <section class="panel form-section">
        <div class="form-section-heading"><span class="form-section-icon gold-form-icon">Rp</span><div><h3>Informasi gaji dan rekening</h3><p>Data ini bersifat terbatas dan digunakan dalam proses penggajian.</p></div></div>
        <div class="form-grid">
            <label class="form-field"><span>Gaji pokok (Rp) <b>*</b></span><input type="number" name="base_salary" id="baseSalary" min="0" step="1000" required value="<?= e($employee['base_salary']) ?>" placeholder="Contoh: 5000000"></label>
            <label class="form-field"><span>Tanggal berlaku gaji</span><input type="date" name="salary_effective_date" value="<?= e($employee['salary_effective_date']) ?>" <?= $isEdit ? '' : 'disabled' ?>><small>Diisi dan dicatat sebagai riwayat jika gaji pokok berubah.</small></label>
            <label class="form-field"><span>Nama bank</span><input type="text" name="bank_name" maxlength="100" value="<?= e($employee['bank_name']) ?>" placeholder="Contoh: BCA, BRI, Mandiri"></label>
            <label class="form-field"><span>Nomor rekening</span><input type="text" name="bank_account_number" maxlength="80" value="<?= e($employee['bank_account_number']) ?>" placeholder="Nomor rekening karyawan"></label>
            <label class="form-field"><span>Nama pemilik rekening</span><input type="text" name="bank_account_name" maxlength="150" value="<?= e($employee['bank_account_name']) ?>" placeholder="Sesuai buku rekening"></label>
        </div>
        <div class="security-note"><span>ⓘ</span> Pastikan data rekening benar. Pada aplikasi produksi, akses ke informasi rekening perlu dibatasi hanya untuk petugas yang berwenang.</div>
    </section>

    <div class="form-actions"><a class="button button-outline" href="<?= e(url('employees.php')) ?>">Batal</a><button class="button button-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Karyawan' ?> <span>→</span></button></div>
</form>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
