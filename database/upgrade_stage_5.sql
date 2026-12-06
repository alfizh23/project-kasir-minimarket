-- PAYROLL MANAGEMENT SYSTEM - UPGRADE TAHAP 5
-- Jalankan melalui phpMyAdmin pada database web_payroll setelah Tahap 4.
-- Tahap 5 menggunakan tabel payrolls, payroll_details, payroll_periods,
-- employees, departments, positions, company_settings, dan users yang sudah ada.
-- Tabel baru ini menyimpan jejak pembayaran ketika status payroll diubah menjadi paid.

USE web_payroll;

CREATE TABLE IF NOT EXISTS payroll_payment_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payroll_id BIGINT UNSIGNED NOT NULL,
    amount_paid DECIMAL(15,2) NOT NULL,
    payment_date DATE NOT NULL,
    payment_method VARCHAR(50) NOT NULL,
    payment_reference VARCHAR(120) NULL,
    recorded_by BIGINT UNSIGNED NULL,
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_payment_log_payroll FOREIGN KEY (payroll_id)
      REFERENCES payrolls(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_payment_log_user FOREIGN KEY (recorded_by)
      REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_payment_log_amount CHECK (amount_paid >= 0),
    UNIQUE KEY uq_payment_log_payroll (payroll_id),
    INDEX idx_payment_log_date (payment_date),
    INDEX idx_payment_log_recorded_by (recorded_by)
) ENGINE=InnoDB;

-- Isi riwayat untuk pembayaran yang sudah dicatat pada Tahap 4 sebelum upgrade ini.
-- WHERE NOT EXISTS membuat impor ulang file ini tidak menggandakan catatan.
INSERT INTO payroll_payment_logs
    (payroll_id, amount_paid, payment_date, payment_method, payment_reference, recorded_by)
SELECT p.id, p.net_salary, p.payment_date,
       COALESCE(NULLIF(p.payment_method, ''), 'other'), p.payment_reference, NULL
FROM payrolls p
WHERE p.status = 'paid'
  AND p.payment_date IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM payroll_payment_logs pl WHERE pl.payroll_id = p.id
  );
