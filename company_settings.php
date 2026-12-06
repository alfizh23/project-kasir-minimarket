<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_login();
require_roles(['super_admin', 'hr']);

$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        exit('Token keamanan tidak valid. Muat ulang halaman dan coba kembali.');
    }
    $name = trim((string) ($_POST['company_name'] ?? ''));
    $address = trim((string) ($_POST['company_address'] ?? ''));
    $phone = trim((string) ($_POST['company_phone'] ?? ''));
    $email = trim((string) ($_POST['company_email'] ?? ''));
    if ($name === '' || text_length($name) > 150) {
        set_flash('danger', 'Nama perusahaan wajib diisi dan maksimal 150 karakter.');
        redirect('company_settings.php');
    }
    if (text_length($address) > 4000 || text_length($phone) > 40 || text_length($email) > 150) {
        set_flash('danger', 'Alamat, nomor telepon, atau email melebihi batas panjang.');
        redirect('company_settings.php');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('danger', 'Format email perusahaan tidak valid.');
        redirect('company_settings.php');
    }
    $save = $pdo->prepare('INSERT INTO company_settings (id, company_name, company_address, company_phone, company_email) VALUES (1, :name, :address, :phone, :email) ON DUPLICATE KEY UPDATE company_name=VALUES(company_name), company_address=VALUES(company_address), company_phone=VALUES(company_phone), company_email=VALUES(company_email)');
    $save->execute(['name' => $name, 'address' => $address !== '' ? $address : null, 'phone' => $phone !== '' ? $phone : null, 'email' => $email !== '' ? $email : null]);
    log_activity($pdo, (int) current_user()['id'], 'company_settings_updated', 'Memperbarui identitas perusahaan.');
    set_flash('success', 'Identitas perusahaan berhasil disimpan dan akan tampil pada slip gaji.');
    redirect('company_settings.php');
}

$company = $pdo->query('SELECT company_name, company_address, company_phone, company_email FROM company_settings WHERE id=1 LIMIT 1')->fetch() ?: [
    'company_name' => 'Nama Perusahaan Anda', 'company_address' => '', 'company_phone' => '', 'company_email' => '',
];
$pageTitle = 'Pengaturan Perusahaan';
$activeMenu = 'company_settings';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="page-intro"><div><div class="eyebrow">COMPANY PROFILE</div><h2>Pengaturan Perusahaan</h2><p>Informasi ini digunakan pada header slip gaji dan dokumen laporan.</p></div></div>
<section class="panel form-section company-settings-panel">
    <div class="form-section-heading"><span class="form-section-icon">▣</span><div><h3>Identitas perusahaan</h3><p>Gunakan nama dan kontak resmi yang akan ditampilkan pada dokumen payroll.</p></div></div>
    <form method="post" action="<?= e(url('company_settings.php')) ?>" class="compact-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label class="form-field"><span>Nama perusahaan <b>*</b></span><input type="text" name="company_name" maxlength="150" required value="<?= e($company['company_name']) ?>" placeholder="Contoh: PT Maju Bersama"></label>
        <label class="form-field"><span>Alamat perusahaan</span><textarea name="company_address" maxlength="4000" rows="4" placeholder="Alamat kantor lengkap"><?= e($company['company_address'] ?? '') ?></textarea></label>
        <div class="form-grid">
            <label class="form-field"><span>Nomor telepon</span><input type="text" name="company_phone" maxlength="40" value="<?= e($company['company_phone'] ?? '') ?>" placeholder="021-xxxxxxx"></label>
            <label class="form-field"><span>Email perusahaan</span><input type="email" name="company_email" maxlength="150" value="<?= e($company['company_email'] ?? '') ?>" placeholder="hr@perusahaan.com"></label>
        </div>
        <div class="form-actions"><button class="button button-primary" type="submit">Simpan Identitas Perusahaan</button></div>
    </form>
</section>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
