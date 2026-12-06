<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/payroll_helpers.php';
require_login();
require_roles(['super_admin', 'hr']);

$pdo = db();
$user = current_user();
$allowedTypes = ['earning', 'deduction'];
$allowedCalculations = ['fixed', 'percentage'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        exit('Token keamanan tidak valid. Muat ulang halaman dan coba kembali.');
    }

    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            $id = max(0, (int) ($_POST['component_id'] ?? 0));
            $name = trim((string) ($_POST['component_name'] ?? ''));
            $type = (string) ($_POST['component_type'] ?? 'earning');
            $calculation = (string) ($_POST['calculation_type'] ?? 'fixed');
            $amountRaw = trim((string) ($_POST['default_amount'] ?? '0'));
            $taxable = ($type === 'earning' && isset($_POST['is_taxable'])) ? 1 : 0;

            if ($name === '' || text_length($name) > 100) {
                throw new RuntimeException('Nama komponen wajib diisi dan maksimal 100 karakter.');
            }
            if (!in_array($type, $allowedTypes, true) || !in_array($calculation, $allowedCalculations, true)) {
                throw new RuntimeException('Jenis atau metode perhitungan komponen tidak valid.');
            }
            if ($amountRaw === '' || !is_numeric($amountRaw) || (float) $amountRaw < 0) {
                throw new RuntimeException('Nilai default harus berupa angka nol atau lebih.');
            }
            $amount = round((float) $amountRaw, 2);
            if ($calculation === 'percentage' && $amount > 100) {
                throw new RuntimeException('Persentase tidak boleh lebih dari 100%.');
            }

            if ($id > 0) {
                $statement = $pdo->prepare('UPDATE salary_components SET component_name=:name, component_type=:type, calculation_type=:calculation, default_amount=:amount, is_taxable=:taxable WHERE id=:id');
                $statement->execute(['name' => $name, 'type' => $type, 'calculation' => $calculation, 'amount' => $amount, 'taxable' => $taxable, 'id' => $id]);
                log_activity($pdo, (int) $user['id'], 'salary_component_updated', 'Mengubah komponen gaji: ' . $name);
                set_flash('success', 'Komponen gaji berhasil diperbarui.');
            } else {
                $statement = $pdo->prepare('INSERT INTO salary_components (component_name, component_type, calculation_type, default_amount, is_taxable, is_active) VALUES (:name, :type, :calculation, :amount, :taxable, 1)');
                $statement->execute(['name' => $name, 'type' => $type, 'calculation' => $calculation, 'amount' => $amount, 'taxable' => $taxable]);
                log_activity($pdo, (int) $user['id'], 'salary_component_created', 'Menambahkan komponen gaji: ' . $name);
                set_flash('success', 'Komponen gaji berhasil ditambahkan.');
            }
            redirect('salary_components.php');
        }

        if ($action === 'toggle') {
            $id = max(0, (int) ($_POST['component_id'] ?? 0));
            $statement = $pdo->prepare('UPDATE salary_components SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id');
            $statement->execute(['id' => $id]);
            log_activity($pdo, (int) $user['id'], 'salary_component_status_changed', 'Mengubah status komponen gaji ID ' . $id);
            set_flash('success', 'Status komponen gaji berhasil diubah.');
            redirect('salary_components.php');
        }
    } catch (Throwable $exception) {
        set_flash('danger', $exception instanceof PDOException ? 'Data tidak dapat disimpan. Periksa apakah nama komponen sudah digunakan.' : $exception->getMessage());
        redirect('salary_components.php' . (!empty($_POST['component_id']) ? '?edit=' . (int) $_POST['component_id'] : ''));
    }
}

$editingId = max(0, (int) ($_GET['edit'] ?? 0));
$editing = null;
if ($editingId > 0) {
    $editStatement = $pdo->prepare('SELECT * FROM salary_components WHERE id = :id LIMIT 1');
    $editStatement->execute(['id' => $editingId]);
    $editing = $editStatement->fetch() ?: null;
}

$components = $pdo->query('SELECT sc.*, (SELECT COUNT(*) FROM employee_salary_components esc WHERE esc.component_id = sc.id AND esc.is_active = 1) AS assignment_count FROM salary_components sc ORDER BY sc.component_type, sc.component_name')->fetchAll();
$totalActive = count(array_filter($components, static fn($row) => (int) $row['is_active'] === 1));
$totalEarning = count(array_filter($components, static fn($row) => $row['component_type'] === 'earning' && (int) $row['is_active'] === 1));
$totalDeduction = count(array_filter($components, static fn($row) => $row['component_type'] === 'deduction' && (int) $row['is_active'] === 1));

$pageTitle = 'Komponen Gaji';
$activeMenu = 'salary_components';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">PENGATURAN PENGGAJIAN</div><h2>Komponen Gaji</h2><p>Buat jenis pendapatan dan potongan yang dapat digunakan pada penggajian karyawan.</p></div>
    <a class="button button-outline button-small" href="<?= e(url('employee_compensation.php')) ?>">Atur Komponen per Karyawan →</a>
</div>

<div class="stats-grid payroll-stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Komponen aktif</span><span class="stat-icon maroon-icon">◈</span></div><strong class="stat-value"><?= number_format($totalActive) ?></strong><div class="stat-foot"><span class="stat-neutral">Semua jenis</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Komponen pendapatan</span><span class="stat-icon green-icon">＋</span></div><strong class="stat-value"><?= number_format($totalEarning) ?></strong><div class="stat-foot"><span class="stat-neutral">Menambah gaji kotor</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Komponen potongan</span><span class="stat-icon gold-icon">−</span></div><strong class="stat-value"><?= number_format($totalDeduction) ?></strong><div class="stat-foot"><span class="stat-neutral">Mengurangi gaji bersih</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Penugasan karyawan</span><span class="stat-icon navy-icon">♙</span></div><strong class="stat-value"><?= number_format(array_sum(array_column($components, 'assignment_count'))) ?></strong><div class="stat-foot"><span class="stat-neutral">Komponen yang sudah diatur</span></div></article>
</div>

<div class="structure-grid">
    <section class="panel structure-form-panel">
        <div class="panel-heading"><div><h3><?= $editing ? 'Edit komponen gaji' : 'Tambah komponen gaji' ?></h3><p>Contoh: tunjangan transport, bonus, BPJS, atau PPh 21.</p></div><span class="panel-label">COMPONENT SETUP</span></div>
        <form method="post" action="<?= e(url('salary_components.php')) ?>" class="compact-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="component_id" value="<?= (int) ($editing['id'] ?? 0) ?>">
            <label class="form-field"><span>Nama komponen <b>*</b></span><input type="text" name="component_name" maxlength="100" required placeholder="Contoh: Tunjangan Transport" value="<?= e($editing['component_name'] ?? '') ?>"></label>
            <div class="form-grid">
                <label class="form-field"><span>Jenis <b>*</b></span><select name="component_type" required><option value="earning" <?= ($editing['component_type'] ?? 'earning') === 'earning' ? 'selected' : '' ?>>Pendapatan</option><option value="deduction" <?= ($editing['component_type'] ?? '') === 'deduction' ? 'selected' : '' ?>>Potongan</option></select></label>
                <label class="form-field"><span>Metode perhitungan <b>*</b></span><select name="calculation_type" required><option value="fixed" <?= ($editing['calculation_type'] ?? 'fixed') === 'fixed' ? 'selected' : '' ?>>Nominal tetap (Rp)</option><option value="percentage" <?= ($editing['calculation_type'] ?? '') === 'percentage' ? 'selected' : '' ?>>Persentase dari gaji pokok (%)</option></select></label>
                <label class="form-field form-field-wide"><span>Nilai default <b>*</b></span><input type="number" name="default_amount" min="0" step="0.01" required value="<?= e($editing['default_amount'] ?? '0') ?>"><small>Untuk metode persentase, isi angka persen. Nilai ini dapat diganti saat pengaturan masing-masing karyawan.</small></label>
            </div>
            <label class="checkbox-line"><input type="checkbox" name="is_taxable" value="1" <?= !empty($editing['is_taxable']) ? 'checked' : '' ?>> Komponen pendapatan ini termasuk objek penghasilan kena pajak (penanda saja)</label>
            <div class="compact-form-actions"><button class="button button-primary button-small" type="submit"><?= $editing ? 'Simpan Perubahan' : '＋ Tambah Komponen' ?></button><?php if ($editing): ?><a class="button button-outline button-small" href="<?= e(url('salary_components.php')) ?>">Batal</a><?php endif; ?></div>
        </form>
    </section>
    <section class="panel payroll-info-panel">
        <div class="panel-heading"><div><h3>Cara komponen digunakan</h3><p>Nilai default tidak otomatis diberikan ke semua karyawan.</p></div><span class="panel-label">INFORMATION</span></div>
        <div class="workflow-list">
            <div class="workflow-step"><span>1</span><div><strong>Buat jenis komponen</strong><small>Tentukan apakah komponen menambah pendapatan atau menjadi potongan.</small></div></div>
            <div class="workflow-step"><span>2</span><div><strong>Atur untuk karyawan</strong><small>Pilih karyawan yang menerima komponen dan tanggal berlakunya.</small></div></div>
            <div class="workflow-step"><span>3</span><div><strong>Hitung periode gaji</strong><small>Nilai komponen disalin ke rincian payroll sebagai snapshot.</small></div></div>
        </div>
        <div class="security-note"><span>i</span><div>Penanda pajak bukan mesin hitung PPh 21. Nilai PPh 21 dan BPJS perlu mengikuti ketentuan serta data perusahaan; pada versi ini nominalnya dimasukkan sebagai komponen manual.</div></div>
    </section>
</div>

<section class="panel table-panel">
    <div class="panel-heading"><div><h3>Daftar komponen</h3><p><?= count($components) ?> komponen tersimpan. Komponen yang dinonaktifkan tidak ikut perhitungan baru.</p></div><span class="panel-label">SALARY COMPONENTS</span></div>
    <?php if (!$components): ?><div class="empty-state table-empty"><span class="empty-icon">◈</span><strong>Belum ada komponen gaji</strong><p>Tambahkan komponen melalui formulir di atas.</p></div><?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>NAMA KOMPONEN</th><th>JENIS</th><th>METODE</th><th>NILAI DEFAULT</th><th>PENUGASAN</th><th>STATUS</th><th class="text-right">AKSI</th></tr></thead><tbody>
    <?php foreach ($components as $component): ?><tr>
        <td><strong class="table-primary-text"><?= e($component['component_name']) ?></strong><small class="table-subtext"><?= (int) $component['is_taxable'] === 1 ? 'Penanda komponen kena pajak' : 'Tidak ditandai sebagai kena pajak' ?></small></td>
        <td><span class="status-pill <?= $component['component_type'] === 'earning' ? 'status-approved' : 'status-pending' ?>"><?= $component['component_type'] === 'earning' ? 'Pendapatan' : 'Potongan' ?></span></td>
        <td><?= $component['calculation_type'] === 'percentage' ? 'Persentase' : 'Nominal tetap' ?></td>
        <td><strong class="salary-text"><?= e($component['calculation_type'] === 'percentage' ? number_format((float) $component['default_amount'], 2, ',', '.') . '%' : format_rupiah($component['default_amount'])) ?></strong></td>
        <td><?= number_format((int) $component['assignment_count']) ?> karyawan</td>
        <td><span class="status-pill <?= (int) $component['is_active'] === 1 ? 'status-approved' : 'status-rejected' ?>"><?= (int) $component['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
        <td><div class="row-actions"><a class="action-button" href="?edit=<?= (int) $component['id'] ?>">Edit</a><form method="post" action="<?= e(url('salary_components.php')) ?>" onsubmit="return confirm('Ubah status komponen ini?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="component_id" value="<?= (int) $component['id'] ?>"><button class="action-button <?= (int) $component['is_active'] === 1 ? 'action-danger' : '' ?>" type="submit"><?= (int) $component['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button></form></div></td>
    </tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
