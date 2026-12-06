-- PAYROLL MANAGEMENT SYSTEM - UPGRADE TAHAP 4
-- Jalankan SATU KALI melalui phpMyAdmin pada database web_payroll.
-- Tabel komponen, periode, payroll, rincian payroll, dan loans sudah disediakan
-- oleh skema awal. File ini hanya menambahkan tabel pengaturan per karyawan,
-- penyesuaian periode, dan penghubung potongan kasbon ke payroll.
USE web_payroll;

CREATE TABLE IF NOT EXISTS employee_salary_components (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    component_id BIGINT UNSIGNED NOT NULL,
    amount_override DECIMAL(15,2) NULL,
    effective_from DATE NOT NULL,
    effective_until DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_employee_salary_component_employee FOREIGN KEY (employee_id)
      REFERENCES employees(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_employee_salary_component_component FOREIGN KEY (component_id)
      REFERENCES salary_components(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_employee_salary_component_user FOREIGN KEY (created_by)
      REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_employee_salary_component_dates CHECK (effective_until IS NULL OR effective_until >= effective_from),
    INDEX idx_employee_component_dates (employee_id, component_id, effective_from, effective_until),
    INDEX idx_employee_component_active (employee_id, is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payroll_adjustments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    period_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    component_type ENUM('earning', 'deduction') NOT NULL,
    adjustment_name VARCHAR(100) NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_payroll_adjustment_period FOREIGN KEY (period_id)
      REFERENCES payroll_periods(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_payroll_adjustment_employee FOREIGN KEY (employee_id)
      REFERENCES employees(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_payroll_adjustment_user FOREIGN KEY (created_by)
      REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_payroll_adjustment_amount CHECK (amount > 0),
    INDEX idx_payroll_adjustment_period_employee (period_id, employee_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payroll_loan_deductions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payroll_id BIGINT UNSIGNED NOT NULL,
    loan_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    applied_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_payroll_loan_deduction_payroll FOREIGN KEY (payroll_id)
      REFERENCES payrolls(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_payroll_loan_deduction_loan FOREIGN KEY (loan_id)
      REFERENCES loans(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_payroll_loan_deduction_amount CHECK (amount > 0),
    UNIQUE KEY uq_payroll_loan_deduction (payroll_id, loan_id),
    INDEX idx_payroll_loan_applied (loan_id, applied_at)
) ENGINE=InnoDB;

-- Komponen awal sebagai template. Nilai 0 harus diatur sesuai kebijakan perusahaan.
INSERT INTO salary_components (component_name, component_type, calculation_type, default_amount, is_taxable, is_active)
SELECT 'Tunjangan Jabatan', 'earning', 'fixed', 0, 1, 1
WHERE NOT EXISTS (SELECT 1 FROM salary_components WHERE component_name = 'Tunjangan Jabatan');

INSERT INTO salary_components (component_name, component_type, calculation_type, default_amount, is_taxable, is_active)
SELECT 'Tunjangan Transport', 'earning', 'fixed', 0, 1, 1
WHERE NOT EXISTS (SELECT 1 FROM salary_components WHERE component_name = 'Tunjangan Transport');

INSERT INTO salary_components (component_name, component_type, calculation_type, default_amount, is_taxable, is_active)
SELECT 'Bonus / Insentif', 'earning', 'fixed', 0, 1, 1
WHERE NOT EXISTS (SELECT 1 FROM salary_components WHERE component_name = 'Bonus / Insentif');

INSERT INTO salary_components (component_name, component_type, calculation_type, default_amount, is_taxable, is_active)
SELECT 'PPh 21 (manual)', 'deduction', 'fixed', 0, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM salary_components WHERE component_name = 'PPh 21 (manual)');

INSERT INTO salary_components (component_name, component_type, calculation_type, default_amount, is_taxable, is_active)
SELECT 'BPJS Kesehatan (manual)', 'deduction', 'fixed', 0, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM salary_components WHERE component_name = 'BPJS Kesehatan (manual)');

INSERT INTO salary_components (component_name, component_type, calculation_type, default_amount, is_taxable, is_active)
SELECT 'BPJS Ketenagakerjaan (manual)', 'deduction', 'fixed', 0, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM salary_components WHERE component_name = 'BPJS Ketenagakerjaan (manual)');
