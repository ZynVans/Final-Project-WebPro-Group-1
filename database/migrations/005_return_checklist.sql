-- Checklist pengembalian per jenis barang.
-- Jalankan sekali setelah migrasi 004_qr_loans.sql.
USE lab_loans;

ALTER TABLE loan_items
  ADD returned_qty INT UNSIGNED NOT NULL DEFAULT 0 AFTER qty,
  ADD checked_by INT UNSIGNED NULL AFTER returned_qty,
  ADD checked_at DATETIME NULL AFTER checked_by,
  ADD CONSTRAINT fk_loan_items_checked_by
    FOREIGN KEY (checked_by) REFERENCES users(id);

ALTER TABLE loans
  ADD returned_by INT UNSIGNED NULL AFTER qr_created_at,
  ADD returned_at DATETIME NULL AFTER returned_by,
  ADD CONSTRAINT fk_loans_returned_by
    FOREIGN KEY (returned_by) REFERENCES users(id);

SELECT id, loan_id, item_id, qty, returned_qty, checked_by, checked_at
FROM loan_items;
