-- PAYROLL MANAGEMENT SYSTEM - UPGRADE TAHAP 3
-- Jalankan sekali melalui phpMyAdmin pada database web_payroll.
-- Tabel attendances dan leave_requests sudah disediakan oleh skema dasar Tahap 1.
USE web_payroll;

CREATE TABLE IF NOT EXISTS overtime_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id BIGINT UNSIGNED NOT NULL,
    overtime_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    requested_minutes INT UNSIGNED NOT NULL,
    approved_minutes INT UNSIGNED NULL,
    reason TEXT NOT NULL,
    request_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_overtime_employee FOREIGN KEY (employee_id) REFERENCES employees(id)
      ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_overtime_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
      ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_overtime_creator FOREIGN KEY (created_by) REFERENCES users(id)
      ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_overtime_date (overtime_date),
    INDEX idx_overtime_status_date (request_status, overtime_date)
) ENGINE=InnoDB;
