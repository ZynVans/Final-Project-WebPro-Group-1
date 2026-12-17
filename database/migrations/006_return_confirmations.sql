-- Konfirmasi pengembalian dua pihak dengan token satu kali.
-- Jalankan sekali setelah migrasi 005_return_checklist.sql.
USE lab_loans;

CREATE TABLE IF NOT EXISTS return_confirmations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  loan_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  checklist_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  student_confirmed_at DATETIME NULL,
  admin_confirmed_at DATETIME NULL,
  admin_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NOT NULL,
  invalidated_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_return_confirmations_loan (loan_id),
  FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (admin_id) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

SELECT id, loan_id, student_id, expires_at, student_confirmed_at, admin_confirmed_at
FROM return_confirmations
ORDER BY id DESC;
