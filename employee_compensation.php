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
        if ($action === 'assign') {
            $employeeId = max(0, (int) ($_POST['employee_id'] ?? 0));
            $componentId = max(0, (int) ($_POST['component_id'] ?? 0));
            $overrideRaw = trim((string) ($_POST['amount_override'] ?? ''));
            $from = (string) ($_POST['effective_from'] ?? '');
            $until = trim((string) ($_POST['effective_until'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($employeeId < 1 || $componentId < 1) throw new RuntimeException('Pilih karyawan dan komponen terlebih dahulu.');
            if (!valid_date_or_null($from) || $from === '' || !valid_date_or_null($until === '' ? null : $until)) throw new RuntimeException('Tanggal mulai atau akhir tidak valid.');
            if ($until !== '' && $until < $from) throw new RuntimeException('Tanggal akhir tidak boleh sebelum tanggal mulai.');
            if (text_length($notes) > 255) throw new RuntimeException('Catatan maksimal 255 karakter.');
            if ($overrideRaw !== '' && (!is_numeric($overrideRaw) || (float) $overrideRaw < 0)) throw new RuntimeException('Nilai khusus harus berupa angka nol atau lebih.');

            $employeeCheck = $pdo->prepare("SELECT id FROM employees WHERE id=:id AND employment_status='active' AND employment_type='monthly' LIMIT 1");
            $employeeCheck->execute(['id' => $employeeId]);
            if (!$employeeCheck->fetchColumn()) throw new RuntimeException('Karyawan tidak aktif atau bukan karyawan bulanan.');

            $componentCheck = $pdo->prepare('SELECT id, calculation_type, is_active FROM salary_components WHERE id=:id LIMIT 1');
            $componentCheck->execute(['id' => $componentId]);
            $component = $componentCheck->fetch();
            if (!$component || (int) $component['is_active'] !== 1) throw new RuntimeException('Komponen gaji tidak ditemukan atau sedang nonaktif.');
            if ($overrideRaw !== '' && $component['calculation_type'] === 'percentage' && (float) $overrideRaw > 100) throw new RuntimeException('Persentase khusus maksimal 100%.');

            $overlap = $pdo->prepare(
                'SELECT COUNT(*) FROM employee_salary_components
                 WHERE employee_id=:employee_id AND component_id=:component_id AND is_active=1
                   AND (effective_until IS NULL OR effective_until >= :new_from)
                   AND (:new_until IS NULL OR effective_from <= :new_until)'
            );
            $overlap->execute(['employee_id' => $employeeId, 'component_id' => $componentId, 'new_from' => $from, 'new_until' => $until !== '' ? $until : null]);
            if ((int) $overlap->fetchColumn() > 0) throw new RuntimeException('Periode komponen ini bertumpang tindih. Nonaktifkan penugasan lama atau pilih tanggal mulai lain.');

            $insert = $pdo->prepare('INSERT INTO employee_salary_components (employee_id, component_id, amount_override, effective_from, effective_until, notes, created_by) VALUES (:employee_id, :component_id, :amount_override, :effective_from, :effective_until, :notes, :created_by)');
            $insert->execute([
                'employee_id' => $employeeId,
                'component_id' => $componentId,
                'amount_override' => $overrideRaw === '' ? null : round((float) $overrideRaw, 2),
                'effective_from' => $from,
                'effective_until' => $until !== '' ? $until : null,
                'notes' => $notes !== '' ? $notes : null,
                'created_by' => (int) $user['id'],
            ]);
            log_activity($pdo, (int) $user['id'], 'employee_component_assigned', 'Menetapkan komponen gaji untuk karyawan ID ' . $employeeId);
            set_flash('success', 'Komponen berhasil ditetapkan kepada karyawan.');
            redirect('employee_compensation.php');
        }

        if ($action === 'deactivate') {
            $assignmentId = max(0, (int) ($_POST['assignment_id'] ?? 0));
            $update = $pdo->prepare('UPDATE employee_salary_components SET is_active=0 WHERE id=:id AND is_active=1');
            $update->execute(['id' => $assignmentId]);
            log_activity($pdo, (int) $user['id'], 'employee_component_deactivated', 'Menonaktifkan penugasan komponen ID ' . $assignmentId);
            set_flash('success', 'Penugasan komponen dinonaktifkan. Riwayat payroll yang sudah dibuat tidak berubah.');
            redirect('employee_compensation.php');
        }
    } catch (Throwable $exception) {
        set_flash('danger', $exception instanceof PDOException ? 'Tidak dapat menyimpan penugasan. Periksa kembali data yang dimasukkan.' : $exception->getMessage());
        redirect('employee_compensation.php');
    }
}

$employees = $pdo->query("SELECT id, employee_code, full_name FROM employees WHERE employment_status='active' AND employment_type='monthly' ORDER BY full_name")->fetchAll();
$components = $pdo->query("SELECT id, component_name, component_type, calculation_type, default_amount FROM salary_components WHERE is_active=1 ORDER BY component_type, component_name")->fetchAll();
$assignments = $pdo->query(
    'SELECT esc.*, e.employee_code, e.full_name, sc.component_name, sc.component_type, sc.calculation_type, sc.default_amount
     FROM employee_salary_components esc
     JOIN employees e ON e.id=esc.employee_id
     JOIN salary_components sc ON sc.id=esc.component_id
     ORDER BY esc.is_active DESC, e.full_name, sc.component_name, esc.effective_from DESC'
)->fetchAll();
$activeCount = count(array_filter($assignments, static fn($row) => (int) $row['is_active'] === 1));

$pageTitle = 'Pengaturan Gaji Karyawan';
$activeMenu = 'employee_compensation';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro">
    <div><div class="eyebrow">PENGATURAN KOMPENSASI</div><h2>Komponen per Karyawan</h2><p>Tentukan tunjangan dan potongan yang berlaku untuk masing-masing karyawan.</p></div>
    <a class="button button-outline button-small" href="<?= e(url('salary_components.php')) ?>">← Daftar Komponen</a>
</div>

<div class="stats-grid payroll-stats-grid">
    <article class="stat-card"><div class="stat-top"><span>Karyawan bulanan aktif</span><span class="stat-icon navy-icon">♙</span></div><strong class="stat-value"><?= number_format(count($employees)) ?></strong><div class="stat-foot"><span class="stat-neutral">Dapat diberi komponen</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Penugasan aktif</span><span class="stat-icon maroon-icon">◈</span></div><strong class="stat-value"><?= number_format($activeCount) ?></strong><div class="stat-foot"><span class="stat-neutral">Komponen yang sedang berlaku</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Komponen tersedia</span><span class="stat-icon green-icon">＋</span></div><strong class="stat-value"><?= number_format(count($components)) ?></strong><div class="stat-foot"><span class="stat-neutral">Komponen aktif di pengaturan</span></div></article>
    <article class="stat-card"><div class="stat-top"><span>Catatan riwayat</span><span class="stat-icon gold-icon">▤</span></div><strong class="stat-value"><?= number_format(count($assignments)) ?></strong><div class="stat-foot"><span class="stat-neutral">Termasuk penugasan nonaktif</span></div></article>
</div>

<div class="structure-grid">
    <section class="panel structure-form-panel">
        <div class="panel-heading"><div><h3>Tetapkan komponen gaji</h3><p>Penugasan hanya berlaku untuk karyawan bulanan aktif.</p></div><span class="panel-label">ASSIGN COMPONENT</span></div>
        <?php if (!$employees || !$components): ?><div class="empty-inline">Pastikan sudah ada karyawan bulanan aktif dan komponen gaji yang aktif.</div><?php else: ?>
        <form method="post" action="<?= e(url('employee_compensation.php')) ?>" class="compact-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="assign">
            <label class="form-field"><span>Karyawan <b>*</b></span><select name="employee_id" required><option value="">Pilih karyawan</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>"><?= e($employee['employee_code'] . ' — ' . $employee['full_name']) ?></option><?php endforeach; ?></select></label>
            <label class="form-field"><span>Komponen <b>*</b></span><select name="component_id" id="assignComponent" required><option value="">Pilih komponen</option><?php foreach ($components as $component): ?><option value="<?= (int) $component['id'] ?>" data-type="<?= e($component['calculation_type']) ?>" data-default="<?= e($component['default_amount']) ?>"><?= e($component['component_name'] . ' — ' . ($component['component_type'] === 'earning' ? 'Pendapatan' : 'Potongan')) ?></option><?php endforeach; ?></select></label>
            <label class="form-field"><span>Nilai khusus (opsional)</span><input type="number" name="amount_override" id="amountOverride" min="0" step="0.01" placeholder="Kosongkan untuk memakai nilai default"><small id="overrideHelp">Kosongkan agar sistem menggunakan nilai default dari komponen.</small></label>
            <div class="form-grid"><label class="form-field"><span>Berlaku mulai <b>*</b></span><input type="date" name="effective_from" value="<?= e(date('Y-m-01')) ?>" required></label><label class="form-field"><span>Berlaku sampai</span><input type="date" name="effective_until"><small>Kosongkan jika belum ditentukan batas akhirnya.</small></label></div>
            <label class="form-field"><span>Catatan</span><input type="text" name="notes" maxlength="255" placeholder="Contoh: tunjangan transport sesuai kontrak"></label>
            <div class="compact-form-actions"><button class="button button-primary button-small" type="submit">＋ Simpan Penugasan</button></div>
        </form><?php endif; ?>
    </section>
    <section class="panel payroll-info-panel">
        <div class="panel-heading"><div><h3>Aturan penggunaan</h3><p>Perhatikan tanggal mulai dan akhir komponen.</p></div><span class="panel-label">POLICY</span></div>
        <div class="workflow-list">
            <div class="workflow-step"><span>1</span><div><strong>Satu komponen per rentang</strong><small>Periode penugasan yang aktif untuk karyawan dan komponen yang sama tidak boleh bertumpang tindih.</small></div></div>
            <div class="workflow-step"><span>2</span><div><strong>Nilai khusus bersifat opsional</strong><small>Jika kosong, sistem memakai nilai default komponen. Nilai persentase dihitung dari gaji pokok.</small></div></div>
            <div class="workflow-step"><span>3</span><div><strong>Tanggal harus mencakup periode</strong><small>Agar masuk ke payroll bulanan, penugasan harus aktif sepanjang rentang tanggal periode tersebut.</small></div></div>
        </div>
        <div class="security-note"><span>i</span><div>Versi ini belum melakukan prorata untuk komponen yang baru berlaku di tengah bulan. Atur tanggal berlaku mulai awal periode payroll yang ingin menerapkannya.</div></div>
    </section>
</div>

<section class="panel table-panel">
    <div class="panel-heading"><div><h3>Riwayat komponen karyawan</h3><p>Menampilkan semua penugasan aktif maupun yang sudah dinonaktifkan.</p></div><span class="panel-label">EMPLOYEE COMPONENTS</span></div>
    <?php if (!$assignments): ?><div class="empty-state table-empty"><span class="empty-icon">◈</span><strong>Belum ada penugasan komponen</strong><p>Gunakan formulir untuk menetapkan tunjangan atau potongan ke karyawan.</p></div><?php else: ?>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>KARYAWAN</th><th>KOMPONEN</th><th>JENIS</th><th>NILAI</th><th>MASA BERLAKU</th><th>STATUS</th><th class="text-right">AKSI</th></tr></thead><tbody>
    <?php foreach ($assignments as $assignment): $configured = $assignment['amount_override'] !== null ? (float) $assignment['amount_override'] : (float) $assignment['default_amount']; ?>
        <tr><td><strong class="table-primary-text"><?= e($assignment['full_name']) ?></strong><small class="table-subtext"><?= e($assignment['employee_code']) ?></small></td>
        <td><strong><?= e($assignment['component_name']) ?></strong><small class="table-subtext"><?= e($assignment['notes'] ?: 'Tanpa catatan') ?></small></td>
        <td><?= $assignment['component_type'] === 'earning' ? 'Pendapatan' : 'Potongan' ?></td>
        <td><strong class="salary-text"><?= e($assignment['calculation_type'] === 'percentage' ? number_format($configured, 2, ',', '.') . '%' : format_rupiah($configured)) ?></strong><?= $assignment['amount_override'] !== null ? '<small class="table-subtext">Nilai khusus</small>' : '<small class="table-subtext">Nilai default</small>' ?></td>
        <td><?= e(date('d/m/Y', strtotime($assignment['effective_from']))) ?> – <?= $assignment['effective_until'] ? e(date('d/m/Y', strtotime($assignment['effective_until']))) : 'Tidak dibatasi' ?></td>
        <td><span class="status-pill <?= (int) $assignment['is_active'] === 1 ? 'status-approved' : 'status-rejected' ?>"><?= (int) $assignment['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
        <td class="text-right"><?php if ((int) $assignment['is_active'] === 1): ?><form method="post" action="<?= e(url('employee_compensation.php')) ?>" onsubmit="return confirm('Nonaktifkan penugasan ini?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="deactivate"><input type="hidden" name="assignment_id" value="<?= (int) $assignment['id'] ?>"><button class="action-button action-danger" type="submit">Nonaktifkan</button></form><?php else: ?><span class="table-subtext">Riwayat disimpan</span><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const select = document.getElementById('assignComponent');
    const help = document.getElementById('overrideHelp');
    if (!select || !help) return;
    function updateHelp() {
        const option = select.options[select.selectedIndex];
        if (!option || !option.value) { help.textContent = 'Kosongkan agar sistem menggunakan nilai default dari komponen.'; return; }
        const isPercent = option.dataset.type === 'percentage';
        help.textContent = isPercent ? 'Isi persen, misalnya 10 untuk 10% dari gaji pokok. Maksimal 100%.' : 'Isi nominal rupiah. Kosongkan untuk memakai nilai default komponen.';
        document.getElementById('amountOverride').max = isPercent ? '100' : '';
    }
    select.addEventListener('change', updateHelp);
    updateHelp();
});
</script>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
